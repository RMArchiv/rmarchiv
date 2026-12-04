<?php

namespace App\Policies;

use App\Models\Developer;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class DeveloperPolicy
{
    public function view(?User $user, Developer $developer): Response
    {
        if ($developer->internal_qa && !\App\Support\DeveloperVisibility::allowsInternalQa($user)) {
            return Response::denyAsNotFound();
        }

        return Response::allow();
    }

    public function manageAliases(?User $user, Developer $developer): Response
    {
        if ($developer->internal_qa && !\App\Support\DeveloperVisibility::allowsInternalQaAssignment($user)) {
            return Response::denyAsNotFound();
        }

        return Response::allow();
    }

    public function assignToGame(?User $user, Developer $developer): Response
    {
        if ($developer->internal_qa && !\App\Support\DeveloperVisibility::allowsInternalQaAssignment($user)) {
            return Response::denyAsNotFound();
        }

        return Response::allow();
    }
}
