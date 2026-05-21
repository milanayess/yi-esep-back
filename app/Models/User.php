<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory;
    use Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'apartment_number',
        'account_number',
        'address',
        'floor',
        'area_m2',
        'residents_count',
        'phone',
        'is_active',
        'registration_status',
        'receipt_code',
        'phone_verified_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'area_m2' => 'decimal:2',
            'residents_count' => 'integer',
            'is_active' => 'boolean',
            'phone_verified_at' => 'datetime',
        ];
    }

    public function readings(): HasMany
    {
        return $this->hasMany(MeterReading::class);
    }

    public function apiTokens(): HasMany
    {
        return $this->hasMany(ApiToken::class);
    }

    public function simulatorProfiles(): HasMany
    {
        return $this->hasMany(SimulatorProfile::class);
    }
}
