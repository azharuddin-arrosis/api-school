<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;

class LandingSetting extends Model
{
    use HasUuid;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'mission_json' => 'array',
            'show_stats' => 'boolean',
            'show_ppdb' => 'boolean',
            'show_posts' => 'boolean',
            'show_modules' => 'boolean',
        ];
    }
}
