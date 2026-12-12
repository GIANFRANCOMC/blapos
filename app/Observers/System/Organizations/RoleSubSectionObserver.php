<?php

namespace App\Observers\System\Organizations;

use App\Models\System\Organizations\{RoleSubSection};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use Illuminate\Contracts\Events\{ShouldHandleEventsAfterCommit};

class RoleSubSectionObserver implements ShouldHandleEventsAfterCommit {

    public function saved(RoleSubSection $permission): void {

        RolePermissionService::invalidateRole((int) $permission->role_id);

    }

    public function deleted(RoleSubSection $permission): void {

        RolePermissionService::invalidateRole((int) $permission->role_id);

    }

}
