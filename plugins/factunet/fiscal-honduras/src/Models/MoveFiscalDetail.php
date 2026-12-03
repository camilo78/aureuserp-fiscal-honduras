<?php

namespace Factunet\FiscalHonduras\Models;

use Factunet\FiscalHonduras\Enums\IdentificationType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Webkul\Account\Models\Move;

/** Datos fiscales capturados en el borrador de la factura o nota, antes de emitirla. */
class MoveFiscalDetail extends Model
{
    protected $table = 'fiscal_hn_move_details';

    protected $fillable = [
        'move_id',
        'is_final_consumer',
        'customer_name',
        'customer_id_type',
        'customer_id_number',
        'exempt_purchase_order',
        'exonerated_registry',
        'sag_registry',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'is_final_consumer' => 'boolean',
            'customer_id_type'  => IdentificationType::class,
        ];
    }

    public function move(): BelongsTo
    {
        return $this->belongsTo(Move::class);
    }

    public function isExonerated(): bool
    {
        return filled($this->exempt_purchase_order) || filled($this->exonerated_registry) || filled($this->sag_registry);
    }
}
