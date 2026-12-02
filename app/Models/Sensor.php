<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sensor extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'sensor_id',
        'name',
        'location',
        'unit',
        'offline_after_minutes',
    ];

    protected function casts(): array
    {
        return [
            'offline_after_minutes' => 'integer',
            'is_offline' => 'boolean',
            'last_reading_at' => 'datetime',
        ];
    }

    public function readings(): HasMany
    {
        return $this->hasMany(Reading::class);
    }

    public function alertRules(): HasMany
    {
        return $this->hasMany(AlertRule::class);
    }

    public function latestReading()
    {
        return $this->hasOne(Reading::class)->latestOfMany('recorded_at');
    }
}
