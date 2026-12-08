<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Catalogs\Subscriptions;

class UpdateSubscriptionRequest extends StoreSubscriptionRequest {

    protected function ignoredItemId(): ?int {

        return (int) $this->route("id");

    }

}
