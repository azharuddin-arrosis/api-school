<?php

namespace App\Helpers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ConfigHelper
{
    public static function get(string $unitId, string $key, mixed $default = null): mixed
    {
        $configs = Cache::remember("unit_configs:{$unitId}", 300, function () use ($unitId) {
            return DB::table('unit_configs')
                ->where('unit_id', $unitId)
                ->pluck('config_value', 'config_key')
                ->toArray();
        });

        return $configs[$key] ?? $default;
    }

    public static function isFeatureEnabled(string $unitId, string $featureKey): bool
    {
        $val = self::get($unitId, $featureKey, 'false');
        return filter_var($val, FILTER_VALIDATE_BOOLEAN);
    }

    public static function clearCache(string $unitId): void
    {
        Cache::forget("unit_configs:{$unitId}");
    }
}
