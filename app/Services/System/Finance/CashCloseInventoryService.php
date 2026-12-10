<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use App\Helpers\System\{Numbers};
use App\Models\System\Finance\{CashSession};
use App\Services\System\Pagination\{SystemListCursorPaginator};
use App\Services\System\Tenancy\{TenantContext};
use App\Services\System\Warehouses\Inventory\{InventoryMovementService};
use Brick\Math\{BigDecimal};
use Illuminate\Contracts\Encryption\{DecryptException};
use Illuminate\Database\Query\{Builder, JoinClause};
use Illuminate\Pagination\{Cursor};
use Illuminate\Support\Facades\{Crypt, DB};
use Illuminate\Support\{Collection};
use Illuminate\Validation\{ValidationException};
use JsonException;

final class CashCloseInventoryService {

    private const INLINE_LIMIT = 500;
    private const PAGE_SIZE = 25;
    private const TABLE = "cash_session_inventory_counts";
    private const POSITION_COLUMNS = ["stock.warehouse_id", "stock.item_id", "stock.quantity as system_quantity"];
    private const DESCRIPTION_COLUMNS = [
        "warehouse.name as warehouse_name", "item.name as item_name",
        "item.internal_code as item_internal_code", "brand.name as brand_name",
    ];

    public function preview(CashSession $session): array {
        if(!$session->register?->is_main) {
            return ["inventory_counts" => [], "inventory_count_batched" => false];
        }

        $summary = $this->progress($session);
        if($summary["total"] > self::INLINE_LIMIT || $this->drafts($session)->exists()) {
            return ["inventory_counts" => [], "inventory_count_batched" => $summary];
        }

        return [
            "inventory_counts" => $this->describedPositions($this->positions($session))
                ->orderBy("stock.warehouse_id")->orderBy("stock.item_id")->get()
                ->map(fn($row) => $this->describe($row))->all(),
            "inventory_count_batched" => false,
        ];
    }

    public function page(CashSession $session, int $userId, ?string $token, bool $pendingOnly): array {
        $context = hash("sha256", serialize([
            app(TenantContext::class)->cacheNamespace(), (int) $session->id, $userId, $pendingOnly,
            CashRegisterAccess::workspaceCursorContext($userId),
        ]));
        [$cursor, $expires] = $this->cursor($token, $context);
        $query = $this->describedPositions($this->withDrafts($session))
            ->addSelect(["draft.counted_quantity", "draft.observation"])
            ->selectRaw("CASE WHEN draft.id IS NOT NULL AND draft.system_quantity <> stock.quantity THEN 1 ELSE 0 END as needs_review");

        if($pendingOnly) {
            $query->where(fn(Builder $pending) => $pending->whereNull("draft.id")->orWhereColumn("draft.system_quantity", "<>", "stock.quantity"));
        }

        $direction = $cursor?->pointsToPreviousItems() ? "desc" : "asc";
        if($cursor !== null) {
            $operator = $direction === "asc" ? ">" : "<";
            $warehouse = $cursor->parameter("warehouse_id");
            $item = $cursor->parameter("item_id");
            $query->where(fn(Builder $edge) => $edge->where("stock.warehouse_id", $operator, $warehouse)
                ->orWhere(fn(Builder $sameWarehouse) => $sameWarehouse->where("stock.warehouse_id", $warehouse)
                    ->where("stock.item_id", $operator, $item)));
        }

        $rows = $query->orderBy("stock.warehouse_id", $direction)->orderBy("stock.item_id", $direction)
            ->limit(self::PAGE_SIZE + 1)->get();
        $page = new SystemListCursorPaginator($rows, self::PAGE_SIZE, $cursor, [
            "path" => request()->url(), "parameters" => ["warehouse_id", "item_id"], "cursorName" => "cursor",
        ], static fn(Cursor $edge) => Crypt::encryptString(json_encode([
            "context" => $context, "expires" => $expires, "edge" => $edge->toArray(),
        ], JSON_THROW_ON_ERROR)));
        $metadata = $page->toArray();

        return $this->progress($session) + [
            "data" => $page->getCollection()->map(function($row) {
                $needsReview = (bool) $row->needs_review;

                return $this->describe($row) + [
                    "counted_quantity" => $needsReview || $row->counted_quantity === null ? null : (string) $row->counted_quantity,
                    "observation" => $row->observation,
                    "needs_review" => $needsReview,
                ];
            })->values()->all(),
            "next_cursor" => $metadata["next_cursor"],
            "prev_cursor" => $metadata["prev_cursor"],
        ];
    }

