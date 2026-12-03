<?php

namespace Factunet\FiscalHonduras;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Webkul\PluginManager\Package;

class FiscalHondurasPlugin implements Plugin
{
    public function getId(): string
    {
        return 'fiscal-honduras';
    }

    public static function make(): static
    {
        return app(static::class);
    }

    public function register(Panel $panel): void
    {
        if (! Package::isPluginInstalled($this->getId())) {
            return;
        }

        $panel->when($panel->getId() === 'admin', function (Panel $panel) {
            $panel
                ->discoverClusters(
                    in: __DIR__.'/Filament/Clusters',
                    for: 'Factunet\\FiscalHonduras\\Filament\\Clusters'
                )
                ->discoverResources(
                    in: __DIR__.'/Filament/Clusters/FiscalHonduras/Resources',
                    for: 'Factunet\\FiscalHonduras\\Filament\\Clusters\\FiscalHonduras\\Resources'
                )
                ->discoverWidgets(
                    in: __DIR__.'/Filament/Widgets',
                    for: 'Factunet\\FiscalHonduras\\Filament\\Widgets'
                );
        });
    }

    public function boot(Panel $panel): void
    {
        //
    }
}
