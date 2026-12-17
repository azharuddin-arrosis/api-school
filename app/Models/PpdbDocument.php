<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PpdbDocument extends Model
{
    use Auditable, HasUuid, SoftDeletes;

    protected $guarded = ['id'];

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(PpdbApplicant::class, 'applicant_id');
    }
}
