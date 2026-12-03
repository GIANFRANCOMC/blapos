<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Customers\Customers;

use App\Http\Requests\System\Base\{CompanyFormRequest};

final class CustomerExportActionRequest extends CompanyFormRequest {

    public function rules(): array {

        return [];

    }

}
