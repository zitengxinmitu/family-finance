<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\FamilyTestHelpers;
use Tests\TestCase;

class BudgetSummaryTest extends TestCase
{
    use FamilyTestHelpers;
    use RefreshDatabase;

    private function seedLedger(): array
    {
        $owner = $this->makeUser('管理员');
        $family = $this->createFamilyAs($owner, '张家');
        $member = $this->makeUser('成员');
        $this->addMember($family, $member, 'member');

        $cash = $this->createAccount($family, '现金', 'cash', 0);
        $bank = $this->createAccount($family, '银行卡', 'bank', 0);
        $food = $this->createCategory($family, '餐饮', 'expense');
        $transport = $this->createCategory($family, '交通', 'expense');
        $salary = $this->createCategory($family, '工资', 'income');

        Sanctum::actingAs($owner);
        $url = "/api/v1/families/{$family->id}/transactions";

        $this->postJson($url, [
            'type' => 'income',
            'amount_cents' => 100000,
            'account_id' => $cash->id,
            'category_id' => $salary->id,
            'occurred_at' => '2026-12-05T09:00:00+08:00',
        ])->assertStatus(201);

        $expenseFoodId = $this->postJson($url, [
            'type' => 'expense',
            'amount_cents' => 30000,
            'account_id' => $cash->id,
            'category_id' => $food->id,
            'occurred_at' => '2026-12-06T12:00:00+08:00',
        ])->assertStatus(201)->json('data.id');

        $this->postJson($url, [
            'type' => 'expense',
            'amount_cents' => 10000,
            'account_id' => $cash->id,
            'category_id' => $transport->id,
            'occurred_at' => '2026-12-07T12:00:00+08:00',
        ])->assertStatus(201);

        $this->postJson($url, [
            'type' => 'transfer',
            'amount_cents' => 5000,
            'account_id' => $cash->id,
            'to_account_id' => $bank->id,
            'occurred_at' => '2026-12-08T12:00:00+08:00',
        ])->assertStatus(201);

        $this->postJson($url, [
            'type' => 'refund',
            'amount_cents' => 5000,
            'account_id' => $cash->id,
            'related_transaction_id' => $expenseFoodId,
            'occurred_at' => '2026-12-09T12:00:00+08:00',
        ])->assertStatus(201);

        return [$owner, $member, $family, $cash, $bank, $food, $transport, $salary];
    }

    public function test_account_balance_follows_ledger_rules(): void
    {
        [$owner, $member, $family, $cash, $bank] = $this->seedLedger();

        $response = $this->getJson("/api/v1/families/{$family->id}/accounts")->assertOk();
        $accounts = collect($response->json('data'));

        // 100000 - 30000 - 10000 - 5000 + 5000 = 60000
        $this->assertSame(60000, $accounts->firstWhere('id', $cash->id)['current_balance_cents']);
        $this->assertSame(5000, $accounts->firstWhere('id', $bank->id)['current_balance_cents']);
    }

