<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PublicPostComment extends Model
{
    use HasUuid;

    protected $fillable = [
        'public_post_id',
        'author_name',
        'author_role',
        'content',
        'is_approved',
    ];

    protected function casts(): array
    {
        return [
            'is_approved' => 'boolean',
        ];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(PublicPost::class, 'public_post_id');
    }
}
