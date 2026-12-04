<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Customers;

use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Customers\Customers\{CustomerRelatedRequest, ListCustomerRelatedRecordsRequest};
use App\Services\System\Customers\Customers\{CustomerComplaintService};
use Illuminate\Http\{JsonResponse};
use Illuminate\Support\Facades\{Storage};
use Symfony\Component\HttpFoundation\{StreamedResponse};

final class CustomerComplaintController extends BaseController {
    public function index(ListCustomerRelatedRecordsRequest $request, int $id, CustomerComplaintService $service): JsonResponse {
        return $this->successResponse($service->page($id, $request->validated(), $this->getAuthUser()));
    }

    public function show(CustomerRelatedRequest $request, int $id, int $complaint, CustomerComplaintService $service): JsonResponse {
        return $this->successResponse($service->detail($id, $complaint, $this->getAuthUser()));
    }

    public function downloadAttachment(CustomerRelatedRequest $request, int $id, int $complaint, int $attachment, CustomerComplaintService $service): StreamedResponse {
        $file = $service->attachment($id, $complaint, $attachment, $this->getAuthUser());

        return Storage::disk("local")->download($file->file_path, $file->file_name, ["Content-Type" => $file->mime_type, "Cache-Control" => "private, no-store"]);
    }

    protected function getTranslationNamespace(): string {
        return "System.Customers.customer";
    }
}
