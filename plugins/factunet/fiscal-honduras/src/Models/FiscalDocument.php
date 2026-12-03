<?php

namespace Factunet\FiscalHonduras\Models;

use Factunet\FiscalHonduras\Enums\DocumentStatus;
use Factunet\FiscalHonduras\Enums\DocumentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;
use Webkul\Account\Models\Move;
use Webkul\Partner\Models\Partner;
use Webkul\Security\Models\User;
use Webkul\Support\Models\Company;
use Webkul\Support\Traits\BelongsToCompany;

/**
 * Documento fiscal emitido. Es inmutable: no se modifica ni se borra; lo
 * único permitido es anularlo (art. 41), conservando número y contenido.
 */
class FiscalDocument extends Model
{
    use BelongsToCompany;

    /** Campos que pueden cambiar después de emitido: solo los de la anulación. */
    protected const MUTABLE_AFTER_ISSUE = ['status', 'voided_at', 'voided_by', 'void_reason', 'updated_at'];

    protected $table = 'fiscal_hn_documents';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'document_type'       => DocumentType::class,
            'status'              => DocumentStatus::class,
            'sequence'            => 'integer',
            'is_final_consumer'   => 'boolean',
            'cai_deadline_date'   => 'date',
            'reference_date'      => 'date',
            'issue_date'          => 'date',
            'issued_at'           => 'datetime',
            'voided_at'           => 'datetime',
            'exchange_rate'       => 'decimal:6',
            'subtotal_exempt'     => 'decimal:2',
            'subtotal_exonerated' => 'decimal:2',
            'subtotal_zero_rate'  => 'decimal:2',
            'subtotal_taxed_15'   => 'decimal:2',
            'subtotal_taxed_18'   => 'decimal:2',
            'isv_15'              => 'decimal:2',
            'isv_18'              => 'decimal:2',
            'discount_total'      => 'decimal:2',
            'total'               => 'decimal:2',
            'lines'               => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $document) {
            $changed = array_diff(array_keys($document->getDirty()), self::MUTABLE_AFTER_ISSUE);

            if ($changed !== []) {
                throw new LogicException('Un documento fiscal emitido no se puede modificar; solo se puede anular. Campos: '.implode(', ', $changed));
            }

            if ($document->getOriginal('status') === DocumentStatus::ANULADO->value || $document->getOriginal('status') === DocumentStatus::ANULADO) {
                throw new LogicException('El documento ya está anulado.');
            }
        });

        static::deleting(function () {
            throw new LogicException('Los documentos fiscales no se eliminan: se conservan por el plazo de prescripción (art. 43).');
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function move(): BelongsTo
    {
        return $this->belongsTo(Move::class);
    }

    public function cai(): BelongsTo
    {
        return $this->belongsTo(Cai::class)->withoutGlobalScopes();
    }

    public function emissionPoint(): BelongsTo
    {
        return $this->belongsTo(EmissionPoint::class)->withTrashed();
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function referenceDocument(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reference_document_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(DocumentLog::class, 'document_id');
    }

    public function isVoided(): bool
    {
        return $this->status === DocumentStatus::ANULADO;
    }

    public function totalIsv(): float
    {
        return round((float) $this->isv_15 + (float) $this->isv_18, 2);
    }

    public function log(string $action, array $metadata = [], ?int $userId = null): DocumentLog
    {
        return $this->logs()->create([
            'action'   => $action,
            'user_id'  => $userId ?? auth()->id(),
            'metadata' => $metadata ?: null,
        ]);
    }
}
