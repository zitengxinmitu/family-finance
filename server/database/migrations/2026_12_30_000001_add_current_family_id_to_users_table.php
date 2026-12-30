<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('current_family_id')->nullable()->after('disabled_at');
            $table->index('current_family_id');
            $table->foreign('current_family_id')->references('id')->on('families')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['current_family_id']);
            $table->dropIndex(['current_family_id']);
            $table->dropColumn('current_family_id');
        });
    }
};
