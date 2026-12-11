<?php

declare(strict_types=1);

namespace App\Services\System\Customers\Customers;

use App\Exports\System\Customers\{CustomerListExport};
use App\Models\System\Customers\{Customer, CustomerExport};
use App\Models\System\General\{IdentityDocumentType};
use App\Models\System\Organizations\{User};
use App\Services\System\Exports\{LockedExportDownloadResponse, StreamingXlsxWriter};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Tenancy\{TenantContext};
use Carbon\{CarbonImmutable};
use Illuminate\Database\Eloquent\{Builder};
use Illuminate\Http\Exceptions\{HttpResponseException};
use Illuminate\Support\Facades\{DB, Log};
use Illuminate\Support\{Str};
use RuntimeException;
use Symfony\Component\HttpFoundation\{BinaryFileResponse};
use Throwable;

/** Tenant-local durable preparation. Each advance reads one bounded keyset batch. */
final class CustomerExportService {

    private const ACTIVE = ["queued", "processing", "finalizing"];
    private const COLUMNS = ["customers.id", "customers.identity_document_type_id", "customers.document_number", "customers.name", "customers.email", "customers.phone_number", "customers.gender", "customers.birthdate", "customers.status"];

    public function create(User $actor, array $filters): array {

        $actor = $this->authorizeFresh($actor);
        $this->prune();
        $filters = $this->filters($filters);
        $hash = hash("sha256", json_encode($filters, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $connection = DB::connection();
        $key = "customer_exports_".substr($this->namespace(), 0, 24);
        $acquired = (int) ($connection->selectOne("SELECT GET_LOCK(?,1) AS acquired", [$key], false)->acquired ?? 0) === 1;
        abort_unless($acquired, 429, "Hay varias exportaciones en preparación. Inténtalo en unos segundos.");

        try {
            $active = CustomerExport::query()->where("actor_id", $actor->id)->where("session_version", $actor->session_version)
                ->whereIn("status", self::ACTIVE)->where("expires_at", ">", $this->now())->orderBy("created_at")->first();
            if($active !== null) {
                if(hash_equals($active->filter_hash, $hash)) return ["data" => $this->serialize($active), "duplicate" => true];
                throw new HttpResponseException(response()->json(["bool" => false, "msg" => "Ya tienes una exportación en preparación. Cancélala antes de cambiar los filtros.", "active_export" => $this->serialize($active)], 409));
            }
            $activeCount = CustomerExport::query()->whereIn("status", self::ACTIVE)->where("expires_at", ">", $this->now())->count();
            abort_if($activeCount >= $this->limit("max_active", 4, 1, 16), 429, "Hay varias exportaciones en preparación. Inténtalo más tarde.");
            $budget = CustomerExport::query()->selectRaw("COUNT(*) AS jobs,COALESCE(SUM(reserved_bytes),0) AS reserved")->first();
            $reservation = $this->rawLimit() * 2;
            abort_if((int) $budget->jobs >= $this->limit("max_retained", 32, 1, 256)
                || (int) $budget->reserved + $reservation > $this->limit("max_total_reserved_bytes", 16 * 1024 ** 3, 1024 ** 2, 64 * 1024 ** 3),
                429, "El espacio temporal de exportaciones está ocupado. Inténtalo más tarde.");
            $root = $this->root();
            $available = disk_free_space($root);
            abort_if($available !== false && $available < $reservation, 429, "No hay suficiente espacio temporal para preparar otra exportación.");
            $now = $this->instant();
            $job = CustomerExport::query()->create([
                "id" => (string) Str::uuid(), "actor_id" => $actor->id, "session_version" => $actor->session_version,
                "source_namespace" => $this->namespace(), "filter_hash" => $hash, "filters" => $filters,
                "snapshot_id" => (int) (Customer::query()->max("id") ?? 0), "reserved_bytes" => $reservation,
                "status" => "queued", "created_at" => $now->format("Y-m-d H:i:s.u"), "updated_at" => $now->format("Y-m-d H:i:s.u"),
                "expires_at" => $now->addHours($this->limit("lifetime_hours", 2, 1, 24))->format("Y-m-d H:i:s.u"),
            ]);
            return ["data" => $this->serialize($job), "duplicate" => false];
        }finally {
            $connection->selectOne("SELECT RELEASE_LOCK(?) AS released", [$key], false);
        }

    }

    public function status(User $actor, string $uuid): array {

        $job = $this->owned($actor, $uuid);
        $this->expire($job);
        if(in_array($job->status, ["failed", "cancelled", "expired"], true) && (int) $job->reserved_bytes > 0) $this->clean($job);
        if($job->status === "ready") $this->compactReady($job);
        $this->prune($job->id);
        return $this->serialize($job->refresh());

    }

    public function advance(User $actor, string $uuid): array {

        $job = $this->owned($actor, $uuid);
        $this->expire($job);
        if(!in_array($job->status, self::ACTIVE, true)) return $this->serialize($job);
        $directory = $this->directory($job);
        $lock = $this->lock($directory, LOCK_EX | LOCK_NB);
        if($lock === null) return $this->serialize($job->refresh());
        $lease = (string) Str::uuid();
        $claimed = false;

        try {
            $claimed = CustomerExport::query()->whereKey($job->id)->whereIn("status", self::ACTIVE)->where("expires_at", ">", $this->now())
                ->where(fn(Builder $query) => $query->whereNull("lease_until")->orWhere("lease_until", "<", $this->now()))
                ->update(["lease_id" => $lease, "lease_until" => $this->instant()->addSeconds($this->limit("lease_seconds", 120, 15, 600))->format("Y-m-d H:i:s.u"), "updated_at" => $this->now()]) === 1;
            if(!$claimed) return $this->serialize($job->refresh());
            $job->refresh();
            $this->authorizeJobActor($job);
            $state = $job->writer_state;
            if($state === null) {
                $layout = new CustomerListExport;
                $state = StreamingXlsxWriter::begin($directory, $layout->headings(), $layout->columnWidths());
                if(!$this->checkpoint($job, $lease, ["writer_state" => $state, "status" => "processing"])) return $this->serialize($job->refresh());
                $job->writer_state = $state;
                $job->status = "processing";
            }
            if($job->status === "finalizing") {
                $result = StreamingXlsxWriter::finish($directory, $state, $directory."/customers.xlsx");
                if($result["bytes"] > $this->rawLimit()) throw new RuntimeException("size_limit");
                $this->authorizeJobActor($job);
                $retainedBytes = $result["bytes"] + array_sum(array_column($result["state"]["sheets"], "offset"));
                if($this->checkpoint($job, $lease, ["status" => "ready", "bytes" => $result["bytes"], "reserved_bytes" => $retainedBytes, "lease_id" => null, "lease_until" => null])) {
                    // Ready artifacts never resume their XML state. Reclaim source XML after SQL commits ready.
                    StreamingXlsxWriter::removeWorksheets($directory);
                    CustomerExport::query()->whereKey($job->id)->where("status", "ready")->update(["reserved_bytes" => $result["bytes"]]);
                }
                return $this->serialize($job->refresh());
            }
            $chunk = $this->limit("chunk_size", 20000, 1, 20000);
            $batch = $this->batch($job, $chunk);
            $state = StreamingXlsxWriter::append($directory, $state, $batch["rows"]);
            $rawBytes = array_sum(array_map(static fn(array $sheet) => (int) $sheet["offset"], $state["sheets"]));
            if($rawBytes > $this->rawLimit()) throw new RuntimeException("size_limit");
            $this->authorizeJobActor($job);
            $this->checkpoint($job, $lease, [
                "writer_state" => $state, "last_name" => $batch["last_name"], "last_id" => $batch["last_id"],
                "rows" => (int) $job->rows + count($batch["rows"]), "bytes" => $rawBytes,
                "status" => count($batch["rows"]) < $chunk ? "finalizing" : "processing",
            ]);
        }catch(Throwable $failure) {
            if(!$claimed) throw $failure;
            $code = $failure->getMessage() === "size_limit" ? "size_limit" : "preparation_failed";
            $reference = (string) Str::uuid();
            CustomerExport::query()->whereKey($job->id)->where("lease_id", $lease)->whereIn("status", self::ACTIVE)->update([
                "status" => "failed", "failure_code" => $code, "error_id" => $reference, "lease_id" => null, "lease_until" => null, "updated_at" => $this->now(),
            ]);
            // Keep exception payload, SQL, actor details and exported values out of this log entry.
            try {
                Log::warning("customer_export_failed", ["export_id" => $job->id, "error_id" => $reference, "reason" => $code]);
            }catch(Throwable $ignored) {
                // The durable task still retains the safe reason/reference when logging is unavailable.
            }
        }finally {
            if($claimed) CustomerExport::query()->whereKey($job->id)->where("lease_id", $lease)->update(["lease_id" => null, "lease_until" => null, "updated_at" => $this->now()]);
            $this->unlock($lock);
            $job->refresh();
            if(in_array($job->status, ["failed", "cancelled", "expired"], true)) $this->clean($job);
        }
        return $this->serialize($job->refresh());

    }

    public function cancel(User $actor, string $uuid): array {

        $job = $this->owned($actor, $uuid);
        CustomerExport::query()->whereKey($job->id)->whereIn("status", self::ACTIVE)->update(["status" => "cancelled", "lease_id" => null, "lease_until" => null, "updated_at" => $this->now()]);
        $job->refresh();
        if($job->status === "cancelled") $this->clean($job);
        return $this->serialize($job->refresh());

    }

    public function download(User $actor, string $uuid): BinaryFileResponse {

        $job = $this->owned($actor, $uuid);
        $this->expire($job);
        abort_if($job->status === "expired", 410, "La exportación venció. Prepara un nuevo archivo.");
        abort_unless($job->status === "ready", 409, "El archivo todavía no está listo para descargar.");
        $directory = $this->directory($job, false);
        $lock = $this->lock($directory, LOCK_SH | LOCK_NB, false);
        abort_if($lock === null, 409, "El archivo no está disponible. Vuelve a intentarlo.");
        try {
            $job = $this->owned($actor, $uuid);
            abort_if($this->expired($job), 410, "La exportación venció. Prepara un nuevo archivo.");
            $path = $directory."/customers.xlsx";
            clearstatcache(true, $path);
            abort_unless(is_file($path) && !is_link($path) && filesize($path) === (int) $job->bytes, 410, "El archivo ya no está disponible. Prepara una nueva exportación.");
            $response = new LockedExportDownloadResponse($path, $lock);
            $response->setContentDisposition("attachment", "clientes_".now()->format("Y-m-d_His").".xlsx");
            $response->headers->set("Content-Type", "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet");
            $response->headers->set("Cache-Control", "no-store, private");
            $response->headers->set("Referrer-Policy", "no-referrer");
            $response->setPrivate();
            $lock = null;
            return $response;
        }finally {
            $this->unlock($lock);
        }

    }

    /** Expired metadata is bounded by the retained-job quota; no scan of source customers. */
    public function prune(?string $preserve = null): int {

        $removed = 0;
        foreach(CustomerExport::query()->where("source_namespace", $this->namespace())->when($preserve !== null, fn(Builder $query) => $query->where("id", "!=", $preserve))
            ->where("expires_at", "<=", $this->now())->orderBy("expires_at")->limit($this->limit("prune_limit", 20, 1, 100))->get() as $job) {
            $this->expire($job);
            if($this->clean($job)) { $job->delete(); $removed++; }
        }
        foreach(CustomerExport::query()->where("source_namespace", $this->namespace())->whereIn("status", ["failed", "cancelled", "expired"])->where("reserved_bytes", ">", 0)
            ->limit($this->limit("prune_limit", 20, 1, 100))->get() as $job) $this->clean($job);
        foreach(CustomerExport::query()->where("source_namespace", $this->namespace())->where("status", "ready")->whereColumn("reserved_bytes", ">", "bytes")
            ->limit($this->limit("prune_limit", 20, 1, 100))->get() as $job) $this->compactReady($job);
        return $removed;

    }

    private function batch(CustomerExport $job, int $limit): array {

        if(CustomerDirectorySearch::hasSearch($job->filters)) {
            $boundary = $job->last_id === null ? null : ["name" => $job->last_name, "id" => $job->last_id];
            $records = CustomerDirectorySearch::fetch($job->filters, self::COLUMNS, $limit, $job->filters["sort_direction"], $boundary, (int) $job->snapshot_id);
        }else {
            $query = CustomerService::getFilteredListQuery($job->filters)->setEagerLoads([])->select(self::COLUMNS)->where("customers.id", "<=", $job->snapshot_id);
            if($job->last_id !== null) {
                $operator = $job->filters["sort_direction"] === "desc" ? "<" : ">";
                $query->where(fn(Builder $query) => $query->where("customers.name", $operator, $job->last_name)
                    ->orWhere(fn(Builder $query) => $query->where("customers.name", "=", $job->last_name)->where("customers.id", $operator, $job->last_id)));
            }
            $records = $query->limit($limit)->toBase()->get();
        }
        $types = IdentityDocumentType::query()->whereIn("id", $records->pluck("identity_document_type_id")->unique())->pluck("name", "id");
        $genders = array_column(Customer::getGenders(), "label", "code");
        $statuses = array_column(Customer::getStatuses(), "label", "code");
        $rows = [];
        foreach($records as $record) $rows[] = [$types[$record->identity_document_type_id] ?? "", $record->document_number, $record->name, $record->email, $record->phone_number,
            $genders[$record->gender] ?? "", $record->birthdate, $statuses[$record->status] ?? ""];
        $last = $records->last();
        return ["rows" => $rows, "last_name" => $last?->name ?? $job->last_name, "last_id" => $last?->id ?? $job->last_id];

    }

    private function authorizeFresh(User $actor): User {

        $fresh = User::query()->select(["id", "role_id", "status", "session_version"])->find($actor->id);
        abort_unless($fresh !== null && $fresh->status === "active" && (int) $fresh->session_version === (int) $actor->session_version, 403);
        RolePermissionService::clearRoleCache((int) $fresh->role_id);
        abort_unless(RolePermissionService::canAccessRoute($fresh, "customers.export.store", "POST"), 403, "No tienes permiso para exportar clientes.");
        return $fresh;

    }

    private function authorizeJobActor(CustomerExport $job): void {

        $actor = User::query()->select(["id", "role_id", "status", "session_version"])->find($job->actor_id);
        if($actor === null || $actor->status !== "active" || (int) $actor->session_version !== (int) $job->session_version) throw new RuntimeException("permissions_changed");
        $this->authorizeFresh($actor);

    }

    private function owned(User $actor, string $uuid): CustomerExport {

        $this->authorizeFresh($actor);
        abort_unless(Str::isUuid($uuid), 404);
        return CustomerExport::query()->whereKey(strtolower($uuid))->where("actor_id", $actor->id)->where("session_version", $actor->session_version)
            ->where("source_namespace", $this->namespace())->firstOrFail();

    }

    private function checkpoint(CustomerExport $job, string $lease, array $values): bool {

        if(isset($values["writer_state"])) $values["writer_state"] = json_encode($values["writer_state"], JSON_THROW_ON_ERROR);
        return CustomerExport::query()->whereKey($job->id)->where("lease_id", $lease)->whereIn("status", self::ACTIVE)->where("expires_at", ">", $this->now())
            ->update($values + ["updated_at" => $this->now()]) === 1;

    }

    private function filters(array $filters): array {

        return ["filter_by" => $filters["filter_by"] ?? "all", "word" => trim((string) ($filters["word"] ?? "")), "status" => $filters["status"] ?? null,
            "sort_by" => "name", "sort_direction" => ($filters["sort_direction"] ?? null) === "desc" ? "desc" : "asc"];

    }

    private function serialize(CustomerExport $job): array {

        $status = $this->expired($job) ? "expired" : $job->status;
        $messages = ["queued" => "Exportación en espera.", "processing" => "Preparando el Excel. Puedes seguir usando Clientes.", "finalizing" => "Finalizando el Excel. Puedes seguir usando Clientes.",
            "ready" => "Excel listo para descargar.", "cancelled" => "Exportación cancelada.", "expired" => "La exportación venció. Prepara un nuevo archivo.", "failed" => "No se pudo preparar el Excel. Vuelve a intentarlo."];
        if($job->failure_code === "size_limit") $messages["failed"] = "El archivo supera el espacio permitido. Acota los filtros y vuelve a exportar.";
        $base = "/customers/exports/".$job->id;
        return ["id" => $job->id, "status" => $status, "rows" => (int) $job->rows, "bytes" => (int) $job->bytes, "filters" => $job->filters,
            "expires_at" => CarbonImmutable::parse($job->expires_at, "UTC")->toJSON(), "message" => $messages[$status], "error_id" => $job->error_id,
            "download_url" => $status === "ready" ? $base."/download" : null, "status_url" => $base, "advance_url" => $base."/advance", "cancel_url" => $base];

    }

    private function expire(CustomerExport $job): void {

        if(!$this->expired($job)) return;
        CustomerExport::query()->whereKey($job->id)->update(["status" => "expired", "lease_id" => null, "lease_until" => null, "updated_at" => $this->now()]);
        $job->refresh();
        $this->clean($job);

    }

    private function expired(CustomerExport $job): bool { return CarbonImmutable::parse($job->expires_at, "UTC")->lessThanOrEqualTo($this->instant()); }
    private function instant(): CarbonImmutable { return CarbonImmutable::now("UTC"); }
    private function now(): string { return $this->instant()->format("Y-m-d H:i:s.u"); }
    private function namespace(): string { return hash("sha256", app(TenantContext::class)->cacheNamespace()); }
    private function rawLimit(): int { return $this->limit("max_raw_bytes", 4 * 1024 ** 3, 1024, 8 * 1024 ** 3); }
    private function limit(string $key, int $default, int $minimum, int $maximum): int { return max($minimum, min($maximum, (int) config("customer-exports.".$key, $default))); }

    private function root(): string {

        $root = rtrim((string) config("customer-exports.path", storage_path("app/private/customer-exports")), "/\\");
        if(is_link($root) || (!is_dir($root) && !mkdir($root, 0700, true))) throw new RuntimeException("storage_unavailable");
        return $root;

    }

    private function directory(CustomerExport $job, bool $create = true): string {

        if(!Str::isUuid($job->id) || !preg_match('/\A[a-f0-9]{64}\z/D', $job->source_namespace) || !hash_equals($this->namespace(), $job->source_namespace)) throw new RuntimeException("invalid_export_path");
        $parent = $this->root()."/".$job->source_namespace;
        $directory = $parent."/".$job->id;
        foreach([$parent, $directory] as $path) {
            if(is_link($path)) throw new RuntimeException("invalid_export_path");
            if($create && !is_dir($path) && !mkdir($path, 0700)) throw new RuntimeException("storage_unavailable");
        }
        return $directory;

    }

    private function lock(string $directory, int $mode, bool $create = true): mixed {

        if(!is_dir($directory)) return null;
        $path = $directory."/.lock";
        if(is_link($path) || (!$create && !is_file($path))) return null;
        $handle = fopen($path, $create ? "c+b" : "rb");
        if($handle === false) throw new RuntimeException("storage_unavailable");
        if(!flock($handle, $mode)) { fclose($handle); return null; }
        return $handle;

    }

    private function unlock(mixed $handle): void {

        if(is_resource($handle)) { flock($handle, LOCK_UN); fclose($handle); }

    }

    private function clean(CustomerExport $job): bool {

        $directory = $this->directory($job, false);
        if(!is_dir($directory)) { CustomerExport::query()->whereKey($job->id)->update(["reserved_bytes" => 0]); return true; }
        $lock = $this->lock($directory, LOCK_EX | LOCK_NB, false);
        if($lock === null) return false;
        try {
            StreamingXlsxWriter::cleanup($directory);
            CustomerExport::query()->whereKey($job->id)->update(["reserved_bytes" => 0]);
        }finally {
            $this->unlock($lock);
        }
        $lockPath = $directory."/.lock";
        if(is_file($lockPath) && !is_link($lockPath)) @unlink($lockPath);
        @rmdir($directory);
        return true;

    }

    private function compactReady(CustomerExport $job): void {

        if((int) $job->reserved_bytes <= (int) $job->bytes) return;
        $directory = $this->directory($job, false);
        $lock = $this->lock($directory, LOCK_EX | LOCK_NB, false);
        if($lock === null) return;
        try {
            $job->refresh();
            if($job->status !== "ready") return;
            StreamingXlsxWriter::removeWorksheets($directory);
            CustomerExport::query()->whereKey($job->id)->where("status", "ready")->update(["reserved_bytes" => $job->bytes]);
        }finally {
            $this->unlock($lock);
        }

    }

}
