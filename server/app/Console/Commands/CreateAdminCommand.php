<?php

namespace App\Console\Commands;

use App\Models\Admin;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateAdminCommand extends Command
{
    protected $signature = 'admin:create
        {--name= : 管理员名称，默认读取 ADMIN_NAME}
        {--email= : 管理员邮箱，默认读取 ADMIN_EMAIL}
        {--password= : 管理员密码，默认读取 ADMIN_PASSWORD}';

    protected $description = '创建或更新运营端初始管理员（凭证来自环境变量或命令选项，不写死密码）';

    public function handle(): int
    {
        $name = (string) ($this->option('name') ?: config('admin.name', '平台管理员'));
        $email = trim((string) ($this->option('email') ?: config('admin.email', '')));
        $password = (string) ($this->option('password') ?: config('admin.password', ''));

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password],
            [
                'name' => ['required', 'string', 'max:50'],
                'email' => ['required', 'email', 'max:255'],
                'password' => ['required', 'string', 'min:8'],
            ],
            [
                'name.required' => '请提供管理员名称（ADMIN_NAME 或 --name）',
                'email.required' => '请提供管理员邮箱（ADMIN_EMAIL 或 --email）',
                'email.email' => '管理员邮箱格式不正确',
                'password.required' => '请提供管理员密码（ADMIN_PASSWORD 或 --password）',
                'password.min' => '管理员密码长度至少 8 位',
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $email = strtolower($email);

        $admin = Admin::query()->firstOrNew(['email' => $email]);
        $admin->name = $name;
        $admin->password = $password;

        if (! $admin->exists) {
            $admin->role = Admin::ROLE_SUPER_ADMIN;
        }

        $admin->save();
        $wasRecentlyCreated = $admin->wasRecentlyCreated;

        $action = $wasRecentlyCreated ? '已创建' : '已更新';

        $this->info("{$action}运营端管理员：{$admin->email}（ID: {$admin->id}）");

        return self::SUCCESS;
    }
}
