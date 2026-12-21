<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('turnos_conversacion', function (Blueprint $table) {
            $table->id();
            $table->string('canal', 20);
            $table->string('identidad', 64);
            $table->string('id_mensaje', 64);
            $table->text('pregunta');
            $table->text('respuesta');
            $table->timestamp('entregada_en')->nullable();
            $table->timestamps();

            // Reclamo idempotente del turno (RF-06.11).
            $table->unique(['canal', 'identidad', 'id_mensaje']);
            $table->index(['canal', 'identidad', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('turnos_conversacion');
    }
};
