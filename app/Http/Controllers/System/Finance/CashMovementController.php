<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Finance;

use App\Helpers\System\{Numbers};
use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Finance\{CashFilterRequest, StoreCashMovementRequest};
use App\Services\System\Finance\{CashMovementConfigService, CashMovementService, CashRegisterOptionsService};
use Illuminate\Contracts\View\{View};
use Illuminate\Http\{JsonResponse};
use RuntimeException;
use Symfony\Component\HttpFoundation\{StreamedResponse};

final class CashMovementController extends BaseController {

    public function __construct(private readonly CashMovementService $service) {

    }

    public function index(): View {

        return view("System/general/Finance/cash_movements/main");

    }

    public function initParams(): JsonResponse {

        $params = clone CashMovementConfigService::getInitParams("main", $this->getUserId());
        $params->config = clone $params->config;
        // Open-session state is fresh for every request, outside reference-data cache.
        $params->config->registers = CashRegisterOptionsService::registers($this->getUserId(), true);

        return response()->json($params);

    }

    public function list(CashFilterRequest $request): JsonResponse {

        return response()->json([
            "bool" => true,
            "data" => $this->service->listMovements(
                $request->filters(),
                $this->getPerPage($request),
                $this->getUserId(),
                $request->validated("cursor")
            ),
        ]);

    }

    public function store(StoreCashMovementRequest $request): JsonResponse {

        try {

            $movement = $this->service->registerMovement(
                $this->getUserId(),
                $request->validated()
            );

            return response()->json([
                "bool" => true,
                "msg" => "Movimiento registrado correctamente.",
                "data" => $movement->only(["id", "cash_session_id"]),
            ]);

        }catch(RuntimeException $exception) {

            return response()->json(["bool" => false, "msg" => $exception->getMessage()], 422);

        }

    }

    public function export(CashFilterRequest $request): StreamedResponse {

        $rows = $this->service->movementsForExport(
            $request->filters(),
            $this->getUserId()
        );

        return response()->streamDownload(function() use ($rows) {

            $handle = fopen("php://output", "w");
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ["Fecha", "Caja", "Sucursal", "Tipo", "Método de pago", "Referencia", "Responsable", "Importe"], ";");

            foreach($rows as $row) {

                $text = fn($value) => preg_match("/^[=+@\\t\\r-]/u", (string) $value) ? "'".$value : $value;
                fputcsv($handle, [
                    $row->occurred_at,
                    $text($row->cashSession?->register?->name),
                    $text($row->branch?->name),
                    $row->movement_type,
                    $text($row->paymentMethod?->name ?? "Efectivo / caja"),
                    $text($row->reference),
                    $text($row->user?->name),
                    Numbers::formatDecimal($row->amount, thousandsSeparator: ""),
                ], ";");

            }

            fclose($handle);

        }, "blapos-caja-movimientos-".now()->format("Ymd-His").".csv", ["Content-Type" => "text/csv; charset=UTF-8"]);

    }

    protected function getTranslationNamespace(): string {

        return "System.Finance.cash_movements";

    }

}
