<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admins', function (Blueprint $table) {
            $table->string('role', 32)->default('super_admin')->after('password')->index();
            $table->timestamp('disabled_at')->nullable()->after('role')->index();
            $table->timestamp('last_login_at')->nullable()->after('disabled_at');
            $table->string('last_login_ip', 45)->nullable()->after('last_login_at');
        });

        Schema::create('admin_login_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->constrained('admins')->cascadeOnDelete();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('logged_in_at');
            $table->timestamps();

            $table->index(['admin_id', 'logged_in_at']);
            $table->index('logged_in_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_login_logs');

        Schema::table('admins', function (Blueprint $table) {
            $table->dropIndex(['role']);
            $table->dropIndex(['disabled_at']);
            $table->dropColumn(['role', 'disabled_at', 'last_login_at', 'last_login_ip']);
        });
    }
};
