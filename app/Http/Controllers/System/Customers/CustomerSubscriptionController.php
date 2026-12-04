<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Customers;

use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Customers\Customers\{CustomerRelatedRequest, ListCustomerRelatedRecordsRequest};
use App\Services\System\Customers\Customers\{CustomerSubscriptionService};
use Illuminate\Http\{JsonResponse};

final class CustomerSubscriptionController extends BaseController {
    public function index(ListCustomerRelatedRecordsRequest $request, int $id, CustomerSubscriptionService $service): JsonResponse {
        return $this->successResponse($service->page($id, $request->validated(), $this->getAuthUser()));
    }

    public function show(CustomerRelatedRequest $request, int $id, int $subscription, CustomerSubscriptionService $service): JsonResponse {
        return $this->successResponse($service->detail($id, $subscription, $this->getAuthUser()));
    }

    protected function getTranslationNamespace(): string {
        return "System.Customers.customer";
    }
}
