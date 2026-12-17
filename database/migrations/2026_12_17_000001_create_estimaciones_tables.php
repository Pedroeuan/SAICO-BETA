<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('estimaciones')) {
            Schema::create('estimaciones', function (Blueprint $table) {
                $table->bigIncrements('idEstimacion');
                $table->integer('idOC');
                $table->string('Contrato', 255)->nullable();
                $table->text('Obra')->nullable();
                $table->string('Generadorpor', 255)->nullable();
                $table->string('Estimacion', 255)->nullable();
                $table->longText('Datos')->nullable();
                $table->timestamps();

                $table->index('idOC', 'idx_estimaciones_idoc');
                $table->index('Contrato', 'idx_estimaciones_contrato');
            });
        }

        if (!Schema::hasTable('Firmantes_estimaciones')) {
            Schema::create('Firmantes_estimaciones', function (Blueprint $table) {
                $table->bigIncrements('idFirmantes_estimaciones');
                $table->unsignedBigInteger('idEstimacion');
                $table->longText('Nombre_Cargo')->nullable();

                $table->index('idEstimacion', 'idx_firmantes_estimaciones_idestimacion');
                $table->foreign('idEstimacion', 'fk_firmantes_estimaciones_estimacion')
                    ->references('idEstimacion')->on('estimaciones')
                    ->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('Firmantes_estimaciones');
        Schema::dropIfExists('estimaciones');
    }
};
