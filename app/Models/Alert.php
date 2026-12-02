<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Alert extends Model
{
    use BelongsToTenant;

    public const STATE_ALERTING = 'ALERTING';
    public const STATE_RESOLVED = 'RESOLVED';

    protected $fillable = [
        'tenant_id',
        'alert_rule_id',
        'sensor_id',
        'state',
        'started_at',
        'ended_at',
        'triggered_value',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'triggered_value' => 'decimal:2',
        ];
    }

    public function alertRule(): BelongsTo
    {
        return $this->belongsTo(AlertRule::class);
    }

    public function sensor(): BelongsTo
    {
        return $this->belongsTo(Sensor::class);
    }
}
