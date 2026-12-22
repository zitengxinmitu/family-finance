<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained('families')->cascadeOnDelete();
            $table->string('name', 100);
            $table->enum('type', ['cash', 'bank', 'alipay', 'wechat', 'investment', 'other']);
            $table->bigInteger('initial_balance_cents')->default(0);
            $table->boolean('archived')->default(false);
            $table->integer('sort')->default(0);
            $table->timestamps();

            $table->index(['family_id', 'archived']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};
