<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use App\Helpers\System\{Numbers, Utilities};
use Illuminate\Support\Facades\{DB};
use Illuminate\Support\{Collection};

final class FinancialSettlementReportService {

    public static function summarize(
        string $type,
        string $scope,
        ?string $dateFrom,
        ?string $dateTo,
        ?string $direction = null
    ): Collection {

        $scopes = $scope === "both" ? ["sale", "purchase"] : [$scope];

        $records = collect($scopes)
            ->flatMap(fn($currentScope) => $type === "payments"
                ? self::payments($currentScope, $dateFrom, $dateTo)
                : self::taxes($currentScope, $dateFrom, $dateTo)
            );
        if($direction !== null) {
            $records = $records->sortBy([
                ["name", $direction === "desc" ? "desc" : "asc"],
                ["scope", "asc"],
                ["code", "asc"],
            ]);
        }
        return $records->values();

    }

    private static function taxes(string $scope, ?string $from, ?string $to): Collection {

        [$detailTable, $headerTable, $foreignKey, $dateColumn] = $scope === "purchase"
            ? ["purchase_taxes", "purchase_headers", "purchase_header_id", "issue_date"]
            : ["sale_taxes", "sales_header", "sale_header_id", "issue_date"];
        $baseAmount = Numbers::sqlRound("SUM(detail.base_amount)");
        $amount = Numbers::sqlRound("SUM(detail.amount)");

        return DB::table("{$detailTable} as detail")
            ->join("{$headerTable} as header", "header.id", "=", "detail.{$foreignKey}")
            ->join("currencies as currency", "currency.id", "=", "header.currency_id")
            ->where("detail.status", "active")
            ->when($from, fn($query) => $query->where("header.{$dateColumn}", ">=", Utilities::startOfDay($from)))
            ->when($to, fn($query) => $query->where("header.{$dateColumn}", "<=", Utilities::endOfDay($to)))
            ->groupBy("detail.tax_id", "detail.name", "detail.calculation_type", "detail.operation_type", "currency.id", "currency.code", "currency.sign")
            ->selectRaw("? as scope, detail.tax_id, detail.name, detail.calculation_type, detail.operation_type, currency.id as currency_id, currency.code, currency.sign, COUNT(DISTINCT header.id) as documents, SUM(detail.quantity) as quantity, {$baseAmount} as base_amount, {$amount} as amount", [$scope])
            ->get();

    }

    private static function payments(string $scope, ?string $from, ?string $to): Collection {

        [$detailTable, $headerTable, $foreignKey, $dateColumn] = $scope === "purchase"
            ? ["purchase_payments", "purchase_headers", "purchase_header_id", "issue_date"]
            : ["sale_payments", "sales_header", "sale_header_id", "issue_date"];
        $amount = Numbers::sqlRound("SUM(detail.amount)");

        return DB::table("{$detailTable} as detail")
            ->join("{$headerTable} as header", "header.id", "=", "detail.{$foreignKey}")
            ->join("currencies as currency", "currency.id", "=", "header.currency_id")
            ->where("detail.status", "active")
            ->when($from, fn($query) => $query->where("header.{$dateColumn}", ">=", Utilities::startOfDay($from)))
            ->when($to, fn($query) => $query->where("header.{$dateColumn}", "<=", Utilities::endOfDay($to)))
            ->groupBy("detail.payment_method_id", "detail.name", "currency.id", "currency.code", "currency.sign")
            ->selectRaw("? as scope, detail.payment_method_id, detail.name, currency.id as currency_id, currency.code, currency.sign, COUNT(DISTINCT header.id) as documents, {$amount} as amount", [$scope])
            ->get();

    }

}
