<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Finance;

use App\Http\Requests\System\Base\{CompanyFormRequest};

final class CancelMiscExpenseRequest extends CompanyFormRequest {

    public function rules(): array {

        return [];

    }

}
