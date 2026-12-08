<?php

declare(strict_types=1);

namespace App\Http\Requests\Platform;

final class UpdatePlatformTenantModulesRequest extends PlatformFormRequest {

    protected const FORM = PlatformFormFields::MODULES;

}
