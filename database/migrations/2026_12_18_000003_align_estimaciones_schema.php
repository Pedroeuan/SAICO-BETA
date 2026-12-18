<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('estimaciones')) {
            return;
        }

        Schema::table('estimaciones', function (Blueprint $table) {
            if (Schema::hasColumn('estimaciones', 'Generadopor') && !Schema::hasColumn('estimaciones', 'Generadorpor')) {
                $table->renameColumn('Generadopor', 'Generadorpor');
            }
        });

        Schema::table('estimaciones', function (Blueprint $table) {
            if (!Schema::hasColumn('estimaciones', 'Generadorpor')) {
                $table->string('Generadorpor', 255)->nullable()->after('Obra');
            }

            if (!Schema::hasColumn('estimaciones', 'created_at')) {
                $table->timestamp('created_at')->nullable()->after('Datos');
            }

            if (!Schema::hasColumn('estimaciones', 'updated_at')) {
                $table->timestamp('updated_at')->nullable()->after('created_at');
            }
        });
    }

    public function down(): void
    {
        // No se revierte para no perder el nombre correcto ni las marcas de tiempo.
    }
};
