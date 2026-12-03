<?php

use Factunet\FiscalHonduras\Enums\DocumentStatus;
use Factunet\FiscalHonduras\Enums\FiscalClass;
use Factunet\FiscalHonduras\Enums\IdentificationType;
use Factunet\FiscalHonduras\Listeners\IssueFiscalDocument;
use Factunet\FiscalHonduras\Models\Cai;
use Factunet\FiscalHonduras\Models\EmissionPoint;
use Factunet\FiscalHonduras\Models\Establishment;
use Factunet\FiscalHonduras\Models\FiscalDocument;
use Factunet\FiscalHonduras\Models\Issuer;
use Factunet\FiscalHonduras\Models\MoveFiscalDetail;
use Factunet\FiscalHonduras\Services\FiscalVoider;
use Factunet\FiscalHonduras\Validators\FiscalPostingValidator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Webkul\Account\Enums\MoveState;
use Webkul\Account\Enums\MoveType;
use Webkul\Account\Events\MoveConfirmed;
use Webkul\Account\Facades\Account as AccountFacade;
use Webkul\PluginManager\Models\Plugin;
use Webkul\PluginManager\Package;

require_once __DIR__.'/../../../../webkul/support/tests/Helpers/TestBootstrapHelper.php';
require_once __DIR__.'/../../../../webkul/accounts/tests/Helpers/AccountHelper.php';

beforeEach(function () {
    TestBootstrapHelper::ensurePluginInstalled('accounts');
    TestBootstrapHelper::ensurePluginInstalled('fiscal-honduras');

    foreach (['accounts', 'fiscal-honduras'] as $plugin) {
        DB::table('plugins')->updateOrInsert(
            ['name' => $plugin],
            ['is_installed' => true, 'is_active' => true, 'updated_at' => now()],
        );
    }

    Package::$plugins = Plugin::all()->keyBy('name');

    // El proveedor registra estos ganchos al arrancar solo si el plugin ya estaba
    // instalado; en la primera corrida de pruebas se registran aquí.
    AccountFacade::posting()->registerValidator(FiscalPostingValidator::class);
    Event::listen(MoveConfirmed::class, IssueFiscalDocument::class);

    URL::resolveMissingNamedRoutesUsing(fn () => '#');

    AccountHelper::actingAsAdmin();

    $this->company = AccountHelper::company();
    $this->income = AccountHelper::account('income');
    $this->journal = AccountHelper::saleJournal();

    $this->issuer = Issuer::withoutGlobalScopes()->updateOrCreate(['company_id' => $this->company->id], [
        'is_active'                => true,
        'rtn'                      => '08011990123456',
        'legal_name'               => 'Comercial Prueba S. de R.L.',
        'trade_name'               => 'Tienda Prueba',
        'main_address'             => 'Col. Palmira, Tegucigalpa',
        'phone'                    => '2222-0000',
        'email'                    => 'facturas@prueba.test',
        'final_consumer_threshold' => 10000,
    ]);

    $this->establishment = Establishment::create([
        'company_id' => $this->company->id,
        'code'       => '000',
        'name'       => 'Casa matriz',
        'address'    => 'Col. Palmira, Tegucigalpa',
    ]);

    $this->point = EmissionPoint::create([
        'establishment_id' => $this->establishment->id,
        'code'             => '001',
        'name'             => 'Caja 1',
        'type'             => 'fijo',
        'journal_id'       => $this->journal->id,
    ]);

    $this->cai = makeCai($this->point, '01', 1, 3);

    $this->tax15 = AccountHelper::taxWithAccounts(15);
    $this->tax15->forceFill(['fiscal_hn_class' => FiscalClass::GRAVADO_15->value])->saveQuietly();

    $this->tax18 = AccountHelper::taxWithAccounts(18);
    $this->tax18->forceFill(['fiscal_hn_class' => FiscalClass::GRAVADO_18->value])->saveQuietly();

    $this->exonerated = AccountHelper::taxWithAccounts(0);
    $this->exonerated->forceFill(['fiscal_hn_class' => FiscalClass::EXONERADO->value])->saveQuietly();

    $this->customer = AccountHelper::partner();
    $this->customer->forceFill(['tax_id' => '0501-1985-000123'])->saveQuietly();
});

