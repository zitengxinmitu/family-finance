<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\FamilyTestHelpers;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use FamilyTestHelpers;
    use RefreshDatabase;

    public function test_login_without_wechat_config_returns_business_error(): void
    {
        config([
            'services.wechat.appid' => '',
            'services.wechat.secret' => '',
        ]);

        $this->postJson('/api/v1/auth/login', ['code' => 'test-code'])
            ->assertStatus(400)
            ->assertJsonPath('code', 40001)
            ->assertJsonPath('message', '微信登录未配置：请在 .env 中设置 WECHAT_APPID 与 WECHAT_SECRET');
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/me')
            ->assertStatus(401)
            ->assertJsonPath('code', 10003);
    }

    public function test_phone_bind_returns_501(): void
    {
        $user = $this->makeUser('张三');
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/phone/bind', ['phone' => '13800000000'])
            ->assertStatus(501)
            ->assertJsonPath('code', 40001);
    }

    public function test_me_returns_user_and_families(): void
    {
        $user = $this->makeUser('张三');
        $family = $this->createFamilyAs($user, '张家');
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.name', '张三')
            ->assertJsonPath('data.current_family_id', $family->id)
            ->assertJsonPath('data.families.0.id', $family->id)
            ->assertJsonPath('data.families.0.role', 'owner')
            ->assertJsonPath('data.families.0.role_label', '创建者')
            ->assertJsonPath('data.families.0.member_count', 1);
    }
}