    /** El servicio de caja mantiene bloqueado el turno abierto durante los cambios del borrador. */
    public function save(CashSession $session, int $userId, array $counts): array {
        $counts = $this->indexCounts($counts);
        if($counts === []) {
            throw $this->invalid("Agrega al menos una posición para guardar el conteo.");
        }

        $groups = collect($counts)->groupBy("warehouse_id");
        $rows = $this->restrictToBatch($this->positions($session), $groups, "stock.")
            ->orderBy("stock.warehouse_id")->orderBy("stock.item_id")->lockForUpdate()->get(self::POSITION_COLUMNS);

        if($rows->count() !== count($counts)) {
            throw $this->invalid("Las posiciones de inventario cambiaron. Actualiza la lista y vuelve a contar las posiciones afectadas.");
        }

        $drafts = $this->restrictToBatch($this->drafts($session), $groups)->lockForUpdate()->get()->keyBy($this->positionKey(...));
        $writes = [];
        foreach($rows as $row) {
            $key = $this->positionKey($row);
            $count = $counts[$key];
            if(Numbers::compare($count["system_quantity"], $row->system_quantity) !== 0) {
                throw $this->invalid("Las existencias cambiaron desde que abriste el lote. Actualiza la lista y vuelve a contar las posiciones afectadas.");
            }
            $writes[] = $this->draftRow($session, $userId, $row, $count["counted_quantity"], $count["observation"] ?? null, $drafts->get($key));
        }

        $this->writeDrafts($writes);
        $this->removeOutOfScopeDrafts($session);

        return $this->progress($session);
    }

    public function fill(CashSession $session, int $userId): array {
        $rows = $this->lockedPositions($session);
        $drafts = $this->drafts($session)->lockForUpdate()->get()->keyBy($this->positionKey(...));
        $writes = [];
        $counted = 0;
        foreach($rows as $key => $row) {
            $draft = $drafts->get($key);
            if($draft !== null && Numbers::compare($draft->system_quantity, $row->system_quantity) === 0) {
                $counted++;

                continue;
            }
            $quantity = (string) $row->system_quantity;
            if(Numbers::compare($quantity, 0) >= 0) {
                $writes[] = $this->draftRow($session, $userId, $row, $quantity, $draft?->observation, $draft);
                $counted++;
            }
        }
        $this->writeDrafts($writes);
        $this->removeOutOfScopeDrafts($session);

        return ["total" => $rows->count(), "counted" => $counted];
    }

    public function finalize(CashSession $session, int $userId, array $counts, bool $batched): void {
        if(!$session->register?->is_main) {
            return;
        }

        $rows = $this->lockedPositions($session);
        $drafts = $this->drafts($session)->lockForUpdate()->get();
        if($batched || $rows->count() > self::INLINE_LIMIT || $drafts->isNotEmpty()) {
            if($counts !== []) {
                throw $this->invalid("Para este cierre guarda el conteo en el inventario por lotes.");
            }
            $counted = $drafts->keyBy($this->positionKey(...));
            if($drafts->count() !== $counted->count() || $counted->count() !== $rows->count() || $rows->diffKeys($counted)->isNotEmpty()) {
                throw $this->invalid("El inventario por lotes está incompleto o cambió de alcance. Revisa las posiciones pendientes antes de cerrar la caja.");
            }
            foreach($rows as $key => $row) {
                if(Numbers::compare($counted[$key]->system_quantity, $row->system_quantity) !== 0) {
                    throw $this->invalid("Las existencias cambiaron después del conteo. Vuelve a contar las posiciones marcadas para revisión.");
                }
            }

            $this->finalizeDrafts($session, $userId, $counted);

            return;
        }

        $counted = collect($this->indexCounts($counts));
        if($counted->count() !== $rows->count() || $rows->diffKeys($counted)->isNotEmpty()) {
            throw $this->invalid("Completa el conteo físico de todas las posiciones vigentes antes de cerrar la caja principal.");
        }
        foreach($counted as $key => $count) {
            if(isset($count["system_quantity"]) && Numbers::compare($count["system_quantity"], $rows[$key]->system_quantity) !== 0) {
                throw $this->invalid("Las existencias cambiaron desde que abriste el arqueo. Actualízalo y vuelve a contar las posiciones afectadas.");
            }
        }

        $records = [];
        foreach($rows as $key => $row) {
            $record = $this->draftRow($session, $userId, $row, $counted[$key]["counted_quantity"], $counted[$key]["observation"] ?? null);
            $records[] = array_replace($record, $this->applyCount($session, $userId, $record));
        }
        DB::table(self::TABLE)->insert($records);
    }

