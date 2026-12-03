<?php

namespace Factunet\FiscalHonduras\Models;

use Factunet\FiscalHonduras\Enums\EmissionPointType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Webkul\Account\Models\Journal;
use Webkul\Security\Models\User;

/**
 * Punto de emisión (art. 4 numeral 35 y art. 49). Cada punto se asocia a un
 * diario de ventas: las facturas registradas en ese diario se numeran con los
 * CAI de este punto. Regla: una caja = un diario = un correlativo.
 */
class EmissionPoint extends Model
{
    use SoftDeletes;

    protected $table = 'fiscal_hn_emission_points';

    protected $fillable = [
        'establishment_id',
        'code',
        'name',
        'type',
        'journal_id',
        'is_active',
        'creator_id',
    ];

    protected function casts(): array
    {
        return [
            'type'      => EmissionPointType::class,
            'is_active' => 'boolean',
        ];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function cais(): HasMany
    {
        return $this->hasMany(Cai::class);
    }

    public static function forJournal(?int $journalId): ?self
    {
        if (! $journalId) {
            return null;
        }

        return static::query()
            ->with('establishment')
            ->where('journal_id', $journalId)
            ->where('is_active', true)
            ->whereHas('establishment', fn ($q) => $q->withoutGlobalScopes()->where('is_active', true))
            ->first();
    }

    /** Código completo de identificación: establecimiento-punto. */
    public function getFullCodeAttribute(): string
    {
        return ($this->establishment?->code ?? '???').'-'.$this->code;
    }

    public function getDisplayNameAttribute(): string
    {
        return "{$this->full_code} — {$this->name}";
    }
}
