<?php

declare(strict_types=1);

namespace App\Http\Requests\Platform;

final class UpdatePlatformAnnouncementStatusRequest extends PlatformFormRequest {

    protected const FORM = PlatformFormFields::ANNOUNCEMENT_STATUS;

    public function authorize(): bool {

        if(!parent::authorize()) return false;

        abort_unless((int) $this->route("announcement")->tenant_database_id === (int) $this->route("tenant")->id, 404);

        return true;

    }

}
