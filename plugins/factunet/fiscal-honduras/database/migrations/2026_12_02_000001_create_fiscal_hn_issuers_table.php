<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Datos del emisor tal como deben imprimirse (art. 10 numeral 1):
 * RTN, razón social, nombre comercial, dirección de la casa matriz,
 * teléfono y correo notificado en el contrato de adhesión.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fiscal_hn_issuers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained('companies')->cascadeOnDelete();
            $table->boolean('is_active')->default(false)->comment('Si está activo, toda factura de clientes de la empresa debe emitirse con CAI');
            $table->char('rtn', 14);
            $table->string('legal_name')->comment('Nombres y apellidos, razón o denominación social');
            $table->string('trade_name')->nullable();
            $table->text('main_address')->comment('Dirección de la casa matriz');
            $table->string('phone', 30);
            $table->string('email')->comment('Correo notificado en el contrato de adhesión');
            $table->decimal('final_consumer_threshold', 15, 2)->default(10000)->comment('Art. 11: monto a partir del cual se identifica al consumidor final');
            $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fiscal_hn_issuers');
    }
};
