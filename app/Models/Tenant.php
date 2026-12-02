<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Tenant extends Model
{
    protected $fillable = ['name', 'sensor_api_key_hash'];

    protected $hidden = ['sensor_api_key_hash'];

    /**
     * Generate a raw sensor API key and return [rawKey, hash]. Only the hash is
     * stored; the raw key is shown to the owner exactly once.
     */
    public static function generateSensorApiKey(): array
    {
        $raw = 'sk_'.Str::random(48);

        return [$raw, hash('sha256', $raw)];
    }

    public static function hashSensorApiKey(string $raw): string
    {
        return hash('sha256', $raw);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function sensors(): HasMany
    {
        return $this->hasMany(Sensor::class);
    }
}
