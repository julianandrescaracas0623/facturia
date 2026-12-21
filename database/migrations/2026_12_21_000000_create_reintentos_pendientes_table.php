<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ADR 0011: solo el hash del token y la pregunta ya filtrada, cifrada.
        Schema::create('reintentos_pendientes', function (Blueprint $table) {
            $table->id();
            $table->string('canal', 20);
            $table->string('identidad', 64);
            $table->char('token_hash', 64)->unique();
            $table->text('pregunta');
            $table->timestamp('expira_en');
            $table->timestamp('usado_en')->nullable();
            $table->string('pulsacion_id', 128)->nullable();
            $table->timestamp('anulado_en')->nullable();
            $table->timestamps();

            $table->index(['canal', 'identidad']);
            $table->index('expira_en');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reintentos_pendientes');
    }
};
