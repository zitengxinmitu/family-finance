<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('votes', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->change();
            $table->unsignedBigInteger('created_by_admin_id')->nullable()->after('created_by');
            $table->index('created_by_admin_id');
            $table->foreign('created_by_admin_id')->references('id')->on('admins')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('votes', function (Blueprint $table) {
            $table->dropForeign(['created_by_admin_id']);
            $table->dropIndex(['created_by_admin_id']);
            $table->dropColumn('created_by_admin_id');
            $table->foreignId('created_by')->nullable(false)->change();
        });
    }
};
