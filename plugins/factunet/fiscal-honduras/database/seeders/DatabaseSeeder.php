<?php

namespace Factunet\FiscalHonduras\Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            HonduranTaxSeeder::class,
        ]);
    }
}
