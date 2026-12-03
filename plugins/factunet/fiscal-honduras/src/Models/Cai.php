<?php

namespace Factunet\FiscalHonduras\Models;

use Carbon\CarbonInterface;
use Factunet\FiscalHonduras\Enums\DocumentType;
use Factunet\FiscalHonduras\Support\FiscalNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Webkul\Security\Models\User;
use Webkul\Support\Models\Company;
use Webkul\Support\Traits\BelongsToCompany;

/**
 * Clave de Autorización de Impresión con su rango autorizado y fecha límite.
 */
class Cai extends Model
{
    use BelongsToCompany;

    /** Art. 59: se puede pedir el siguiente rango dentro de los 2 meses previos a la fecha límite. */
    public const RENEWAL_WINDOW_DAYS = 60;

    /** Aviso cuando se ha usado este porcentaje del rango. */
    public const USAGE_WARNING_PERCENT = 80;

    protected $table = 'fiscal_hn_cais';

    protected $fillable = [
        'company_id',
        'emission_point_id',
        'document_type',
        'cai',
        'range_start',
        'range_end',
        'authorization_date',
        'deadline_date',
        'is_active',
        'notes',
        'creator_id',
    ];

    protected function casts(): array
    {
        return [
            'document_type'      => DocumentType::class,
            'range_start'        => 'integer',
            'range_end'          => 'integer',
            'last_number'        => 'integer',
            'authorization_date' => 'date',
            'deadline_date'      => 'date',
            'is_active'          => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $cai) {
            // Una vez usado, el rango y la clave no pueden cambiar: los documentos
            // emitidos ya los imprimieron.
            if ($cai->getOriginal('last_number') !== null && $cai->isDirty(['cai', 'range_start', 'range_end', 'emission_point_id', 'document_type', 'authorization_date', 'deadline_date'])) {
                throw new \LogicException('Este CAI ya tiene documentos emitidos: su clave, rango y fechas no se pueden modificar.');
            }
        });

        static::deleting(function (self $cai) {
            if ($cai->last_number !== null) {
                throw new \LogicException('Este CAI ya tiene documentos emitidos y no se puede eliminar.');
            }
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function emissionPoint(): BelongsTo
    {
        return $this->belongsTo(EmissionPoint::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(FiscalDocument::class);
    }

    public function scopeUsableOn(Builder $query, CarbonInterface $date): Builder
    {
        return $query->where('is_active', true)
            ->whereDate('authorization_date', '<=', $date)
            ->whereDate('deadline_date', '>=', $date)
            ->where(fn (Builder $q) => $q->whereNull('last_number')->orWhereColumn('last_number', '<', 'range_end'));
    }

    public function nextNumber(): ?int
    {
        $next = $this->last_number === null ? $this->range_start : $this->last_number + 1;

        return $next <= $this->range_end ? $next : null;
    }

    public function totalCount(): int
    {
        return $this->range_end - $this->range_start + 1;
    }

    public function usedCount(): int
    {
        return $this->last_number === null ? 0 : $this->last_number - $this->range_start + 1;
    }

    public function remainingCount(): int
    {
        return $this->totalCount() - $this->usedCount();
    }

    public function usagePercent(): float
    {
        return round($this->usedCount() * 100 / max(1, $this->totalCount()), 1);
    }

    public function isExpired(?CarbonInterface $on = null): bool
    {
        return $this->deadline_date->lt(($on ?? now())->copy()->startOfDay());
    }

    public function isExhausted(): bool
    {
        return $this->nextNumber() === null;
    }

    public function daysUntilDeadline(?CarbonInterface $from = null): int
    {
        return (int) ($from ?? now())->copy()->startOfDay()->diffInDays($this->deadline_date, false);
    }

    public function needsRenewal(?CarbonInterface $on = null): bool
    {
        return ! $this->isExpired($on)
            && ! $this->isExhausted()
            && ($this->daysUntilDeadline($on) <= self::RENEWAL_WINDOW_DAYS || $this->usagePercent() >= self::USAGE_WARNING_PERCENT);
    }

    /** vigente, por_renovar, agotado, vencido o inactivo */
    public function statusKey(?CarbonInterface $on = null): string
    {
        return match (true) {
            ! $this->is_active          => 'inactivo',
            $this->isExpired($on)       => 'vencido',
            $this->isExhausted()        => 'agotado',
            $this->needsRenewal($on)    => 'por_renovar',
            default                     => 'vigente',
        };
    }

    public function formattedNumber(int $sequence): string
    {
        $point = $this->emissionPoint;

        return FiscalNumber::format($point->establishment->code, $point->code, $this->document_type, $sequence);
    }

    public function rangeFrom(): string
    {
        return $this->formattedNumber($this->range_start);
    }

    public function rangeTo(): string
    {
        return $this->formattedNumber($this->range_end);
    }
}
