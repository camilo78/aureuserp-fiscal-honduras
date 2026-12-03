<?php

namespace Factunet\FiscalHonduras\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Webkul\Security\Models\User;

/** Bitácora de auditoría de cada documento fiscal (art. 53 numeral 2). */
class DocumentLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'fiscal_hn_document_logs';

    protected $fillable = ['document_id', 'action', 'user_id', 'metadata'];

    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('La bitácora fiscal no se modifica.'));
        static::deleting(fn () => throw new \LogicException('La bitácora fiscal no se elimina.'));
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(FiscalDocument::class, 'document_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
