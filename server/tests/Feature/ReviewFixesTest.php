<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Auth\Models\UserIdentity;
use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Models\Account;
use App\Modules\Ledger\Models\Category;
use App\Modules\Ledger\Models\File;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\FamilyTestHelpers;
use Tests\TestCase;

class ReviewFixesTest extends TestCase
{
    use FamilyTestHelpers;
    use RefreshDatabase;

    private function seedFamily(): array
    {
        $owner = $this->makeUser('管理员');
        $family = $this->createFamilyAs($owner, '张家');
        $bookkeeper = $this->makeUser('记账员');
        $this->addMember($family, $bookkeeper, 'bookkeeper');
        $member = $this->makeUser('成员');
        $this->addMember($family, $member, 'member');

        $cash = $this->createAccount($family, '现金', 'cash', 0);
        $food = $this->createCategory($family, '餐饮', 'expense');
        $transport = $this->createCategory($family, '交通', 'expense');

        return [$owner, $bookkeeper, $member, $family, $cash, $food, $transport];
    }

    public function test_category_type_cannot_change_when_referenced_by_transactions_or_budgets(): void
    {
        [$owner, $bookkeeper, $member, $family, $cash, $food, $transport] = $this->seedFamily();
        Sanctum::actingAs($owner);

        $this->postJson("/api/v1/families/{$family->id}/transactions", [
            'type' => 'expense',
            'amount_cents' => 1000,
            'account_id' => $cash->id,
            'category_id' => $food->id,
        ])->assertStatus(201);

        $this->patchJson("/api/v1/families/{$family->id}/categories/{$food->id}", [
            'type' => 'income',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 10001)
            ->assertJsonPath('message', '该分类存在关联流水，不能修改分类类型');

        $this->putJson('/api/v1/budgets', [
            'family_id' => $family->id,
            'period' => '2026-12',
            'items' => [
                ['scope' => 'category', 'category_id' => $transport->id, 'amount_cents' => 5000],
            ],
        ])->assertOk();

        $this->patchJson("/api/v1/families/{$family->id}/categories/{$transport->id}", [
            'type' => 'income',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 10001)
            ->assertJsonPath('message', '该分类存在关联预算，不能修改分类类型');
    }

    public function test_expense_with_refund_cannot_be_deleted_and_refund_limits_are_enforced(): void
    {
        [$owner, $bookkeeper, $member, $family, $cash, $food, $transport] = $this->seedFamily();
        Sanctum::actingAs($bookkeeper);
        $url = "/api/v1/families/{$family->id}/transactions";

        $expenseId = $this->postJson($url, [
            'type' => 'expense',
            'amount_cents' => 10000,
            'account_id' => $cash->id,
            'category_id' => $food->id,
        ])->assertStatus(201)->json('data.id');

        $refundId = $this->postJson($url, [
            'type' => 'refund',
            'amount_cents' => 3000,
            'account_id' => $cash->id,
            'related_transaction_id' => $expenseId,
        ])
            ->assertStatus(201)
            ->assertJsonPath('data.category_id', $food->id)
            ->json('data.id');

        $this->deleteJson("{$url}/{$expenseId}")
            ->assertStatus(409)
            ->assertJsonPath('code', 40001);

        $this->postJson($url, [
            'type' => 'refund',
            'amount_cents' => 8000,
            'account_id' => $cash->id,
            'related_transaction_id' => $expenseId,
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 10001);

        $this->postJson($url, [
            'type' => 'refund',
            'amount_cents' => 1000,
            'account_id' => $cash->id,
            'category_id' => $transport->id,
            'related_transaction_id' => $expenseId,
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 10001);

        $this->patchJson("{$url}/{$refundId}", [
            'amount_cents' => 8000,
        ])
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.amount_cents', 8000);
    }

    public function test_refund_update_reinherits_category_from_new_related_expense(): void
    {
        [$owner, $bookkeeper, $member, $family, $cash, $food, $transport] = $this->seedFamily();
        Sanctum::actingAs($owner);
        $url = "/api/v1/families/{$family->id}/transactions";

        $expenseFoodId = $this->postJson($url, [
            'type' => 'expense',
            'amount_cents' => 5000,
            'account_id' => $cash->id,
            'category_id' => $food->id,
        ])->assertStatus(201)->json('data.id');

        $expenseTransportId = $this->postJson($url, [
            'type' => 'expense',
            'amount_cents' => 5000,
            'account_id' => $cash->id,
            'category_id' => $transport->id,
        ])->assertStatus(201)->json('data.id');

        $refundId = $this->postJson($url, [
            'type' => 'refund',
            'amount_cents' => 1000,
            'account_id' => $cash->id,
            'related_transaction_id' => $expenseFoodId,
        ])->assertStatus(201)->assertJsonPath('data.category_id', $food->id)->json('data.id');

        $this->patchJson("{$url}/{$refundId}", [
            'related_transaction_id' => $expenseTransportId,
        ])
            ->assertOk()
            ->assertJsonPath('data.category_id', $transport->id);
    }

    public function test_adjustment_cannot_be_updated_or_deleted_via_transaction_endpoints(): void
    {
        [$owner, $bookkeeper, $member, $family, $cash, $food, $transport] = $this->seedFamily();
        Sanctum::actingAs($owner);

        $this->postJson("/api/v1/families/{$family->id}/transactions", [
            'type' => 'income',
            'amount_cents' => 10000,
            'account_id' => $cash->id,
            'occurred_at' => now()->subMinutes(5)->toIso8601String(),
        ])->assertStatus(201);

        $adjustmentId = $this->postJson("/api/v1/families/{$family->id}/reconciliations", [
            'account_id' => $cash->id,
            'actual_balance_cents' => 11000,
            'occurred_at' => now()->toIso8601String(),
        ])->assertStatus(201)->json('data.transaction.id');

        $url = "/api/v1/families/{$family->id}/transactions/{$adjustmentId}";

        $this->patchJson($url, ['amount_cents' => 500])
            ->assertStatus(409)
            ->assertJsonPath('code', 40001);

        $this->deleteJson($url)
            ->assertStatus(409)
            ->assertJsonPath('code', 40001);
    }

    public function test_account_update_rejects_null_initial_balance(): void
    {
        [$owner, $bookkeeper, $member, $family, $cash, $food, $transport] = $this->seedFamily();
        Sanctum::actingAs($owner);

        $this->patchJson("/api/v1/families/{$family->id}/accounts/{$cash->id}", [
            'initial_balance_cents' => null,
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 10001);
    }

    public function test_missing_family_id_returns_validation_error_not_forbidden(): void
    {
        [$owner, $bookkeeper, $member, $family, $cash, $food, $transport] = $this->seedFamily();
        Sanctum::actingAs($owner);

        $this->getJson('/api/v1/budgets?period=2026-12')
            ->assertStatus(422)
            ->assertJsonPath('code', 10001);

        $this->getJson('/api/v1/reports/monthly?period=2026-12')
            ->assertStatus(422)
            ->assertJsonPath('code', 10001);

        $this->post('/api/v1/uploads', [], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('code', 10001);

        $otherOwner = $this->makeUser('其他家庭');
        $otherFamily = $this->createFamilyAs($otherOwner, '李家');
        Sanctum::actingAs($otherOwner);

        $this->getJson("/api/v1/budgets?family_id={$family->id}&period=2026-12")
            ->assertStatus(403)
            ->assertJsonPath('code', 30001);
    }

    public function test_invite_code_join_is_trimmed_and_case_insensitive(): void
    {
        [$owner, $bookkeeper, $member, $family, $cash, $food, $transport] = $this->seedFamily();
        Sanctum::actingAs($owner);

        $code = $this->postJson("/api/v1/families/{$family->id}/invites", ['role' => 'member'])
            ->assertStatus(201)
            ->json('data.code');

        $joiner = $this->makeUser('新成员');
        Sanctum::actingAs($joiner);

        $this->postJson('/api/v1/families/join', [
            'invite_code' => '  '.strtolower($code).'  ',
        ])
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.family.id', $family->id);
    }

    public function test_transfer_to_self_is_rejected(): void
    {
        [$owner, $bookkeeper, $member, $family, $cash, $food, $transport] = $this->seedFamily();
        Sanctum::actingAs($owner);

        $this->postJson("/api/v1/families/{$family->id}/transfer", [
            'user_id' => $owner->id,
        ])
            ->assertStatus(409)
            ->assertJsonPath('code', 40001);
    }

    public function test_reconcile_rejects_archived_account(): void
    {
        [$owner, $bookkeeper, $member, $family, $cash, $food, $transport] = $this->seedFamily();
        $cash->update(['archived' => true]);
        Sanctum::actingAs($owner);

        $this->postJson("/api/v1/families/{$family->id}/reconciliations", [
            'account_id' => $cash->id,
            'actual_balance_cents' => 1000,
            'occurred_at' => now()->toIso8601String(),
        ])
            ->assertStatus(409)
            ->assertJsonPath('code', 40001);
    }

    public function test_upload_and_authenticated_download(): void
    {
        Storage::fake('local');

        [$owner, $bookkeeper, $member, $family, $cash, $food, $transport] = $this->seedFamily();
        Sanctum::actingAs($bookkeeper);

        $file = UploadedFile::fake()->create('receipt.pdf', 100, 'application/pdf');

        $response = $this->post('/api/v1/uploads', [
            'family_id' => $family->id,
            'file' => $file,
        ], ['Accept' => 'application/json'])
            ->assertStatus(201)
            ->assertJsonPath('code', 0);

        $path = parse_url($response->json('data.url'), PHP_URL_PATH);

        Sanctum::actingAs($member);
        $this->get($path)->assertOk();

        $otherOwner = $this->makeUser('其他家庭');
        $otherFamily = $this->createFamilyAs($otherOwner, '李家');
        Sanctum::actingAs($otherOwner);

        $this->get($path)->assertStatus(403);
    }

    public function test_wechat_session_key_is_encrypted_and_login_works(): void
    {
        config([
            'services.wechat.appid' => 'wx-test-appid',
            'services.wechat.secret' => 'wx-test-secret',
        ]);

        Http::fake([
            '*api.weixin.qq.com/*' => Http::response([
                'openid' => 'openid-test-1',
                'session_key' => 'session-key-plain',
                'unionid' => 'unionid-test-1',
            ], 200),
        ]);

        $this->postJson('/api/v1/auth/login', ['code' => 'test-code'])
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonStructure(['data' => ['token', 'user', 'families']]);

        $identity = UserIdentity::query()->where('openid', 'openid-test-1')->first();
        $this->assertNotNull($identity);
        $this->assertSame('session-key-plain', $identity->credential);

        $rawCredential = DB::table('user_identities')->where('id', $identity->id)->value('credential');
        $this->assertNotSame('session-key-plain', $rawCredential);
    }

    public function test_family_dissolve_keeps_audit_logs_and_removes_uploaded_files(): void
    {
        Storage::fake('local');

        [$owner, $bookkeeper, $member, $family, $cash, $food, $transport] = $this->seedFamily();
        Sanctum::actingAs($owner);

        $this->postJson("/api/v1/families/{$family->id}/transactions", [
            'type' => 'income',
            'amount_cents' => 10000,
            'account_id' => $cash->id,
            'occurred_at' => now()->subMinutes(5)->toIso8601String(),
        ])->assertStatus(201);

        $this->postJson("/api/v1/families/{$family->id}/reconciliations", [
            'account_id' => $cash->id,
            'actual_balance_cents' => 11000,
            'occurred_at' => now()->toIso8601String(),
        ])->assertStatus(201);

        Sanctum::actingAs($bookkeeper);
        $file = UploadedFile::fake()->create('receipt.pdf', 100, 'application/pdf');
        $this->post('/api/v1/uploads', [
            'family_id' => $family->id,
            'file' => $file,
        ], ['Accept' => 'application/json'])->assertStatus(201);

        $storedPath = File::query()->where('family_id', $family->id)->value('path');

        Sanctum::actingAs($owner);
        $this->deleteJson("/api/v1/families/{$family->id}")
            ->assertOk()
            ->assertJsonPath('code', 0);

        $this->assertDatabaseMissing('families', ['id' => $family->id]);
        $this->assertDatabaseHas('audit_logs', [
            'family_id' => $family->id,
            'action' => 'ledger.reconcile',
        ]);
        Storage::disk('local')->assertMissing($storedPath);
    }

    public function test_idempotency_key_is_scoped_to_family_and_conflict_returns_409(): void
    {
        $owner = $this->makeUser('管理员');
        $familyA = $this->createFamilyAs($owner, '张家');
        $familyB = $this->createFamilyAs($owner, '李家');
        $cashA = $this->createAccount($familyA, '现金A');
        $cashB = $this->createAccount($familyB, '现金B');
        $foodA = $this->createCategory($familyA, '餐饮A');
        $foodB = $this->createCategory($familyB, '餐饮B');
        Sanctum::actingAs($owner);

        $payloadA = [
            'type' => 'expense',
            'amount_cents' => 1000,
            'account_id' => $cashA->id,
            'category_id' => $foodA->id,
        ];

        $payloadB = [
            'type' => 'expense',
            'amount_cents' => 1000,
            'account_id' => $cashB->id,
            'category_id' => $foodB->id,
        ];

        $this->withHeader('Idempotency-Key', 'shared-key')
            ->postJson("/api/v1/families/{$familyA->id}/transactions", $payloadA)
            ->assertStatus(201);

        $this->withHeader('Idempotency-Key', 'shared-key')
            ->postJson("/api/v1/families/{$familyB->id}/transactions", $payloadB)
            ->assertStatus(201);

        $this->withHeader('Idempotency-Key', 'shared-key')
            ->postJson("/api/v1/families/{$familyA->id}/transactions", [
                'type' => 'expense',
                'amount_cents' => 2000,
                'account_id' => $cashA->id,
                'category_id' => $foodA->id,
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 40001);
    }
}
