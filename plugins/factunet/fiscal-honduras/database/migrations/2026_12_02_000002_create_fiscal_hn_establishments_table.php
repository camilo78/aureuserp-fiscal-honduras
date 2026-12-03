<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fiscal_hn_establishments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->char('code', 3)->comment('Código asignado por el SAR; casa matriz = 000');
            $table->string('name');
            $table->text('address')->comment('Dirección del establecimiento donde está el punto de emisión');
            $table->string('phone', 30)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'code']);
        });

        Schema::create('fiscal_hn_emission_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained('fiscal_hn_establishments')->cascadeOnDelete();
            $table->char('code', 3)->comment('Código del punto de emisión asignado por el SAR');
            $table->string('name');
            $table->string('type', 10)->default('fijo');
            $table->foreignId('journal_id')->nullable()->unique()->constrained('accounts_journals')->nullOnDelete()
                ->comment('Diario de ventas que emite por este punto: una caja = un diario');
            $table->boolean('is_active')->default(true);
            $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['establishment_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fiscal_hn_emission_points');
        Schema::dropIfExists('fiscal_hn_establishments');
    }
};
