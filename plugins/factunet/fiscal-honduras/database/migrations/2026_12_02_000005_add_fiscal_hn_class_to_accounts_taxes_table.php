<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts_taxes', function (Blueprint $table) {
            $table->string('fiscal_hn_class', 20)->nullable()->after('amount')
                ->comment('Clasificación SAR: gravado_15, gravado_18, exento, exonerado, tasa_cero');
        });
    }

    public function down(): void
    {
        Schema::table('accounts_taxes', function (Blueprint $table) {
            $table->dropColumn('fiscal_hn_class');
        });
    }
};
