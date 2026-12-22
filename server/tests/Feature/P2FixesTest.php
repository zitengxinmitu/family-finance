<?php

namespace Tests\Feature;

use App\Modules\Family\Models\FamilyMember;
use App\Modules\Ledger\Models\File;
use App\Modules\Ledger\Models\Transaction;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\FamilyTestHelpers;
use Tests\TestCase;

class P2FixesTest extends TestCase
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
        $bank = $this->createAccount($family, '银行卡', 'bank', 0);
        $food = $this->createCategory($family, '餐饮', 'expense');
        $transport = $this->createCategory($family, '交通', 'expense');
        $salary = $this->createCategory($family, '工资', 'income');

        return [$owner, $bookkeeper, $member, $family, $cash, $bank, $food, $transport, $salary];
    }

    public function test_refund_is_attributed_to_original_expense_member_and_category(): void
    {
        [$owner, $bookkeeper, $member, $family, $cash, $bank, $food, $transport] = $this->seedFamily();
        $url = "/api/v1/families/{$family->id}/transactions";

        Sanctum::actingAs($owner);
        $this->putJson('/api/v1/budgets', [
            'family_id' => $family->id,
            'period' => '2026-12',
            'items' => [
                ['scope' => 'total', 'amount_cents' => 20000],
                ['scope' => 'category', 'category_id' => $food->id, 'amount_cents' => 10000],
                ['scope' => 'category', 'category_id' => $transport->id, 'amount_cents' => 10000],
            ],
        ])->assertOk();

        $expenseId = $this->postJson($url, [
            'type' => 'expense',
            'amount_cents' => 10000,
            'account_id' => $cash->id,
            'category_id' => $food->id,
            'occurred_at' => '2026-12-05T10:00:00+08:00',
        ])->assertStatus(201)->json('data.id');

        Sanctum::actingAs($bookkeeper);
        $refundId = $this->postJson($url, [
            'type' => 'refund',
            'amount_cents' => 3000,
            'account_id' => $cash->id,
            'related_transaction_id' => $expenseId,
            'occurred_at' => '2026-12-06T10:00:00+08:00',
        ])->assertStatus(201)->assertJsonPath('data.category_id', $food->id)->json('data.id');

        // 模拟历史脏数据：退款自身分类被改成其他分类，统计仍应归属原支出分类
        DB::table('transactions')->where('id', $refundId)->update(['category_id' => $transport->id]);

        Sanctum::actingAs($owner);
        $monthly = $this->getJson("/api/v1/reports/monthly?family_id={$family->id}&period=2026-12")
            ->assertOk()
            ->assertJsonPath('data.expense_cents', 7000);

        $byMember = collect($monthly->json('data.by_member'));
        $ownerRow = $byMember->firstWhere('member_id', $owner->id);
        $this->assertNotNull($ownerRow);
        $this->assertSame(7000, $ownerRow['expense_cents']);
        $this->assertNull($byMember->firstWhere('member_id', $bookkeeper->id));

        $byCategory = collect($monthly->json('data.by_category'));
        $foodRow = $byCategory->firstWhere('category_id', $food->id);
        $this->assertNotNull($foodRow);
        $this->assertSame(7000, $foodRow['amount_cents']);
        $this->assertNull($byCategory->firstWhere('category_id', $transport->id));

        $budgets = collect(
            $this->getJson("/api/v1/budgets?family_id={$family->id}&period=2026-12")
                ->assertOk()
                ->json('data.items')
        );
        $total = $budgets->firstWhere('scope', 'total');
        $this->assertSame(7000, $total['used_cents']);
        $foodBudget = $budgets->first(
            fn (array $item) => $item['scope'] === 'category' && $item['category_id'] === $food->id
        );
        $transportBudget = $budgets->first(
            fn (array $item) => $item['scope'] === 'category' && $item['category_id'] === $transport->id
        );
        $this->assertSame(7000, $foodBudget['used_cents']);
        $this->assertSame(0, $transportBudget['used_cents']);
    }

    public function test_budget_used_cents_is_not_negative_for_cross_period_refund(): void
    {
        [$owner, , , $family, $cash, , $food] = $this->seedFamily();
        $url = "/api/v1/families/{$family->id}/transactions";
        Sanctum::actingAs($owner);

        $expenseId = $this->postJson($url, [
            'type' => 'expense',
            'amount_cents' => 5000,
            'account_id' => $cash->id,
            'category_id' => $food->id,
            'occurred_at' => '2026-11-10T10:00:00+08:00',
        ])->assertStatus(201)->json('data.id');

        $this->postJson($url, [
            'type' => 'refund',
            'amount_cents' => 5000,
            'account_id' => $cash->id,
            'related_transaction_id' => $expenseId,
            'occurred_at' => '2026-12-05T10:00:00+08:00',
        ])->assertStatus(201);

        $this->putJson('/api/v1/budgets', [
            'family_id' => $family->id,
            'period' => '2026-12',
            'items' => [
                ['scope' => 'total', 'amount_cents' => 10000],
                ['scope' => 'category', 'category_id' => $food->id, 'amount_cents' => 10000],
            ],
        ])->assertOk();

        $items = collect(
            $this->getJson("/api/v1/budgets?family_id={$family->id}&period=2026-12")
                ->assertOk()
                ->json('data.items')
        );
        $total = $items->firstWhere('scope', 'total');
        $category = $items->firstWhere('category_id', $food->id);

        $this->assertSame(0, $total['used_cents']);
        $this->assertSame(0, $category['used_cents']);
        $this->assertSame(10000, $total['remaining_cents']);
        $this->assertSame(0, $total['usage']);
        $this->assertFalse($total['exceeded']);
    }

    public function test_budget_copy_requires_source_and_explicit_overwrite(): void
    {
        [$owner, , , $family, , , $food, $transport] = $this->seedFamily();
        Sanctum::actingAs($owner);

        $this->postJson('/api/v1/budgets/copy', [
            'family_id' => $family->id,
            'from_period' => '2025-01',
            'to_period' => '2025-02',
        ])
            ->assertStatus(409)
            ->assertJsonPath('code', 40001)
            ->assertJsonPath('message', '源周期没有可复制的预算');

        $this->putJson('/api/v1/budgets', [
            'family_id' => $family->id,
            'period' => '2026-11',
            'items' => [
                ['scope' => 'total', 'amount_cents' => 50000],
                ['scope' => 'category', 'category_id' => $food->id, 'amount_cents' => 20000],
            ],
        ])->assertOk();

        $this->putJson('/api/v1/budgets', [
            'family_id' => $family->id,
            'period' => '2026-12',
            'items' => [
                ['scope' => 'total', 'amount_cents' => 999],
                ['scope' => 'category', 'category_id' => $transport->id, 'amount_cents' => 3000],
            ],
        ])->assertOk();

        $this->postJson('/api/v1/budgets/copy', [
            'family_id' => $family->id,
            'from_period' => '2026-11',
            'to_period' => '2026-12',
        ])
            ->assertStatus(409)
            ->assertJsonPath('code', 40001)
            ->assertJsonPath('message', '目标周期已存在预算，如需覆盖请传 overwrite=true');

        $this->assertDatabaseHas('budgets', [
            'family_id' => $family->id,
            'period' => '2026-12',
            'scope' => 'total',
            'amount_cents' => 999,
        ]);

        $this->postJson('/api/v1/budgets/copy', [
            'family_id' => $family->id,
            'from_period' => '2026-11',
            'to_period' => '2026-12',
            'overwrite' => true,
        ])
            ->assertOk()
            ->assertJsonPath('code', 0);

        $this->assertDatabaseHas('budgets', [
            'family_id' => $family->id,
            'period' => '2026-12',
            'scope' => 'total',
            'category_id' => null,
            'amount_cents' => 50000,
        ]);
        $this->assertDatabaseHas('budgets', [
            'family_id' => $family->id,
            'period' => '2026-12',
            'scope' => 'category',
            'category_id' => $food->id,
            'amount_cents' => 20000,
        ]);
        $this->assertDatabaseMissing('budgets', [
            'family_id' => $family->id,
            'period' => '2026-12',
            'scope' => 'category',
            'category_id' => $transport->id,
        ]);
    }

    public function test_budget_upsert_rejects_duplicate_items_and_archived_category(): void
    {
        [$owner, , , $family, , , $food] = $this->seedFamily();
        Sanctum::actingAs($owner);

        $this->putJson('/api/v1/budgets', [
            'family_id' => $family->id,
            'period' => '2026-12',
            'items' => [
                ['scope' => 'total', 'amount_cents' => 1000],
                ['scope' => 'total', 'amount_cents' => 2000],
            ],
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 10001)
            ->assertJsonPath('message', '总预算项重复');

        $this->putJson('/api/v1/budgets', [
            'family_id' => $family->id,
            'period' => '2026-12',
            'items' => [
                ['scope' => 'category', 'category_id' => $food->id, 'amount_cents' => 1000],
                ['scope' => 'category', 'category_id' => $food->id, 'amount_cents' => 2000],
            ],
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 10001)
            ->assertJsonPath('message', '同一分类预算项重复');

        $food->update(['archived' => true]);

        $this->putJson('/api/v1/budgets', [
            'family_id' => $family->id,
            'period' => '2026-12',
            'items' => [
                ['scope' => 'category', 'category_id' => $food->id, 'amount_cents' => 1000],
            ],
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 10001)
            ->assertJsonPath('message', '分类已归档，无法设置预算');
    }

    public function test_category_parent_archive_and_duplicate_name_are_rejected(): void
    {
        [$owner, , , $family, , , $food, $transport, $salary] = $this->seedFamily();
        $base = "/api/v1/families/{$family->id}/categories";
        Sanctum::actingAs($owner);

        $this->postJson($base, [
            'type' => 'expense',
            'name' => '餐饮',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 10001)
            ->assertJsonPath('message', '同家庭同类型同层级下已存在同名分类');

        // 不同类型允许同名
        $this->postJson($base, [
            'type' => 'income',
            'name' => '餐饮',
        ])->assertStatus(201);

        $this->postJson($base, [
            'type' => 'expense',
            'name' => '外卖',
            'parent_id' => $food->id,
        ])->assertStatus(201);

        $this->postJson($base, [
            'type' => 'expense',
            'name' => '外卖',
            'parent_id' => $food->id,
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 10001)
            ->assertJsonPath('message', '同家庭同类型同层级下已存在同名分类');

        $food->update(['archived' => true]);

        $this->postJson($base, [
            'type' => 'expense',
            'name' => '堂食',
            'parent_id' => $food->id,
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 10001)
            ->assertJsonPath('message', '父分类已归档，无法使用');

        $this->patchJson("{$base}/{$transport->id}", [
            'name' => '外卖',
            'parent_id' => $food->id,
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 10001)
            ->assertJsonPath('message', '父分类已归档，无法使用');

        // 同层级重名校验（更新）
        $this->patchJson("{$base}/{$transport->id}", [
            'name' => '餐饮',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 10001)
            ->assertJsonPath('message', '同家庭同类型同层级下已存在同名分类');

        $this->patchJson("{$base}/{$salary->id}", [
            'name' => '奖金',
        ])->assertOk();
    }

    public function test_transaction_keyword_search_escapes_like_wildcards(): void
    {
        [$owner, , , $family, $cash, , $food] = $this->seedFamily();
        $url = "/api/v1/families/{$family->id}/transactions";
        Sanctum::actingAs($owner);

        $notes = ['100% 折扣', '100元 折扣', 'a_b 备注', 'axb 备注', '反斜杠\\备注', '感叹号!备注'];

        foreach ($notes as $note) {
            $this->postJson($url, [
                'type' => 'expense',
                'amount_cents' => 100,
                'account_id' => $cash->id,
                'category_id' => $food->id,
                'note' => $note,
                'occurred_at' => '2026-12-05T10:00:00+08:00',
            ])->assertStatus(201);
        }

        $cases = [
            '%' => '100% 折扣',
            '_' => 'a_b 备注',
            '\\' => '反斜杠\\备注',
            '!' => '感叹号!备注',
        ];

        foreach ($cases as $keyword => $expectedNote) {
            $response = $this->getJson($url.'?keyword='.rawurlencode($keyword))
                ->assertOk()
                ->assertJsonPath('code', 0)
                ->assertJsonPath('data.total', 1);

            $this->assertSame($expectedNote, $response->json('data.items.0.note'));
        }
    }

    public function test_upload_sanitizes_original_name_and_cleans_files_on_detach_and_delete(): void
    {
        Storage::fake('local');
        [$owner, $bookkeeper, , $family, $cash, , $food] = $this->seedFamily();
        $txUrl = "/api/v1/families/{$family->id}/transactions";

        Sanctum::actingAs($bookkeeper);

        $longName = str_repeat('文', 300).'.pdf';
        $upload = $this->post('/api/v1/uploads', [
            'family_id' => $family->id,
            'file' => UploadedFile::fake()->create($longName, 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(201)
            ->assertJsonPath('code', 0);

        $originalName = $upload->json('data.original_name');
        $this->assertLessThanOrEqual(255, mb_strlen($originalName));
        $this->assertSame(mb_substr($longName, 0, 255), $originalName);
        $uploadFileId = $upload->json('data.file_id');
        $uploadPath = File::query()->whereKey($uploadFileId)->value('path');

        $this->post('/api/v1/uploads', [
            'family_id' => $family->id,
            'file' => UploadedFile::fake()->create('bad'."\x01".'name.pdf', 5, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(201)
            ->assertJsonPath('data.original_name', 'badname.pdf');

        $transactionId = $this->postJson($txUrl, [
            'type' => 'expense',
            'amount_cents' => 1000,
            'account_id' => $cash->id,
            'category_id' => $food->id,
            'attachment_ids' => [$uploadFileId],
        ])->assertStatus(201)->json('data.id');

        $this->patchJson("{$txUrl}/{$transactionId}", [
            'attachment_ids' => [],
        ])->assertOk();

        $this->assertDatabaseMissing('files', ['id' => $uploadFileId]);
        Storage::disk('local')->assertMissing($uploadPath);

        $secondUpload = $this->post('/api/v1/uploads', [
            'family_id' => $family->id,
            'file' => UploadedFile::fake()->create('receipt.pdf', 5, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(201);

        $secondFileId = $secondUpload->json('data.file_id');
        $secondPath = File::query()->whereKey($secondFileId)->value('path');

        $secondTxId = $this->postJson($txUrl, [
            'type' => 'expense',
            'amount_cents' => 1000,
            'account_id' => $cash->id,
            'category_id' => $food->id,
            'attachment_ids' => [$secondFileId],
        ])->assertStatus(201)->json('data.id');

        $this->deleteJson("{$txUrl}/{$secondTxId}")->assertOk();

        $this->assertDatabaseMissing('files', ['id' => $secondFileId]);
        Storage::disk('local')->assertMissing($secondPath);
    }

    public function test_shared_file_is_kept_until_last_transaction_detaches(): void
    {
        Storage::fake('local');
        [$owner, $bookkeeper, , $family, $cash, , $food] = $this->seedFamily();
        $txUrl = "/api/v1/families/{$family->id}/transactions";
        Sanctum::actingAs($bookkeeper);

        $upload = $this->post('/api/v1/uploads', [
            'family_id' => $family->id,
            'file' => UploadedFile::fake()->create('shared.pdf', 5, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(201);
        $fileId = $upload->json('data.file_id');

        $txA = $this->postJson($txUrl, [
            'type' => 'expense',
            'amount_cents' => 1000,
            'account_id' => $cash->id,
            'category_id' => $food->id,
            'attachment_ids' => [$fileId],
        ])->assertStatus(201)->json('data.id');

        $txB = $this->postJson($txUrl, [
            'type' => 'expense',
            'amount_cents' => 1000,
            'account_id' => $cash->id,
            'category_id' => $food->id,
            'attachment_ids' => [$fileId],
        ])->assertStatus(201)->json('data.id');

        $this->patchJson("{$txUrl}/{$txA}", ['attachment_ids' => []])->assertOk();
        $this->assertDatabaseHas('files', ['id' => $fileId]);

        $this->patchJson("{$txUrl}/{$txB}", ['attachment_ids' => []])->assertOk();
        $this->assertDatabaseMissing('files', ['id' => $fileId]);
    }

    public function test_noop_transaction_update_does_not_touch_timestamp_or_audit_log(): void
    {
        [$owner, $bookkeeper, , $family, $cash, , $food] = $this->seedFamily();
        $url = "/api/v1/families/{$family->id}/transactions";

        Sanctum::actingAs($bookkeeper);
        $transactionId = $this->postJson($url, [
            'type' => 'expense',
            'amount_cents' => 10000,
            'account_id' => $cash->id,
            'category_id' => $food->id,
        ])->assertStatus(201)->json('data.id');

        DB::table('transactions')->where('id', $transactionId)->update([
            'updated_at' => '2020-01-01 00:00:00',
        ]);

        Sanctum::actingAs($owner);
        $this->patchJson("{$url}/{$transactionId}", [])
            ->assertOk()
            ->assertJsonPath('data.updated_at', '2020-01-01T00:00:00+08:00');

        $this->assertSame(
            '2020-01-01 00:00:00',
            DB::table('transactions')->where('id', $transactionId)->value('updated_at')
        );
        $this->assertDatabaseMissing('audit_logs', [
            'family_id' => $family->id,
            'action' => 'transaction.update',
            'target_id' => $transactionId,
        ]);
    }

    public function test_idempotency_fingerprint_is_normalized_and_replay_returns_fresh_transaction(): void
    {
        [$owner, $bookkeeper, , $family, $cash, , $food] = $this->seedFamily();
        $url = "/api/v1/families/{$family->id}/transactions";
        Sanctum::actingAs($owner);

        $basePayload = [
            'type' => 'expense',
            'amount_cents' => 1000,
            'account_id' => $cash->id,
            'category_id' => $food->id,
            'occurred_at' => '2026-12-05T09:00:00+08:00',
        ];

        $first = $this->withHeader('Idempotency-Key', 'norm-key')
            ->postJson($url, $basePayload)
            ->assertStatus(201);

        $transactionId = $first->json('data.id');

        $this->withHeader('Idempotency-Key', 'norm-key')
            ->postJson($url, [
                'occurred_at' => '2026-12-05 09:00:00',
                'member_id' => $owner->id,
            ] + $basePayload)
            ->assertStatus(200)
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.id', $transactionId);

        $this->patchJson("{$url}/{$transactionId}", ['amount_cents' => 2500])
            ->assertOk()
            ->assertJsonPath('data.amount_cents', 2500);

        $this->withHeader('Idempotency-Key', 'norm-key')
            ->postJson($url, $basePayload)
            ->assertStatus(200)
            ->assertJsonPath('data.id', $transactionId)
            ->assertJsonPath('data.amount_cents', 2500);

        DB::table('idempotency_keys')->where('key', 'norm-key')->update([
            'created_at' => now()->subDays(10),
        ]);
        Artisan::call('idempotency:prune', ['--days' => 7]);
        $this->assertDatabaseMissing('idempotency_keys', ['key' => 'norm-key']);
    }

    public function test_reconciliation_rejects_future_occurred_at(): void
    {
        [$owner, , , $family, $cash] = $this->seedFamily();
        Sanctum::actingAs($owner);

        $this->postJson("/api/v1/families/{$family->id}/reconciliations", [
            'account_id' => $cash->id,
            'actual_balance_cents' => 1000,
            'occurred_at' => now()->addDay()->toIso8601String(),
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 10001)
            ->assertJsonPath('message', '对账时间不能晚于当前时间');

        $this->assertDatabaseMissing('transactions', [
            'family_id' => $family->id,
            'type' => Transaction::TYPE_ADJUSTMENT,
        ]);
    }

    public function test_budget_category_has_foreign_key_and_total_uses_null_category(): void
    {
        [$owner, , , $family, , , $food] = $this->seedFamily();
        Sanctum::actingAs($owner);

        $this->putJson('/api/v1/budgets', [
            'family_id' => $family->id,
            'period' => '2026-12',
            'items' => [
                ['scope' => 'total', 'amount_cents' => 10000],
                ['scope' => 'category', 'category_id' => $food->id, 'amount_cents' => 5000],
            ],
        ])->assertOk();

        $this->assertDatabaseHas('budgets', [
            'family_id' => $family->id,
            'period' => '2026-12',
            'scope' => 'total',
            'category_id' => null,
        ]);

        $this->expectException(QueryException::class);
        DB::table('categories')->where('id', $food->id)->delete();
    }

    public function test_member_invite_budget_and_dissolve_actions_are_audited(): void
    {
        $owner = $this->makeUser('管理员');
        $family = $this->createFamilyAs($owner, '张家');
        $joiner = $this->makeUser('新成员');
        Sanctum::actingAs($owner);

        $code = $this->postJson("/api/v1/families/{$family->id}/invites", ['role' => 'member'])
            ->assertStatus(201)
            ->json('data.code');
        $this->assertDatabaseHas('audit_logs', [
            'family_id' => $family->id,
            'user_id' => $owner->id,
            'action' => 'invite.create',
        ]);

        Sanctum::actingAs($joiner);
        $this->postJson('/api/v1/families/join', ['invite_code' => $code])
            ->assertOk();
        $this->assertDatabaseHas('audit_logs', [
            'family_id' => $family->id,
            'user_id' => $joiner->id,
            'action' => 'member.join',
        ]);

        Sanctum::actingAs($owner);
        $this->patchJson("/api/v1/families/{$family->id}/members/{$joiner->id}", ['role' => 'bookkeeper'])
            ->assertOk();
        $this->assertDatabaseHas('audit_logs', [
            'family_id' => $family->id,
            'user_id' => $owner->id,
            'action' => 'member.role_change',
        ]);

        $leaver = $this->makeUser('退出的成员');
        $this->addMember($family, $leaver, FamilyMember::ROLE_MEMBER);
        Sanctum::actingAs($leaver);
        $this->deleteJson("/api/v1/families/{$family->id}/members/me")
            ->assertOk();
        $this->assertDatabaseHas('audit_logs', [
            'family_id' => $family->id,
            'user_id' => $leaver->id,
            'action' => 'member.leave',
        ]);

        Sanctum::actingAs($owner);
        $this->deleteJson("/api/v1/families/{$family->id}/members/{$joiner->id}")
            ->assertOk();
        $this->assertDatabaseHas('audit_logs', [
            'family_id' => $family->id,
            'user_id' => $owner->id,
            'action' => 'member.remove',
        ]);

        $this->putJson('/api/v1/budgets', [
            'family_id' => $family->id,
            'period' => '2026-12',
            'items' => [
                ['scope' => 'total', 'amount_cents' => 10000],
            ],
        ])->assertOk();
        $this->assertDatabaseHas('audit_logs', [
            'family_id' => $family->id,
            'action' => 'budget.update',
        ]);

        $this->postJson('/api/v1/budgets/copy', [
            'family_id' => $family->id,
            'from_period' => '2026-12',
            'to_period' => '2027-01',
        ])->assertOk();
        $this->assertDatabaseHas('audit_logs', [
            'family_id' => $family->id,
            'action' => 'budget.copy',
        ]);

        $this->deleteJson("/api/v1/families/{$family->id}")
            ->assertOk();
        $this->assertDatabaseHas('audit_logs', [
            'family_id' => $family->id,
            'user_id' => $owner->id,
            'action' => 'family.dissolve',
        ]);
    }

    public function test_method_not_allowed_keeps_documented_error_code(): void
    {
        $this->deleteJson('/api/v1/health')
            ->assertStatus(405)
            ->assertJsonPath('code', 40001);
    }
}
