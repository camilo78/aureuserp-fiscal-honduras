<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Autorizaciones de impresión y vigencia (CAI). Art. 59: se otorgan por punto
 * de emisión y por tipo de documento, con su rango de numeración. Art. 62:
 * vigencia máxima de un año.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fiscal_hn_cais', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('emission_point_id')->constrained('fiscal_hn_emission_points')->restrictOnDelete();
            $table->char('document_type', 2);
            $table->string('cai', 64)->comment('Clave de Autorización de Impresión');
            $table->unsignedInteger('range_start');
            $table->unsignedInteger('range_end');
            $table->unsignedInteger('last_number')->nullable()->comment('Último correlativo emitido; null si no se ha usado');
            $table->date('authorization_date');
            $table->date('deadline_date')->comment('Fecha límite de emisión');
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'cai', 'emission_point_id', 'document_type'], 'fiscal_hn_cais_unique');
            $table->index(['emission_point_id', 'document_type', 'is_active'], 'fiscal_hn_cais_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fiscal_hn_cais');
    }
};
