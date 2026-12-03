<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Per-user counter behind "recently used tools", "frequently used" and "recently viewed terms". */
#[Fillable(['user_id', 'kind', 'key', 'hits', 'last_visited_at'])]
class LegalToolVisit extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['hits' => 'integer', 'last_visited_at' => 'datetime'];
    }
}
