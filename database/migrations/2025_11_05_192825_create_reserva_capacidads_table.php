<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('reserva_capacidad', function (Blueprint $table) {
            $table->id();
            $table->integer('unidades_entregadas');
            $table->unsignedBigInteger('orden_produccion');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('referencia_destino_id')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reserva_capacidad');
    }
};
