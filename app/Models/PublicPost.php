<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PublicPost extends Model
{
    use HasUuid;

    protected $fillable = [
        'unit_id',
        'title',
        'slug',
        'category',
        'excerpt',
        'content',
        'cover_image_url',
        'status',
        'published_at',
        'created_by',
        'likes_count',
        'views_count',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'likes_count' => 'integer',
            'views_count' => 'integer',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(PublicPostComment::class, 'public_post_id');
    }
}