    private function finalizeDrafts(CashSession $session, int $userId, Collection $drafts): void {
        $unchanged = [];
        foreach($drafts as $row) {
            $draft = (array) $row;
            if(!$this->needsAdjustment($draft)) {
                $unchanged[] = $draft["id"];

                continue;
            }

            $this->drafts($session)->where("id", $draft["id"])->update($this->applyCount($session, $userId, $draft) + [
                "updated_at" => now(), "updated_by" => $userId,
            ]);
        }
        foreach(array_chunk($unchanged, self::INLINE_LIMIT) as $ids) {
            $this->drafts($session)->whereIn("id", $ids)->update([
                "status" => "ignored", "updated_at" => now(), "updated_by" => $userId,
            ]);
        }
    }

    private function applyCount(CashSession $session, int $userId, array $record): array {
        $movement = !$this->needsAdjustment($record) ? null : InventoryMovementService::apply([
            "warehouse_id" => $record["warehouse_id"], "item_id" => $record["item_id"], "user_id" => $userId,
            "movement_type" => InventoryMovementService::TYPE_CORRECTION,
            "origin_type" => InventoryMovementService::ORIGIN_PHYSICAL_COUNT, "origin_id" => $session->id,
            "resulting_balance" => $record["counted_quantity"], "reason" => "Ajuste por conteo físico en cierre de caja principal.",
            "metadata" => ["cash_session_id" => $session->id, "cash_register_id" => $session->cash_register_id, "observation" => $record["observation"]],
            "allow_negative" => false,
        ]);

        return ["status" => $movement ? "adjusted" : "ignored", "inventory_movement_id" => $movement?->id];
    }

    private function needsAdjustment(array $record): bool {
        // El kardex opera a precisión de empresa. Conservamos el residuo técnico en el arqueo.
        return Numbers::compare($record["difference_quantity"], 0) !== 0
            && Numbers::compare(Numbers::storage($record["counted_quantity"]), Numbers::storage($record["system_quantity"])) !== 0;
    }

    private function positions(CashSession $session): Builder {
        return DB::table("warehouse_items as stock")
            ->join("warehouses as warehouse", "warehouse.id", "=", "stock.warehouse_id")
            ->join("items as item", "item.id", "=", "stock.item_id")
            ->where("warehouse.branch_id", $session->branch_id)
            ->where("warehouse.status", "active")->where("stock.status", "active")
            ->where("item.status", "active")->where("item.type", "product");
    }

    private function lockedPositions(CashSession $session): Collection {
        return $this->positions($session)->orderBy("stock.warehouse_id")->orderBy("stock.item_id")
            ->lockForUpdate()->get(self::POSITION_COLUMNS)->keyBy($this->positionKey(...));
    }

    private function restrictToBatch(Builder $query, Collection $groups, string $prefix = ""): Builder {
        return $query->where(function(Builder $positions) use ($groups, $prefix) {
            foreach($groups as $warehouseId => $counts) {
                $positions->orWhere(fn(Builder $warehouse) => $warehouse->where($prefix."warehouse_id", $warehouseId)
                    ->whereIn($prefix."item_id", $counts->pluck("item_id")));
            }
        });
    }

    private function describedPositions(Builder $query): Builder {
        return $query->leftJoin("brands as brand", "brand.id", "=", "item.brand_id")
            ->select([...self::POSITION_COLUMNS, ...self::DESCRIPTION_COLUMNS]);
    }

    private function describe(object $row): array {
        return [
            "warehouse_id" => (int) $row->warehouse_id, "item_id" => (int) $row->item_id,
            "system_quantity" => (string) $row->system_quantity, "warehouse_name" => $row->warehouse_name,
            "item_name" => $row->item_name, "item_internal_code" => $row->item_internal_code, "brand_name" => $row->brand_name,
        ];
    }

