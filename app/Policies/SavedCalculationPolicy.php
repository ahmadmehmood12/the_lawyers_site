<?php

namespace App\Policies;

use App\Models\SavedCalculation;
use App\Models\User;
use App\Policies\Concerns\ChecksOrganizationAccess;
use Illuminate\Auth\Access\Response;

/**
 * Legal Tools: any member with `legal_tools.use` in the current workspace may use the tools. A saved
 * calculation is private to the member who saved it: other members and other tenants get 404.
 */
class SavedCalculationPolicy
{
    use ChecksOrganizationAccess;

    public function useTools(User $user): bool
    {
        return $this->currentOrganizationAllows($user, 'legal_tools.use');
    }

    public function view(User $user, SavedCalculation $calculation): Response
    {
        $base = $this->inOrganization($user, $calculation, 'legal_tools.use');
        if ($base->denied()) {
            return $base;
        }

        return $calculation->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, SavedCalculation $calculation): Response
    {
        return $this->view($user, $calculation);
    }

    public function delete(User $user, SavedCalculation $calculation): Response
    {
        return $this->view($user, $calculation);
    }
}
