<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * Datos fiscales capturados en el borrador, antes de emitir: cliente
         * exonerado (art. 11.4), identificación del consumidor final sobre el
         * umbral (art. 11) y motivo de notas de crédito y débito (arts. 26 y 28).
         */
        Schema::create('fiscal_hn_move_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('move_id')->unique()->constrained('accounts_account_moves')->cascadeOnDelete();
            $table->boolean('is_final_consumer')->default(false);
            $table->string('customer_name')->nullable()->comment('Sobrescribe el nombre del contacto si se indica');
            $table->string('customer_id_type', 20)->nullable();
            $table->string('customer_id_number', 30)->nullable();
            $table->string('exempt_purchase_order', 60)->nullable()->comment('Número correlativo de la Orden de Compra Exenta');
            $table->string('exonerated_registry', 60)->nullable()->comment('Constancia del Registro de Exonerados');
            $table->string('sag_registry', 60)->nullable()->comment('Registro de la SAG / sector agroindustrial');
            $table->text('reason')->nullable()->comment('Motivo de la nota de crédito o débito');
            $table->timestamps();
        });

        /*
         * Documento fiscal emitido. Guarda una foto inmutable de todo lo que se
         * imprimió (emisor, CAI, rango, fecha límite, cliente, totales), para que
         * cambios posteriores en la configuración no alteren documentos pasados.
         */
        Schema::create('fiscal_hn_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('move_id')->nullable()->unique()->constrained('accounts_account_moves')->restrictOnDelete();
            $table->foreignId('cai_id')->constrained('fiscal_hn_cais')->restrictOnDelete();
            $table->foreignId('emission_point_id')->constrained('fiscal_hn_emission_points')->restrictOnDelete();
            $table->char('document_type', 2);
            $table->char('establishment_code', 3);
            $table->char('emission_point_code', 3);
            $table->unsignedInteger('sequence');
            $table->string('number', 19)->comment('NNN-NNN-NN-NNNNNNNN');
            $table->string('status', 10)->default('emitido');

            // CAI vigente al emitir
            $table->string('cai', 64);
            $table->date('cai_deadline_date');
            $table->string('range_from', 19);
            $table->string('range_to', 19);

            // Emisor
            $table->char('issuer_rtn', 14);
            $table->string('issuer_legal_name');
            $table->string('issuer_trade_name')->nullable();
            $table->text('issuer_main_address');
            $table->text('issuer_branch_address');
            $table->string('issuer_phone', 30);
            $table->string('issuer_email');

            // Cliente
            $table->foreignId('partner_id')->nullable()->constrained('partners_partners')->nullOnDelete();
            $table->boolean('is_final_consumer')->default(false);
            $table->string('customer_name');
            $table->char('customer_rtn', 14)->nullable();
            $table->string('customer_id_type', 20)->nullable();
            $table->string('customer_id_number', 30)->nullable();
            $table->text('customer_address')->nullable();
            $table->string('exempt_purchase_order', 60)->nullable();
            $table->string('exonerated_registry', 60)->nullable();
            $table->string('sag_registry', 60)->nullable();

            // Documento de referencia (notas de crédito y débito)
            $table->foreignId('reference_document_id')->nullable()->constrained('fiscal_hn_documents')->restrictOnDelete();
            $table->string('reference_cai', 64)->nullable();
            $table->string('reference_number', 19)->nullable();
            $table->date('reference_date')->nullable();
            $table->text('reason')->nullable();

            // Moneda
            $table->char('currency_code', 3)->default('HNL');
            $table->decimal('exchange_rate', 18, 6)->nullable()->comment('Tasa de cambio a la fecha si no es en lempiras');

            // Totales discriminados (art. 11)
            $table->decimal('subtotal_exempt', 18, 2)->default(0);
            $table->decimal('subtotal_exonerated', 18, 2)->default(0);
            $table->decimal('subtotal_zero_rate', 18, 2)->default(0);
            $table->decimal('subtotal_taxed_15', 18, 2)->default(0);
            $table->decimal('subtotal_taxed_18', 18, 2)->default(0);
            $table->decimal('isv_15', 18, 2)->default(0);
            $table->decimal('isv_18', 18, 2)->default(0);
            $table->decimal('discount_total', 18, 2)->default(0);
            $table->decimal('total', 18, 2);
            $table->string('total_in_words');
            $table->json('lines')->comment('Detalle impreso: descripción, cantidad, precio, descuento, total');

            // Emisión y anulación
            $table->date('issue_date');
            $table->timestamp('issued_at');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('void_reason')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'number']);
            $table->unique(['cai_id', 'sequence']);
            $table->index(['company_id', 'document_type', 'issue_date']);
        });

        Schema::create('fiscal_hn_document_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('fiscal_hn_documents')->restrictOnDelete();
            $table->string('action', 20);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fiscal_hn_document_logs');
        Schema::dropIfExists('fiscal_hn_documents');
        Schema::dropIfExists('fiscal_hn_move_details');
    }
};