    private function withDrafts(CashSession $session): Builder {
        // Agrupar materializa un índice del borrador por posición para recorrer los pendientes.
        $keys = $this->drafts($session)->select("warehouse_id", "item_id")->selectRaw("MAX(id) as id")
            ->groupBy("warehouse_id", "item_id");

        return $this->positions($session)->leftJoinSub($keys, "draft_position", fn(JoinClause $join) => $join
            ->on("draft_position.warehouse_id", "=", "stock.warehouse_id")->on("draft_position.item_id", "=", "stock.item_id"))
            ->leftJoin(self::TABLE." as draft", "draft.id", "=", "draft_position.id");
    }

    private function progress(CashSession $session): array {
        // Recorre sólo los conteos del turno y busca el stock por la clave almacén/producto.
        $currentQuantity = $this->positionForDraft($session)->select("stock.quantity")->limit(1);

        return [
            "total" => $this->positions($session)->count(),
            "counted" => $this->drafts($session)->where("system_quantity", "=", $currentQuantity)->count(),
        ];
    }

    private function drafts(CashSession $session): Builder {
        return DB::table(self::TABLE)->where("cash_session_id", $session->id)->where("status", "pending");
    }

    private function removeOutOfScopeDrafts(CashSession $session): void {
        $this->drafts($session)->whereNotExists($this->positionForDraft($session)->selectRaw("1"))->delete();
    }

    private function positionForDraft(CashSession $session): Builder {
        return $this->positions($session)->whereColumn("stock.warehouse_id", self::TABLE.".warehouse_id")
            ->whereColumn("stock.item_id", self::TABLE.".item_id");
    }

    private function draftRow(CashSession $session, int $userId, object $row, mixed $quantity, ?string $observation, ?object $draft = null): array {
        $counted = Numbers::formatDecimal($quantity, Numbers::MAX_PRECISION, "");
        $difference = (string) BigDecimal::of($counted)->minus((string) $row->system_quantity);

        return [
            "id" => $draft?->id, "branch_id" => $session->branch_id, "cash_session_id" => $session->id,
            "warehouse_id" => $row->warehouse_id, "item_id" => $row->item_id,
            "system_quantity" => $row->system_quantity, "counted_quantity" => $counted,
            "difference_quantity" => $difference,
            "observation" => $observation, "status" => "pending", "inventory_movement_id" => null,
            "created_at" => $draft?->created_at ?? now(), "created_by" => $draft?->created_by ?? $userId,
            "updated_at" => $draft ? now() : null, "updated_by" => $draft ? $userId : null,
        ];
    }

    private function writeDrafts(array $rows): void {
        foreach(array_chunk($rows, self::INLINE_LIMIT) as $chunk) {
            DB::table(self::TABLE)->upsert($chunk, ["id"], [
                "system_quantity", "counted_quantity", "difference_quantity", "observation", "updated_at", "updated_by",
            ]);
        }
    }

    private function indexCounts(array $counts): array {
        $indexed = [];
        foreach($counts as $count) {
            $key = $this->positionKey((object) $count);
            if(isset($indexed[$key])) {
                throw $this->invalid("Una posición sólo puede aparecer una vez en el conteo.");
            }
            $indexed[$key] = $count;
        }

        return $indexed;
    }

    private function positionKey(object $row): string {
        return (int) $row->warehouse_id.":".(int) $row->item_id;
    }

    private function cursor(?string $token, string $context): array {
        if($token === null) {
            return [null, time() + 3600];
        }
        try {
            $payload = json_decode(Crypt::decryptString($token), true, 8, JSON_THROW_ON_ERROR);
            $cursor = new Cursor($payload["edge"] ?? [], ($payload["edge"]["_pointsToNextItems"] ?? false) === true);
            if(($payload["context"] ?? null) === $context && is_int($payload["expires"] ?? null) && $payload["expires"] >= time()
                && (int) $cursor->parameter("warehouse_id") > 0 && (int) $cursor->parameter("item_id") > 0) {
                return [$cursor, $payload["expires"]];
            }
        } catch(DecryptException|JsonException|\UnexpectedValueException) {
            // Los cursores vencidos o inválidos se recuperan desde la primera página.
        }

        throw ValidationException::withMessages(["cursor" => "La página cambió o venció. Vuelve al inicio para continuar."]);
    }

    private function invalid(string $message): ValidationException {
        return ValidationException::withMessages(["inventory_counts" => $message]);
    }
}
