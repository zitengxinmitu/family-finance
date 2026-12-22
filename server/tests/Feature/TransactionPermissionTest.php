<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\FamilyTestHelpers;
use Tests\TestCase;

class TransactionPermissionTest extends TestCase
{
    use FamilyTestHelpers;
    use RefreshDatabase;

    private function seedFamily(): array
    {
        $owner = $this->makeUser('管理员');
        $family = $this->createFamilyAs($owner, '张家');
        $bookkeeper = $this->makeUser('记账员');
        $this->addMember($family, $bookkeeper, 'bookkeeper');
        $member = $this->makeUser('只读成员');
        $this->addMember($family, $member, 'member');
        $cash = $this->createAccount($family, '现金', 'cash', 100000);
        $bank = $this->createAccount($family, '银行卡', 'bank', 0);
        $food = $this->createCategory($family, '餐饮', 'expense');
        $salary = $this->createCategory($family, '工资', 'income');

        return [$owner, $bookkeeper, $member, $family, $cash, $bank, $food, $salary];
    }

    public function test_member_cannot_create_transaction_but_can_list(): void
    {
        [$owner, $bookkeeper, $member, $family, $cash, $bank, $food, $salary] = $this->seedFamily();
        Sanctum::actingAs($member);

        $this->postJson("/api/v1/families/{$family->id}/transactions", [
            'type' => 'expense',
            'amount_cents' => 1000,
            'account_id' => $cash->id,
            'category_id' => $food->id,
        ])
            ->assertStatus(403)
            ->assertJsonPath('code', 30001);

        $this->getJson("/api/v1/families/{$family->id}/transactions")
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.total', 0);
    }

    public function test_bookkeeper_can_create_and_only_modify_own_transactions(): void
    {
        [$owner, $bookkeeper, $member, $family, $cash, $bank, $food, $salary] = $this->seedFamily();
        Sanctum::actingAs($bookkeeper);

        $created = $this->postJson("/api/v1/families/{$family->id}/transactions", [
            'type' => 'expense',
            'amount_cents' => 10000,
            'account_id' => $cash->id,
            'category_id' => $food->id,
            'occurred_at' => '2026-12-10T10:00:00+08:00',
        ])
            ->assertStatus(201)
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.amount_cents', 10000);

        $transactionId = $created->json('data.id');
        $occurredAt = $created->json('data.occurred_at');
        $this->assertStringEndsWith('+08:00', $occurredAt);

        $this->patchJson("/api/v1/families/{$family->id}/transactions/{$transactionId}", [
            'amount_cents' => 12000,
        ])
            ->assertOk()
            ->assertJsonPath('data.amount_cents', 12000);

        $otherBookkeeper = $this->makeUser('另一记账员');
        $this->addMember($family, $otherBookkeeper, 'bookkeeper');
        Sanctum::actingAs($otherBookkeeper);

        $this->patchJson("/api/v1/families/{$family->id}/transactions/{$transactionId}", [
            'amount_cents' => 13000,
        ])
            ->assertStatus(403)
            ->assertJsonPath('code', 30001);

        $this->deleteJson("/api/v1/families/{$family->id}/transactions/{$transactionId}")
            ->assertStatus(403)
            ->assertJsonPath('code', 30001);

        Sanctum::actingAs($bookkeeper);
        $this->deleteJson("/api/v1/families/{$family->id}/transactions/{$transactionId}")
            ->assertOk()
            ->assertJsonPath('code', 0);

        $this->assertSoftDeleted('transactions', ['id' => $transactionId]);
    }

