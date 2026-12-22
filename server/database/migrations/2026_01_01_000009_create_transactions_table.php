<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained('families')->cascadeOnDelete();
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignId('to_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->foreignId('member_id')->constrained('users')->restrictOnDelete();
            $table->enum('type', ['expense', 'income', 'transfer', 'refund', 'adjustment']);
            $table->bigInteger('amount_cents');
            $table->dateTime('occurred_at');
            $table->text('note')->nullable();
            $table->foreignId('related_transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['family_id', 'occurred_at']);
            $table->index(['family_id', 'deleted_at', 'occurred_at']);
            $table->index(['family_id', 'type']);
            $table->index(['family_id', 'category_id']);
            $table->index(['family_id', 'account_id']);
            $table->index(['family_id', 'to_account_id']);
            $table->index(['family_id', 'member_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
