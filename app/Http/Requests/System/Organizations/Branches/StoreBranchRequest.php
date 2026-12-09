<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\Branches;

class StoreBranchRequest extends BranchRequest {

    public function rules(): array {

        return $this->branchRules();

    }

}
