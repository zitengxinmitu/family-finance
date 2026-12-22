<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained('families')->cascadeOnDelete();
            $table->char('period', 7);
            $table->enum('scope', ['total', 'category']);
            $table->foreignId('category_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->bigInteger('amount_cents');
            $table->timestamps();

            $table->unique(['family_id', 'period', 'scope', 'category_id']);
            $table->index(['family_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budgets');
    }
};