function makeCai(EmissionPoint $point, string $type, int $start, int $end, ?string $deadline = null): Cai
{
    return Cai::create([
        'company_id'         => $point->establishment->company_id,
        'emission_point_id'  => $point->id,
        'document_type'      => $type,
        'cai'                => strtoupper(substr(md5(uniqid('', true)), 0, 6)).'-ABCDEF-123456-7890AB-CDEF12-34',
        'range_start'        => $start,
        'range_end'          => $end,
        'authorization_date' => now()->subMonth()->toDateString(),
        'deadline_date'      => $deadline ?? now()->addMonths(6)->toDateString(),
    ]);
}

function fiscalInvoice($test, float $price = 100, $tax = null, $partner = null)
{
    $invoice = AccountHelper::invoice(MoveType::OUT_INVOICE, $partner ?? $test->customer, $test->journal);
    AccountHelper::productLine($invoice, $test->income, qty: 1, priceUnit: $price, taxes: $tax ? [$tax] : []);

    return AccountHelper::compute($invoice)->refresh();
}

function documentOf($move): ?FiscalDocument
{
    return FiscalDocument::withoutGlobalScopes()->where('move_id', $move->id)->first();
}

it('assigns the first SAR number when an invoice is confirmed', function () {
    $invoice = AccountHelper::post(fiscalInvoice($this, 100, $this->tax15));

    $document = documentOf($invoice);

    expect($invoice->state)->toBe(MoveState::POSTED)
        ->and($document->number)->toBe('000-001-01-00000001')
        ->and($document->cai)->toBe($this->cai->cai)
        ->and($document->range_from)->toBe('000-001-01-00000001')
        ->and($document->range_to)->toBe('000-001-01-00000003')
        ->and((float) $document->subtotal_taxed_15)->toBe(100.0)
        ->and((float) $document->isv_15)->toBe(15.0)
        ->and((float) $document->total)->toBe(115.0)
        ->and($document->total_in_words)->toBe($document->currency_code === 'HNL'
            ? 'CIENTO QUINCE LEMPIRAS CON 00/100'
            : 'CIENTO QUINCE DÓLARES CON 00/100')
        ->and($document->customer_rtn)->toBe('05011985000123')
        ->and($document->issuer_rtn)->toBe('08011990123456')
        ->and($document->logs()->where('action', 'emitido')->exists())->toBeTrue();
});

it('numbers consecutively without gaps and does not burn numbers on failed posts', function () {
    $first = AccountHelper::post(fiscalInvoice($this, 100, $this->tax15));

    $badPartner = AccountHelper::partner();
    $badPartner->forceFill(['tax_id' => '123'])->saveQuietly();
    $rejected = fiscalInvoice($this, 50, $this->tax15, $badPartner);

    expect(fn () => AccountHelper::post($rejected))->toThrow(Exception::class, 'RTN del cliente');

    $second = AccountHelper::post(fiscalInvoice($this, 200, $this->tax15));

    expect(documentOf($first)->sequence)->toBe(1)
        ->and(documentOf($second)->sequence)->toBe(2)
        ->and(documentOf($rejected->refresh()))->toBeNull()
        ->and($rejected->state)->toBe(MoveState::DRAFT)
        ->and($this->cai->refresh()->last_number)->toBe(2);
});

it('refuses to post once the authorized range is exhausted', function () {
    foreach (range(1, 3) as $i) {
        AccountHelper::post(fiscalInvoice($this, 10, $this->tax15));
    }

    expect(fn () => AccountHelper::post(fiscalInvoice($this, 10, $this->tax15)))
        ->toThrow(Exception::class, 'No hay un CAI vigente');
});

it('moves on to the next CAI when the first range is used up', function () {
    $next = makeCai($this->point, '01', 4, 10, now()->addYear()->subDay()->toDateString());

    foreach (range(1, 4) as $i) {
        $last = AccountHelper::post(fiscalInvoice($this, 10, $this->tax15));
    }

    expect(documentOf($last)->number)->toBe('000-001-01-00000004')
        ->and(documentOf($last)->cai_id)->toBe($next->id);
});