    public function test_admin_modifying_others_transaction_writes_audit_log(): void
    {
        [$owner, $bookkeeper, $member, $family, $cash, $bank, $food, $salary] = $this->seedFamily();
        Sanctum::actingAs($bookkeeper);

        $transactionId = $this->postJson("/api/v1/families/{$family->id}/transactions", [
            'type' => 'expense',
            'amount_cents' => 10000,
            'account_id' => $cash->id,
            'category_id' => $food->id,
        ])->assertStatus(201)->json('data.id');

        Sanctum::actingAs($owner);

        $this->patchJson("/api/v1/families/{$family->id}/transactions/{$transactionId}", [
            'amount_cents' => 20000,
        ])
            ->assertOk()
            ->assertJsonPath('data.amount_cents', 20000);

        $this->assertDatabaseHas('audit_logs', [
            'family_id' => $family->id,
            'user_id' => $owner->id,
            'action' => 'transaction.update',
            'target_type' => 'transaction',
            'target_id' => $transactionId,
        ]);

        $this->deleteJson("/api/v1/families/{$family->id}/transactions/{$transactionId}")
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'family_id' => $family->id,
            'user_id' => $owner->id,
            'action' => 'transaction.delete',
            'target_type' => 'transaction',
            'target_id' => $transactionId,
        ]);
        $this->assertSoftDeleted('transactions', ['id' => $transactionId]);
    }

    public function test_transaction_validation_rules(): void
    {
        [$owner, $bookkeeper, $member, $family, $cash, $bank, $food, $salary] = $this->seedFamily();
        Sanctum::actingAs($bookkeeper);
        $url = "/api/v1/families/{$family->id}/transactions";

        // 金额必须大于 0
        $this->postJson($url, [
            'type' => 'expense',
            'amount_cents' => 0,
            'account_id' => $cash->id,
            'category_id' => $food->id,
        ])->assertStatus(422)->assertJsonPath('code', 10001);

        // 账户必须属于当前家庭
        $otherOwner = $this->makeUser('其他家庭管理员');
        $otherFamily = $this->createFamilyAs($otherOwner, '李家');
        $otherAccount = $this->createAccount($otherFamily, '其他现金');
        $this->postJson($url, [
            'type' => 'expense',
            'amount_cents' => 100,
            'account_id' => $otherAccount->id,
            'category_id' => $food->id,
        ])->assertStatus(422)->assertJsonPath('code', 10001);

        // 分类类型必须匹配
        $this->postJson($url, [
            'type' => 'expense',
            'amount_cents' => 100,
            'account_id' => $cash->id,
            'category_id' => $salary->id,
        ])->assertStatus(422)->assertJsonPath('code', 10001);

        // 转账转出与转入账户不能相同
        $this->postJson($url, [
            'type' => 'transfer',
            'amount_cents' => 100,
            'account_id' => $cash->id,
            'to_account_id' => $cash->id,
        ])->assertStatus(422)->assertJsonPath('code', 10001);

        // 退款必须带 related_transaction_id
        $this->postJson($url, [
            'type' => 'refund',
            'amount_cents' => 100,
            'account_id' => $cash->id,
            'category_id' => $food->id,
        ])->assertStatus(422)->assertJsonPath('code', 10001);

        // 合法退款：自动继承原支出分类
        $expenseId = $this->postJson($url, [
            'type' => 'expense',
            'amount_cents' => 5000,
            'account_id' => $cash->id,
            'category_id' => $food->id,
        ])->assertStatus(201)->json('data.id');

        $this->postJson($url, [
            'type' => 'refund',
            'amount_cents' => 2000,
            'account_id' => $cash->id,
            'related_transaction_id' => $expenseId,
        ])
            ->assertStatus(201)
            ->assertJsonPath('data.category_id', $food->id);
    }

    public function test_idempotency_key_returns_same_transaction(): void
    {
        [$owner, $bookkeeper, $member, $family, $cash, $bank, $food, $salary] = $this->seedFamily();
        Sanctum::actingAs($bookkeeper);

        $url = "/api/v1/families/{$family->id}/transactions";
        $payload = [
            'type' => 'expense',
            'amount_cents' => 8800,
            'account_id' => $cash->id,
            'category_id' => $food->id,
        ];

        $first = $this->withHeader('Idempotency-Key', 'tx-key-001')
            ->postJson($url, $payload)
            ->assertStatus(201);

        $second = $this->withHeader('Idempotency-Key', 'tx-key-001')
            ->postJson($url, $payload)
            ->assertStatus(200)
            ->assertJsonPath('code', 0);

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertDatabaseCount('transactions', 1);
    }
}
