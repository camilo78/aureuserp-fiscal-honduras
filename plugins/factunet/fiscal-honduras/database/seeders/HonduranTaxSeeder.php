<?php

namespace Factunet\FiscalHonduras\Database\Seeders;

use Factunet\FiscalHonduras\Enums\FiscalClass;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Webkul\Account\Enums\AmountType;
use Webkul\Account\Enums\DocumentType;
use Webkul\Account\Enums\RepartitionType;
use Webkul\Account\Enums\TypeTaxUse;
use Webkul\Account\Models\Tax;
use Webkul\Account\Models\TaxGroup;
use Webkul\Account\Models\TaxPartition;
use Webkul\Support\Models\Company;
use Webkul\Support\Models\Country;

/**
 * Crea, por empresa, los impuestos de venta que necesita la factura hondureña
 * (Ley del ISV): 15 % general, 18 % selectivo, exento, exonerado y tasa cero.
 * Es idempotente: no duplica los que ya existen por clasificación.
 */
class HonduranTaxSeeder extends Seeder
{
    public function run(): void
    {
        $countryId = Country::query()->where('code', 'HN')->value('id');

        foreach (Company::withoutGlobalScopes()->get() as $company) {
            DB::transaction(fn () => $this->seedCompany($company, $countryId));
        }
    }

    protected function seedCompany(Company $company, ?int $countryId): void
    {
        $template = Tax::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('type_tax_use', TypeTaxUse::SALE)
            ->where('amount_type', AmountType::PERCENT)
            ->orderBy('id')
            ->first();

        $taxAccountId = $template
            ? TaxPartition::withoutGlobalScopes()
                ->where('tax_id', $template->id)
                ->where('document_type', DocumentType::INVOICE)
                ->where('repartition_type', RepartitionType::TAX)
                ->value('account_id')
            : null;

        $definitions = [
            [FiscalClass::GRAVADO_15, 'ISV 15 %', 15],
            [FiscalClass::GRAVADO_18, 'ISV 18 %', 18],
            [FiscalClass::EXENTO, 'Exento', 0],
            [FiscalClass::EXONERADO, 'Exonerado', 0],
            [FiscalClass::TASA_CERO, 'Tasa cero (exportación)', 0],
        ];

        foreach ($definitions as $sort => [$class, $name, $amount]) {
            $exists = Tax::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->where('type_tax_use', TypeTaxUse::SALE)
                ->where('fiscal_hn_class', $class->value)
                ->exists();

            if ($exists) {
                continue;
            }

            $group = TaxGroup::withoutGlobalScopes()->firstOrCreate(
                ['company_id' => $company->id, 'name' => $name],
                ['country_id' => $countryId, 'sort' => 100 + $sort],
            );

            $tax = new Tax;
            $tax->forceFill([
                'company_id'          => $company->id,
                'sort'                => 100 + $sort,
                'tax_group_id'        => $group->id,
                'country_id'          => $countryId,
                'type_tax_use'        => TypeTaxUse::SALE,
                'amount_type'         => AmountType::PERCENT,
                'tax_exigibility'     => 'on_invoice',
                'name'                => $name,
                'invoice_label'       => $name,
                'amount'              => $amount,
                'is_active'           => true,
                'include_base_amount' => false,
                'is_base_affected'    => true,
                'fiscal_hn_class'     => $class->value,
            ]);
            $tax->saveQuietly();

            foreach ([DocumentType::INVOICE, DocumentType::REFUND] as $document) {
                TaxPartition::withoutGlobalScopes()->create([
                    'tax_id'           => $tax->id,
                    'company_id'       => $company->id,
                    'document_type'    => $document,
                    'repartition_type' => RepartitionType::BASE,
                    'factor_percent'   => null,
                    'account_id'       => null,
                    'sort'             => 1,
                ]);

                TaxPartition::withoutGlobalScopes()->create([
                    'tax_id'           => $tax->id,
                    'company_id'       => $company->id,
                    'document_type'    => $document,
                    'repartition_type' => RepartitionType::TAX,
                    'factor_percent'   => 100,
                    'account_id'       => $class->isTaxed() ? $taxAccountId : null,
                    'sort'             => 2,
                ]);
            }
        }
    }
}
