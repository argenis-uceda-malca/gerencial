<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::connection('central')->create('fe_bajas', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('control_registro_id')->unique();
            $table->string('codigo_tienda', 10);
            $table->string('tipo_documento', 2);
            $table->string('serie_numero', 13);
            $table->date('fecha_emision')->nullable();
            $table->string('via', 2)->nullable();            // RA = Resumen de Bajas, RC = Resumen Diario (estadoItem=3)
            $table->string('motivo', 200);
            $table->string('resumen_id', 20)->nullable();
            $table->string('estado', 15)->default('PENDIENTE'); // PENDIENTE|ENVIADA|ACEPTADA|RECHAZADA|ERROR
            $table->string('mensaje', 500)->nullable();
            $table->timestamp('fecha_envio')->nullable();
            $table->timestamp('fecha_respuesta')->nullable();
            $table->timestamps();

            $table->index('estado');
        });
    }

    public function down()
    {
        Schema::connection('central')->dropIfExists('fe_bajas');
    }
};
