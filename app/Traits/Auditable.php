<?php

namespace App\Traits;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait Auditable
{
    protected static function bootAuditable(): void
    {
        static::creating(function ($model) {
            if (Auth::check()) {
                $model->created_by ??= Auth::id();
                $model->updated_by ??= Auth::id();
            }
        });

        static::updating(function ($model) {
            if (Auth::check()) {
                $model->updated_by = Auth::id();
            }
        });

        static::created(fn ($model) => self::writeAuditLog('CREATE', $model, null, $model->getAttributes()));
        static::updated(fn ($model) => self::writeAuditLog('UPDATE', $model, $model->getOriginal(), $model->getChanges()));
        static::deleted(fn ($model) => self::writeAuditLog('DELETE', $model, $model->getOriginal(), null));
    }

    protected static function writeAuditLog(string $action, $model, ?array $oldValues, ?array $newValues): void
    {
        try {
            DB::table('audit_logs')->insert([
                'id' => (string) Str::uuid(),
                'user_id' => Auth::id(),
                'unit_id' => $model->unit_id ?? request()->header('X-Unit-Id'),
                'action' => $action,
                'table_name' => $model->getTable(),
                'record_id' => (string) $model->getKey(),
                'old_values' => $oldValues ? json_encode($oldValues) : null,
                'new_values' => $newValues ? json_encode($newValues) : null,
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // Jangan gagalkan transaksi utama jika audit_logs belum dimigrasi
        }
    }
}
