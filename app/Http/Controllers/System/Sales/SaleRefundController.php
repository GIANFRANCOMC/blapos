<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Sales;

use App\Helpers\System\{ApiResponse};
use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Finance\{CashWorkspaceRequest};
use App\Http\Requests\System\Sales\{StoreSaleRefundRequest};
use App\Services\System\Sales\{SaleRefundService};
use DomainException;
use Illuminate\Auth\Access\{AuthorizationException};
use Illuminate\Database\Eloquent\{ModelNotFoundException};
use Illuminate\Http\{JsonResponse};

final class SaleRefundController extends BaseController {
    protected function getTranslationNamespace(): string {
        return "System.Sales.sale";
    }

    public function show(CashWorkspaceRequest $request, int $id, SaleRefundService $service): JsonResponse {
        try {
            return ApiResponse::success($service->preview($id, $this->getUserId()));
        }catch(AuthorizationException $exception) {
            return ApiResponse::error($exception->getMessage(), 403);
        }catch(ModelNotFoundException $exception) {
            return ApiResponse::notFound("La venta no está disponible.");
        }
    }

    public function store(StoreSaleRefundRequest $request, int $id, SaleRefundService $service): JsonResponse {
        try {
            $result = $service->recordRefund($id, $this->getUserId(), $request->validated());

            return ApiResponse::success($result, $result["alreadyRecorded"]
                ? "El reembolso ya estaba registrado. No se generó otra salida de caja."
                : "Reembolso registrado. La salida quedó vinculada a la venta y al turno seleccionado. El stock no fue modificado.");
        }catch(DomainException $exception) {
            return ApiResponse::error($exception->getMessage(), 422);
        }catch(AuthorizationException $exception) {
            return ApiResponse::error($exception->getMessage(), 403);
        }catch(ModelNotFoundException $exception) {
            return ApiResponse::notFound("La venta o el turno seleccionado no están disponibles.");
        }
    }
}
