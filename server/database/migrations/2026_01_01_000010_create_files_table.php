<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained('families')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('disk', 32)->default('local');
            $table->string('path');
            $table->string('mime', 128);
            $table->unsignedBigInteger('size');
            $table->string('original_name');
            $table->timestamps();

            $table->index(['family_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('files');
    }
};
