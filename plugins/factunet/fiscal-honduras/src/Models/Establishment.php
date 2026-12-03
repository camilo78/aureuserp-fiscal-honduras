<?php

namespace Factunet\FiscalHonduras\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Webkul\Security\Models\User;
use Webkul\Support\Models\Company;
use Webkul\Support\Traits\BelongsToCompany;

class Establishment extends Model
{
    use BelongsToCompany, SoftDeletes;

    protected $table = 'fiscal_hn_establishments';

    protected $fillable = [
        'company_id',
        'code',
        'name',
        'address',
        'phone',
        'is_active',
        'creator_id',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function emissionPoints(): HasMany
    {
        return $this->hasMany(EmissionPoint::class);
    }

    public function isMainOffice(): bool
    {
        return $this->code === '000';
    }

    public function getDisplayNameAttribute(): string
    {
        return "{$this->code} — {$this->name}";
    }
}
