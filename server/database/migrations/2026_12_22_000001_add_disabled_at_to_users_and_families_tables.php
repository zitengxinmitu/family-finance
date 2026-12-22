<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('disabled_at')->nullable()->after('remember_token')->index();
        });

        Schema::table('families', function (Blueprint $table) {
            $table->timestamp('disabled_at')->nullable()->after('owner_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['disabled_at']);
            $table->dropColumn('disabled_at');
        });

        Schema::table('families', function (Blueprint $table) {
            $table->dropIndex(['disabled_at']);
            $table->dropColumn('disabled_at');
        });
    }
};
