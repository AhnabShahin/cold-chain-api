<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AlertRule extends Model
{
    use BelongsToTenant;

    public const STATE_OK = 'OK';
    public const STATE_ALERTING = 'ALERTING';

    protected $fillable = [
        'tenant_id',
        'sensor_id',
        'name',
        'operator',
        'threshold',
        'duration_minutes',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'threshold' => 'decimal:2',
            'duration_minutes' => 'integer',
            'is_active' => 'boolean',
            'breach_started_at' => 'datetime',
            'last_evaluated_at' => 'datetime',
        ];
    }

    public function sensor(): BelongsTo
    {
        return $this->belongsTo(Sensor::class);
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class);
    }

    /** Does the given value breach this rule's condition? */
    public function isBreached(float $value): bool
    {
        return $this->operator === '>'
            ? $value > (float) $this->threshold
            : $value < (float) $this->threshold;
    }
}
