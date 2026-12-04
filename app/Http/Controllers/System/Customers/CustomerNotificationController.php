<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Customers;

use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Customers\Customers\{CustomerNotificationRequest, ListCustomerNotificationsRequest, RetryCustomerNotificationRequest};
use App\Services\System\Customers\Customers\{CustomerNotificationService};
use Illuminate\Http\{JsonResponse};

final class CustomerNotificationController extends BaseController {
    public function index(ListCustomerNotificationsRequest $request, int $id, CustomerNotificationService $service): JsonResponse {
        return $this->successResponse($service->page($id, $request->validated(), $this->getAuthUser()));
    }
    public function show(CustomerNotificationRequest $request, int $id, int $notification, CustomerNotificationService $service): JsonResponse {
        return $this->successResponse($service->detail($id, $notification, $this->getAuthUser()));
    }
    public function retry(RetryCustomerNotificationRequest $request, int $id, int $notification, CustomerNotificationService $service): JsonResponse {
        return response()->json(["bool" => true, "msg" => "Notificación preparada para reintento.", "data" => $service->retry($id, $notification, $this->getAuthUser())]);
    }
    protected function getTranslationNamespace(): string {
        return "System.Customers.customer";
    }
}
