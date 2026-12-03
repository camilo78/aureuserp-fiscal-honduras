<?php

namespace Factunet\FiscalHonduras;

use Factunet\FiscalHonduras\Http\Controllers\FiscalDocumentPdfController;
use Factunet\FiscalHonduras\Listeners\IssueFiscalDocument;
use Factunet\FiscalHonduras\Livewire\InvoiceFiscalPanel;
use Factunet\FiscalHonduras\Validators\FiscalPostingValidator;
use Filament\Panel;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Webkul\Account\Events\MoveConfirmed;
use Webkul\Account\Facades\Account as AccountFacade;
use Webkul\PluginManager\Console\Commands\InstallCommand;
use Webkul\PluginManager\Console\Commands\UninstallCommand;
use Webkul\PluginManager\Package;
use Webkul\PluginManager\PackageServiceProvider;

class FiscalHondurasServiceProvider extends PackageServiceProvider
{
    public static string $name = 'fiscal-honduras';

    public function configureCustomPackage(Package $package): void
    {
        $package->name(static::$name)
            ->hasViews()
            ->hasDependencies([
                'accounts',
                'invoices',
            ])
            ->hasMigrations([
                '2026_12_02_000001_create_fiscal_hn_issuers_table',
                '2026_12_02_000002_create_fiscal_hn_establishments_table',
                '2026_12_02_000003_create_fiscal_hn_cais_table',
                '2026_12_02_000004_create_fiscal_hn_documents_table',
                '2026_12_02_000005_add_fiscal_hn_class_to_accounts_taxes_table',
            ])
            ->hasSeeder('Factunet\\FiscalHonduras\\Database\\Seeders\\DatabaseSeeder')
            ->hasInstallCommand(function (InstallCommand $command) {
                $command
                    ->installDependencies()
                    ->runsMigrations()
                    ->runsSeeders();
            })
            ->hasUninstallCommand(function (UninstallCommand $command) {})
            ->icon('heroicon-o-document-check');
    }

    public function packageRegistered(): void
    {
        Panel::configureUsing(function (Panel $panel): void {
            $panel->plugin(FiscalHondurasPlugin::make());
        });
    }

    public function packageBooted(): void
    {
        if (! Package::isPluginInstalled(static::$name)) {
            return;
        }

        AccountFacade::posting()->registerValidator(FiscalPostingValidator::class);

        Event::listen(MoveConfirmed::class, IssueFiscalDocument::class);

        Livewire::component('fiscal-honduras-invoice-panel', InvoiceFiscalPanel::class);

        $this->registerInvoicePanelHook();

        Route::middleware(['web', 'auth'])
            ->get('fiscal-honduras/documentos/{document}/pdf', FiscalDocumentPdfController::class)
            ->name('fiscal-honduras.documents.pdf');
    }

    /**
     * Muestra el estado fiscal (número, CAI, datos del cliente) dentro de las
     * pantallas de factura y nota de crédito de AureusERP, sin modificarlas.
     */
    protected function registerInvoicePanelHook(): void
    {
        $scopes = array_filter([
            'Webkul\\Invoice\\Filament\\Clusters\\Customers\\Resources\\InvoiceResource\\Pages\\ViewInvoice',
            'Webkul\\Invoice\\Filament\\Clusters\\Customers\\Resources\\InvoiceResource\\Pages\\EditInvoice',
            'Webkul\\Invoice\\Filament\\Clusters\\Customers\\Resources\\CreditNoteResource\\Pages\\ViewCreditNote',
            'Webkul\\Invoice\\Filament\\Clusters\\Customers\\Resources\\CreditNoteResource\\Pages\\EditCreditNote',
            'Webkul\\Account\\Filament\\Resources\\InvoiceResource\\Pages\\ViewInvoice',
            'Webkul\\Account\\Filament\\Resources\\InvoiceResource\\Pages\\EditInvoice',
            'Webkul\\Account\\Filament\\Resources\\CreditNoteResource\\Pages\\ViewCreditNote',
            'Webkul\\Account\\Filament\\Resources\\CreditNoteResource\\Pages\\EditCreditNote',
        ], 'class_exists');

        FilamentView::registerRenderHook(
            PanelsRenderHook::PAGE_HEADER_WIDGETS_BEFORE,
            function (array $scopes = []): string {
                // En las peticiones de Livewire la ruta no trae el registro: se toma
                // de la página que se está renderizando.
                $page = Livewire::current();
                $record = $page && property_exists($page, 'record') ? $page->record : null;
                $recordId = is_object($record) ? $record->getKey() : ($record ?? request()->route('record'));

                if (! $recordId) {
                    return '';
                }

                return Blade::render(
                    '@livewire("fiscal-honduras-invoice-panel", ["recordId" => $recordId], key("fiscal-panel-".$recordId))',
                    ['recordId' => $recordId],
                );
            },
            scopes: array_values($scopes),
        );
    }
}
