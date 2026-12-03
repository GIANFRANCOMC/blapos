<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Customers;

use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Customers\Customers\{CustomerHistoryRequest};
use App\Services\System\Customers\Customers\{CustomerHistoryService};
use Illuminate\Http\{JsonResponse};

final class CustomerHistoryController extends BaseController {

    public function show(CustomerHistoryRequest $request, int $id, CustomerHistoryService $history): JsonResponse {

        return $this->successResponse($history->page($id, $request->validated(), $this->getAuthUser()));

    }

    public function summary(CustomerHistoryRequest $request, int $id, CustomerHistoryService $history): JsonResponse {

        return $this->successResponse($history->summary($id, $request->validated(), $this->getAuthUser()));

    }

    protected function getTranslationNamespace(): string {

        return "System.Customers.customer";

    }

}
