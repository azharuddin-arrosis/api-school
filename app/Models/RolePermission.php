<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class RolePermission extends Model
{
    use Auditable, HasUuid, SoftDeletes;

    protected $guarded = ['id'];

    public function role(): BelongsTo { return $this->belongsTo(Role::class); }
    public function permission(): BelongsTo { return $this->belongsTo(Permission::class); }
}
