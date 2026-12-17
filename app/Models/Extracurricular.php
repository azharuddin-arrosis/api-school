<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Extracurricular extends Model
{
    use Auditable, HasUuid, SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'schedule_day' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function coaches(): HasMany
    {
        return $this->hasMany(EmployeeExtracurricular::class, 'extracurricular_id');
    }

    public function students(): HasMany
    {
        return $this->hasMany(StudentExtracurricular::class, 'extracurricular_id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(ExtracurricularSession::class, 'extracurricular_id');
    }
}
