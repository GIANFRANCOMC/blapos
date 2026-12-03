<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Customers;

use App\Http\Controllers\{Controller};
use App\Http\Requests\System\Customers\Customers\{CustomerExportActionRequest, StoreCustomerExportRequest};
use App\Services\System\Customers\Customers\{CustomerExportService};
use Illuminate\Http\{JsonResponse};
use Symfony\Component\HttpFoundation\{BinaryFileResponse};

final class CustomerExportController extends Controller {

    public function store(StoreCustomerExportRequest $request, CustomerExportService $exports): JsonResponse {

        return response()->json(["bool" => true] + $exports->create($request->user(), $request->validated()), 202);

    }

    public function show(CustomerExportActionRequest $request, string $uuid, CustomerExportService $exports): JsonResponse {

        return response()->json(["bool" => true, "data" => $exports->status($request->user(), $uuid)]);

    }

    public function advance(CustomerExportActionRequest $request, string $uuid, CustomerExportService $exports): JsonResponse {

        return response()->json(["bool" => true, "data" => $exports->advance($request->user(), $uuid)]);

    }

    public function destroy(CustomerExportActionRequest $request, string $uuid, CustomerExportService $exports): JsonResponse {

        return response()->json(["bool" => true, "data" => $exports->cancel($request->user(), $uuid)]);

    }

    public function download(CustomerExportActionRequest $request, string $uuid, CustomerExportService $exports): BinaryFileResponse {

        return $exports->download($request->user(), $uuid);

    }

}
