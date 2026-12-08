<?php

declare(strict_types=1);

namespace App\Http\Requests\Platform;

final class UpdatePlatformTenantStatusRequest extends PlatformFormRequest {

    protected const FORM = PlatformFormFields::TENANT_STATUS;

}
