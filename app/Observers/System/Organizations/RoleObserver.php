<?php

namespace App\Observers\System\Organizations;

use App\Models\System\Organizations\{Role};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use Illuminate\Contracts\Events\{ShouldHandleEventsAfterCommit};

class RoleObserver implements ShouldHandleEventsAfterCommit {

    public function saved(Role $role): void {

        RolePermissionService::invalidateRole((int) $role->id);

    }

    public function deleted(Role $role): void {

        RolePermissionService::invalidateRole((int) $role->id);

    }

}