it('refuses to post with an expired CAI', function () {
    $this->cai->forceFill(['deadline_date' => now()->subDay()->toDateString()])->saveQuietly();

    expect(fn () => AccountHelper::post(fiscalInvoice($this, 100, $this->tax15)))
        ->toThrow(Exception::class, 'No hay un CAI vigente');
});

it('refuses invoices dated in the future', function () {
    $invoice = fiscalInvoice($this, 100, $this->tax15);
    $invoice->forceFill(['invoice_date' => now()->addDay()->toDateString(), 'date' => now()->addDay()->toDateString()])->saveQuietly();

    expect(fn () => AccountHelper::post($invoice->refresh()))->toThrow(Exception::class, 'posterior a hoy');
});

it('refuses posting on a sales journal without emission point', function () {
    $other = AccountHelper::saleJournal();
    $invoice = AccountHelper::invoice(MoveType::OUT_INVOICE, $this->customer, $other);
    AccountHelper::productLine($invoice, $this->income, qty: 1, priceUnit: 100, taxes: [$this->tax15]);

    expect(fn () => AccountHelper::post(AccountHelper::compute($invoice)))
        ->toThrow(Exception::class, 'no está asociado a un punto de emisión');
});

it('does not touch invoices of companies without active SAR invoicing', function () {
    $this->issuer->update(['is_active' => false]);

    $invoice = AccountHelper::post(fiscalInvoice($this, 100, $this->tax15));

    expect($invoice->state)->toBe(MoveState::POSTED)
        ->and(documentOf($invoice))->toBeNull();
});

it('discriminates 15 % and 18 % taxed amounts separately', function () {
    $invoice = AccountHelper::invoice(MoveType::OUT_INVOICE, $this->customer, $this->journal);
    AccountHelper::productLine($invoice, $this->income, qty: 2, priceUnit: 100, taxes: [$this->tax15]);
    AccountHelper::productLine($invoice, $this->income, qty: 1, priceUnit: 50, taxes: [$this->tax18]);
    AccountHelper::productLine($invoice, $this->income, qty: 1, priceUnit: 30);

    $document = documentOf(AccountHelper::post(AccountHelper::compute($invoice)));

    expect((float) $document->subtotal_taxed_15)->toBe(200.0)
        ->and((float) $document->isv_15)->toBe(30.0)
        ->and((float) $document->subtotal_taxed_18)->toBe(50.0)
        ->and((float) $document->isv_18)->toBe(9.0)
        ->and((float) $document->subtotal_exempt)->toBe(30.0)
        ->and((float) $document->total)->toBe(319.0)
        ->and($document->lines)->toHaveCount(3);
});

it('requires identification for final consumer sales above L 10,000', function () {
    $walkIn = AccountHelper::partner();
    $walkIn->forceFill(['tax_id' => null, 'name' => 'Consumidor Final'])->saveQuietly();

    $invoice = fiscalInvoice($this, 9000, $this->tax15, $walkIn);

    expect(fn () => AccountHelper::post($invoice))->toThrow(Exception::class, 'supera L 10,000.00');

    MoveFiscalDetail::create([
        'move_id'            => $invoice->id,
        'is_final_consumer'  => true,
        'customer_name'      => 'María López',
        'customer_id_type'   => IdentificationType::IDENTIDAD,
        'customer_id_number' => '0801-1990-12345',
    ]);

    $document = documentOf(AccountHelper::post($invoice->refresh()));

    expect($document->is_final_consumer)->toBeTrue()
        ->and($document->customer_name)->toBe('María López')
        ->and($document->customer_rtn)->toBeNull()
        ->and($document->customer_id_number)->toBe('0801-1990-12345');
});

