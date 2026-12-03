<?php

namespace Factunet\FiscalHonduras\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Webkul\Security\Models\User;
use Webkul\Support\Models\Company;
use Webkul\Support\Traits\BelongsToCompany;

/** Datos del emisor que exige el art. 10 numeral 1, uno por empresa. */
class Issuer extends Model
{
    use BelongsToCompany;

    protected $table = 'fiscal_hn_issuers';

    protected $fillable = [
        'company_id',
        'is_active',
        'rtn',
        'legal_name',
        'trade_name',
        'main_address',
        'phone',
        'email',
        'final_consumer_threshold',
        'creator_id',
    ];

    protected function casts(): array
    {
        return [
            'is_active'                => 'boolean',
            'final_consumer_threshold' => 'decimal:2',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public static function forCompany(?int $companyId): ?self
    {
        if (! $companyId) {
            return null;
        }

        return static::withoutGlobalScopes()->where('company_id', $companyId)->first();
    }

    public static function isActiveFor(?int $companyId): bool
    {
        return (bool) static::forCompany($companyId)?->is_active;
    }
}
