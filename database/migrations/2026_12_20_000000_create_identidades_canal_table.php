<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identidades_canal', function (Blueprint $table) {
            $table->id();
            $table->string('canal', 20);
            $table->string('identidad', 64);
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['canal', 'identidad']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('identidades_canal');
    }
};
