<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PpdbWave extends Model
{
    use Auditable, HasUuid, SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'start_date' => 'date',
            'end_date' => 'date',
            'required_documents' => 'array',
            'supporting_documents' => 'array',
            'custom_requirements' => 'array',
            'requires_test' => 'boolean',
            'require_verification_for_exam_card' => 'boolean',
            'registration_fee' => 'decimal:2',
            'enrollment_fee' => 'decimal:2',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function requirementTemplate(): BelongsTo
    {
        return $this->belongsTo(PpdbRequirementTemplate::class, 'requirement_template_id');
    }

    public function applicants(): HasMany
    {
        return $this->hasMany(PpdbApplicant::class, 'wave_id');
    }
}
