<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A calculator run a member saved to their account. Inputs, result and the optional matter / client
 * reference are encrypted at rest; only the member who saved it can open it (SavedCalculationPolicy).
 */
#[Fillable(['organization_id', 'user_id', 'tool', 'title', 'reference', 'inputs', 'result', 'result_status'])]
class SavedCalculation extends Model
{
    use BelongsToOrganization;

    protected function casts(): array
    {
        return ['inputs' => 'encrypted:array', 'result' => 'encrypted:array', 'reference' => 'encrypted'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
