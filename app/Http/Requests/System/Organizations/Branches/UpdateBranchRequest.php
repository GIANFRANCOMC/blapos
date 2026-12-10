<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\Branches;

use App\Services\System\Organizations\Branches\{BranchService};

class UpdateBranchRequest extends BranchRequest {

    public function authorize(): bool {

        if(!parent::authorize()) return false;
        BranchService::requireAccessibleBranch((int) $this->route("id"), (int) $this->user()->id);

        return true;

    }

    public function rules(): array {

        return $this->branchRules((int) $this->route("id"));

    }

}