    public function test_admin_sets_budgets_and_member_reads_usage(): void
    {
        [$owner, $member, $family, $cash, $bank, $food, $transport, $salary] = $this->seedLedger();

        Sanctum::actingAs($owner);
        $this->putJson('/api/v1/budgets', [
            'family_id' => $family->id,
            'period' => '2026-12',
            'items' => [
                ['scope' => 'total', 'amount_cents' => 50000],
                ['scope' => 'category', 'category_id' => $food->id, 'amount_cents' => 20000],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('code', 0);

        Sanctum::actingAs($member);
        $response = $this->getJson("/api/v1/budgets?family_id={$family->id}&period=2026-12")
            ->assertOk()
            ->assertJsonPath('code', 0);

        $items = collect($response->json('data.items'));

        $total = $items->firstWhere('scope', 'total');
        $this->assertSame(35000, $total['used_cents']);
        $this->assertEquals(0.7, $total['usage']);
        $this->assertFalse($total['exceeded']);

        $foodBudget = $items->first(
            fn (array $item) => $item['scope'] === 'category' && $item['category_id'] === $food->id
        );
        $this->assertSame(25000, $foodBudget['used_cents']);
        $this->assertEquals(1.25, $foodBudget['usage']);
        $this->assertTrue($foodBudget['exceeded']);

        // member 只读，不能修改预算
        $this->putJson('/api/v1/budgets', [
            'family_id' => $family->id,
            'period' => '2026-12',
            'items' => [
                ['scope' => 'total', 'amount_cents' => 99999],
            ],
        ])
            ->assertStatus(403)
            ->assertJsonPath('code', 30001);
    }

    public function test_copy_budget_and_monthly_and_budget_vs_actual_reports(): void
    {
        [$owner, $member, $family, $cash, $bank, $food, $transport, $salary] = $this->seedLedger();

        Sanctum::actingAs($owner);
        $this->putJson('/api/v1/budgets', [
            'family_id' => $family->id,
            'period' => '2026-12',
            'items' => [
                ['scope' => 'total', 'amount_cents' => 50000],
                ['scope' => 'category', 'category_id' => $food->id, 'amount_cents' => 20000],
            ],
        ])->assertOk();

        $this->postJson('/api/v1/budgets/copy', [
            'family_id' => $family->id,
            'from_period' => '2026-12',
            'to_period' => '2027-01',
        ])
            ->assertOk()
            ->assertJsonPath('data.to_period', '2027-01');

        $this->assertDatabaseHas('budgets', [
            'family_id' => $family->id,
            'period' => '2027-01',
            'scope' => 'total',
            'amount_cents' => 50000,
        ]);

        Sanctum::actingAs($member);
        $monthly = $this->getJson("/api/v1/reports/monthly?family_id={$family->id}&period=2026-12")
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.income_cents', 100000)
            ->assertJsonPath('data.expense_cents', 35000)
            ->assertJsonPath('data.balance_cents', 65000);

        $byCategory = collect($monthly->json('data.by_category'));
        $foodRow = $byCategory->firstWhere('category_id', $food->id);
        $this->assertSame(25000, $foodRow['amount_cents']);

        $byMember = collect($monthly->json('data.by_member'));
        $ownerRow = $byMember->firstWhere('member_id', $owner->id);
        $this->assertSame(100000, $ownerRow['income_cents']);
        $this->assertSame(35000, $ownerRow['expense_cents']);

        $comparison = $this->getJson("/api/v1/reports/budget-vs-actual?family_id={$family->id}&period=2026-12")
            ->assertOk()
            ->assertJsonPath('code', 0);

        $items = collect($comparison->json('data.items'));
        $total = $items->firstWhere('scope', 'total');
        $this->assertSame(35000, $total['actual_cents']);
        $this->assertSame(50000, $total['amount_cents']);

        $foodBudget = $items->first(
            fn (array $item) => $item['scope'] === 'category' && $item['category_id'] === $food->id
        );
        $this->assertSame(25000, $foodBudget['actual_cents']);
    }

    public function test_monthly_report_count_and_six_month_trend_with_zero_filled_months(): void
    {
        [$owner, , $family, $cash, , $food, , $salary] = $this->seedLedger();

        Sanctum::actingAs($owner);
        $url = "/api/v1/families/{$family->id}/transactions";

        $this->postJson($url, [
            'type' => 'expense',
            'amount_cents' => 800,
            'account_id' => $cash->id,
            'category_id' => $food->id,
            'occurred_at' => '2026-07-01T10:00:00+08:00',
        ])->assertStatus(201);

        $this->postJson($url, [
            'type' => 'income',
            'amount_cents' => 5000,
            'account_id' => $cash->id,
            'category_id' => $salary->id,
            'occurred_at' => '2026-10-05T10:00:00+08:00',
        ])->assertStatus(201);

        $this->postJson($url, [
            'type' => 'expense',
            'amount_cents' => 2000,
            'account_id' => $cash->id,
            'category_id' => $food->id,
            'occurred_at' => '2026-11-15T10:00:00+08:00',
        ])->assertStatus(201);

        $monthly = $this->getJson("/api/v1/reports/monthly?family_id={$family->id}&period=2026-12")
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.period', '2026-12')
            ->assertJsonPath('data.income_cents', 100000)
            ->assertJsonPath('data.expense_cents', 35000)
            ->assertJsonPath('data.balance_cents', 65000)
            ->assertJsonPath('data.count', 5)
            ->assertJsonStructure([
                'data' => [
                    'period',
                    'start_at',
                    'end_at',
                    'income_cents',
                    'expense_cents',
                    'balance_cents',
                    'count',
                    'by_category',
                    'by_member',
                    'trend',
                ],
            ]);

        $this->assertSame([
            ['period' => '2026-07', 'income_cents' => 0, 'expense_cents' => 800],
            ['period' => '2026-08', 'income_cents' => 0, 'expense_cents' => 0],
            ['period' => '2026-09', 'income_cents' => 0, 'expense_cents' => 0],
            ['period' => '2026-10', 'income_cents' => 5000, 'expense_cents' => 0],
            ['period' => '2026-11', 'income_cents' => 0, 'expense_cents' => 2000],
            ['period' => '2026-12', 'income_cents' => 100000, 'expense_cents' => 35000],
        ], $monthly->json('data.trend'));
    }

    public function test_reconciliation_creates_adjustment_and_is_admin_only(): void
    {
        [$owner, $member, $family, $cash, $bank, $food, $transport, $salary] = $this->seedLedger();

        $payload = [
            'account_id' => $cash->id,
            'actual_balance_cents' => 61000,
            'occurred_at' => now()->subMinute()->toIso8601String(),
            'note' => '年末盘点',
        ];

        Sanctum::actingAs($member);
        $this->postJson("/api/v1/families/{$family->id}/reconciliations", $payload)
            ->assertStatus(403)
            ->assertJsonPath('code', 30001);

        Sanctum::actingAs($owner);
        $response = $this->postJson("/api/v1/families/{$family->id}/reconciliations", $payload)
            ->assertStatus(201)
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.computed_balance_cents', 60000)
            ->assertJsonPath('data.diff_cents', 1000)
            ->assertJsonPath('data.transaction.type', 'adjustment')
            ->assertJsonPath('data.transaction.amount_cents', 1000);

        $this->assertDatabaseHas('transactions', [
            'family_id' => $family->id,
            'account_id' => $cash->id,
            'type' => 'adjustment',
            'amount_cents' => 1000,
        ]);

        $accounts = collect($this->getJson("/api/v1/families/{$family->id}/accounts")->json('data'));
        $this->assertSame(61000, $accounts->firstWhere('id', $cash->id)['current_balance_cents']);
    }
}