it('prints CONSUMIDOR FINAL for small sales without RTN', function () {
    $walkIn = AccountHelper::partner();
    $walkIn->forceFill(['tax_id' => null, 'name' => 'Consumidor final'])->saveQuietly();

    $document = documentOf(AccountHelper::post(fiscalInvoice($this, 100, $this->tax15, $walkIn)));

    expect($document->customer_name)->toBe('CONSUMIDOR FINAL')
        ->and($document->is_final_consumer)->toBeTrue();
});

it('requires exemption data for exonerated lines and forbids charging ISV to exonerated buyers', function () {
    $exonerated = fiscalInvoice($this, 500, $this->exonerated);

    expect(fn () => AccountHelper::post($exonerated))->toThrow(Exception::class, 'Orden de Compra Exenta');

    MoveFiscalDetail::create(['move_id' => $exonerated->id, 'exempt_purchase_order' => 'OCE-2026-00045']);

    $document = documentOf(AccountHelper::post($exonerated->refresh()));

    expect((float) $document->subtotal_exonerated)->toBe(500.0)
        ->and($document->exempt_purchase_order)->toBe('OCE-2026-00045');

    $taxed = fiscalInvoice($this, 500, $this->tax15);
    MoveFiscalDetail::create(['move_id' => $taxed->id, 'exempt_purchase_order' => 'OCE-2026-00046']);

    expect(fn () => AccountHelper::post($taxed->refresh()))->toThrow(Exception::class, 'exonerado pero la factura cobra ISV');
});

it('blocks reset to draft and cancel of an issued document', function () {
    $invoice = AccountHelper::post(fiscalInvoice($this, 100, $this->tax15));

    expect(fn () => AccountHelper::resetToDraft($invoice))->toThrow(Exception::class, 'ya tiene el número fiscal 000-001-01-00000001');
});

it('voids a document keeping its number consumed', function () {
    $invoice = AccountHelper::post(fiscalInvoice($this, 100, $this->tax15));
    $document = documentOf($invoice);

    app(FiscalVoider::class)->void($document, 'Error en el precio unitario');

    $next = AccountHelper::post(fiscalInvoice($this, 100, $this->tax15));

    expect($document->refresh()->status)->toBe(DocumentStatus::ANULADO)
        ->and($document->void_reason)->toBe('Error en el precio unitario')
        ->and($invoice->refresh()->state)->toBe(MoveState::CANCEL)
        ->and(documentOf($next)->number)->toBe('000-001-01-00000002')
        ->and(fn () => AccountHelper::resetToDraft($invoice))->toThrow(Exception::class, 'está anulado');
});

it('issues a credit note linked to the original invoice', function () {
    makeCai($this->point, '06', 1, 50);

    $invoice = AccountHelper::post(fiscalInvoice($this, 100, $this->tax15));
    $original = documentOf($invoice);

    $creditNote = AccountHelper::reverse($invoice);

    expect(fn () => AccountHelper::post($creditNote))->toThrow(Exception::class, 'motivo de la nota de crédito');

    MoveFiscalDetail::create(['move_id' => $creditNote->id, 'reason' => 'Devolución de mercadería']);

    $note = documentOf(AccountHelper::post($creditNote->refresh()));

    expect($note->number)->toBe('000-001-06-00000001')
        ->and($note->reference_number)->toBe($original->number)
        ->and($note->reference_cai)->toBe($original->cai)
        ->and($note->reference_date->toDateString())->toBe($original->issue_date->toDateString())
        ->and($note->reason)->toBe('Devolución de mercadería')
        ->and($note->customer_rtn)->toBe($original->customer_rtn)
        ->and((float) $note->total)->toBe(115.0);
});

it('keeps issued documents immutable', function () {
    $document = documentOf(AccountHelper::post(fiscalInvoice($this, 100, $this->tax15)));

    expect(fn () => $document->update(['total' => 1]))->toThrow(LogicException::class)
        ->and(fn () => $document->delete())->toThrow(LogicException::class);
});

it('locks the CAI key and range once it has been used', function () {
    AccountHelper::post(fiscalInvoice($this, 100, $this->tax15));

    expect(fn () => $this->cai->refresh()->update(['range_end' => 500]))->toThrow(LogicException::class);
});
