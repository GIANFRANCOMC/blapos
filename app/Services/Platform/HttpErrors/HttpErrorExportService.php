<?php

declare(strict_types=1);

namespace App\Services\Platform\HttpErrors;

use App\Models\System\Tenancy\{HttpErrorExport, PlatformUser};
use Carbon\{CarbonImmutable};
use Illuminate\Database\Eloquent\{Builder};
use Illuminate\Log\{LogManager, Logger};
use Illuminate\Support\{Str};
use Illuminate\Support\Facades\{Log};
use Symfony\Component\HttpFoundation\{BinaryFileResponse};
use Throwable;

/** Durable, bounded preparation; HTTP never accumulates the complete dataset or CSV. */
final class HttpErrorExportService {

    private const ACTIVE = ["queued", "processing"];

    public function __construct(private readonly HttpErrorQueryService $queries, private readonly HttpErrorCsvFile $files) {
    }

    public function create(PlatformUser $actor, array $filters, ?string $tenantUuid = null): array {

        $this->authorizeFresh($actor);
        $existing = $this->activeFor($actor)->first();
        if($existing !== null) return ["data" => $this->serialize($existing), "duplicate" => true];

        $source = $this->queries->exportSnapshot($actor, $filters, $tenantUuid);
        $connection = (new HttpErrorExport)->getConnection();
        // A short per-database advisory lock serializes the global disk-work quota, not source reads.
        $lock = "http_error_exports_".substr(hash("sha256", (string) $connection->getDatabaseName()), 0, 24);
        $acquired = (int) ($connection->selectOne("SELECT GET_LOCK(?,1) AS acquired", [$lock], false)->acquired ?? 0) === 1;
        abort_unless($acquired, 429, "Hay varias exportaciones en preparación. Inténtalo en unos segundos.");

        try {

            return $connection->transaction(function() use ($actor, $filters, $source): array {

                $this->authorizeFresh($actor);
                $existing = $this->activeFor($actor)->first();
                if($existing !== null) return ["data" => $this->serialize($existing), "duplicate" => true];
                $active = HttpErrorExport::query()->whereIn("status", self::ACTIVE)->where("expires_at", ">", $this->now())->count();
                abort_if($active >= $this->limit("max_active", 8, 1, 32), 429, "Hay varias exportaciones en preparación. Inténtalo en unos segundos.");
                $budget = HttpErrorExport::query()->selectRaw("COUNT(*) AS jobs,COALESCE(SUM(reserved_bytes),0) AS reserved")->first();
                $byteLimit = $this->limit("max_bytes", 512 * 1024 * 1024, 1024, 2 * 1024 * 1024 * 1024);
                abort_if((int) $budget->jobs >= $this->limit("max_retained", 64, 1, 256)
                    || (int) $budget->reserved + $byteLimit > $this->limit("max_total_bytes", 2 * 1024 * 1024 * 1024, 1024, 8 * 1024 * 1024 * 1024),
                    429, "El espacio temporal de exportaciones está ocupado. Inténtalo más tarde.");
                $now = CarbonImmutable::now("UTC");
                $applied = ["uuid" => $source["filters"]["uuid"], "code" => $source["filters"]["code"],
                    "date_from" => $filters["date_from"] ?? null, "date_to" => $filters["date_to"] ?? null];
                if(isset($source["filters"]["sort_direction"])) $applied["sort_direction"] = $source["filters"]["sort_direction"];
                $job = HttpErrorExport::query()->create([
                    "id" => (string) Str::uuid(), "actor_id" => $actor->getKey(), "session_version" => $actor->session_version,
                    "tenant_uuid" => $source["context"]["id"], "context" => $source["context"], "filters" => ["query" => $source["filters"], "applied" => $applied],
                    "source_fingerprint" => $source["source_fingerprint"], "snapshot_id" => $source["snapshot"], "status" => "queued",
                    "byte_limit" => $byteLimit, "reserved_bytes" => $byteLimit,
                    "created_at" => $now->format("Y-m-d H:i:s.u"), "updated_at" => $now->format("Y-m-d H:i:s.u"),
                    "expires_at" => $now->addHours($this->limit("lifetime_hours", 24, 1, 48))->format("Y-m-d H:i:s.u"),
                ]);

                return ["data" => $this->serialize($job->refresh()), "duplicate" => false];

            });

        }finally {

            $connection->selectOne("SELECT RELEASE_LOCK(?) AS released", [$lock], false);

        }

    }

    public function status(PlatformUser $actor, string $uuid): array {

        return ["data" => $this->serialize($this->owned($actor, $uuid))];

    }

    public function advance(PlatformUser $actor, string $uuid): array {

        $job = $this->owned($actor, $uuid);
        $this->run($job);

        return ["data" => $this->serialize($this->owned($actor, $uuid))];

    }

    public function cancel(PlatformUser $actor, string $uuid): array {

        $job = $this->owned($actor, $uuid);
        HttpErrorExport::query()->whereKey($job->id)->whereIn("status", self::ACTIVE)->update([
            "status" => "cancelled", "lease_id" => null, "lease_until" => null, "updated_at" => $this->now(),
        ]);
        $job->refresh();
        if($job->status === "cancelled") $this->cleanTerminal($job);

        return ["data" => $this->serialize($job)];

    }

    public function download(PlatformUser $actor, string $uuid): BinaryFileResponse {

        $job = $this->owned($actor, $uuid);
        abort_if($this->expired($job), 410, "La exportación venció. Prepara un nuevo archivo.");
        abort_unless($job->status === "ready", 409, "El archivo todavía no está listo para descargar.");
        abort_unless(is_file($this->files->lockPath($job->id)), 410, "El archivo ya no está disponible. Prepara una nueva exportación.");
        $lock = $this->files->acquireDownloadLock($job->id);
        abort_if($lock === null, 409, "El archivo se está finalizando. Vuelve a descargarlo.");

        try {

            // Recheck after taking the shared lock: expiration may have raced with the initial lookup.
            $job = $this->owned($actor, $uuid);
            abort_if($this->expired($job), 410, "La exportación venció. Prepara un nuevo archivo.");
            abort_unless($job->status === "ready", 409, "El archivo todavía no está listo para descargar.");
            $path = $this->files->path($job->id, true);
            clearstatcache(true, $path);
            abort_unless(is_file($path) && filesize($path) === (int) $job->byte_offset, 410, "El archivo ya no está disponible. Prepara una nueva exportación.");
            $response = new HttpErrorCsvDownloadResponse($path, $lock);
            $response->setContentDisposition("attachment", "http-errors-".$job->id.".csv");
            $response->setPrivate();
            $response->headers->set("Cache-Control", "no-store, private");
            $response->headers->set("Referrer-Policy", "no-referrer");
            $lock = null; // Ownership passes to the response through the end of sendContent().

            return $response;

        }finally {

            HttpErrorCsvFile::releaseDownloadLock($lock);

        }

    }

    /** Scheduler fallback: each pass and candidate list are bounded; no synchronous queue required. */
    public function drain(): int {

        $deadline = hrtime(true) + $this->limit("scheduler_seconds", 20, 1, 30) * 1_000_000_000;
        $processed = 0;

        do {

            $jobs = HttpErrorExport::query()->whereIn("status", self::ACTIVE)->where("expires_at", ">", $this->now())
                ->where(fn(Builder $query) => $query->whereNull("lease_until")->orWhere("lease_until", "<", $this->now()))
                ->orderBy("updated_at")->orderBy("id")->limit($this->limit("max_active", 8, 1, 32))->get();
            if($jobs->isEmpty()) break;

            $round = 0;
            foreach($jobs as $job) {

                if(hrtime(true) >= $deadline) break;
                if($this->run($job)) { $processed++; $round++; }

            }

            // Do not spin on leases/file locks held by a different process.
            if($round === 0) break;

        }while(hrtime(true) < $deadline);

        return $processed;

    }

    public function prune(): int {

        $jobs = HttpErrorExport::query()->where("expires_at", "<=", $this->now())->orderBy("expires_at")->orderBy("id")
            ->limit($this->limit("prune_limit", 100, 1, 500))->get();
        $removed = 0;

        foreach($jobs as $job) {

            // Setting terminal state first invalidates every in-flight checkpoint/ready transition.
            HttpErrorExport::query()->whereKey($job->id)->update(["status" => "expired", "lease_id" => null, "lease_until" => null, "updated_at" => $this->now()]);
            if($this->files->remove($job->id)) { $job->delete(); $this->files->forgetLock($job->id); $removed++; }

        }

        // Failed/cancelled outputs are private and useless; reclaim them before their metadata expires.
        foreach(HttpErrorExport::query()->whereIn("status", ["failed", "cancelled"])->where("reserved_bytes", ">", 0)
            ->limit($this->limit("prune_limit", 100, 1, 500))->get() as $job) $this->cleanTerminal($job);

        return $removed;

    }

    private function run(HttpErrorExport $candidate): bool {

        if(!in_array($candidate->status, self::ACTIVE, true) || $this->expired($candidate)) return false;
        $handle = null;
        $lease = (string) Str::uuid();
        $claimed = false;

        try {

            // Consistent order: file lock first, then a short conditional database lease, never vice versa.
            $handle = $this->files->acquire($candidate->id);
            if($handle === null) return false;
            $claimed = HttpErrorExport::query()->whereKey($candidate->id)->whereIn("status", self::ACTIVE)->where("expires_at", ">", $this->now())
                ->where(fn(Builder $query) => $query->whereNull("lease_until")->orWhere("lease_until", "<", $this->now()))
                ->update(["status" => "processing", "lease_id" => $lease,
                    "lease_until" => CarbonImmutable::now("UTC")->addSeconds($this->limit("lease_seconds", 30, 15, 120))->format("Y-m-d H:i:s.u"), "updated_at" => $this->now()]) === 1;
            if(!$claimed) return false;
            $job = $candidate->refresh();
            $this->files->recover($handle, (int) $job->byte_offset);
            $actor = $this->jobActor($job);
            if((int) $job->byte_offset === 0) {

                $this->files->begin($handle);
                $offset = $this->files->checkpoint($handle);
                if(!$this->checkpoint($job, $lease, ["byte_offset" => $offset])) return true;
                $job->byte_offset = $offset;

            }

            $deadline = hrtime(true) + $this->limit("advance_milliseconds", 1000, 1, 2000) * 1_000_000;
            $chunk = $this->limit("chunk_size", 500, 1, 1000);

            do {

                $actor = $this->jobActor($job);
                if(!$this->holds($job, $lease)) return true;
                $position = $job->last_id === null ? null : ["occurred_at" => $job->last_occurred_at, "id" => (string) $job->last_id];
                $batch = $this->queries->exportBatch($actor, $job->filters["query"], $job->tenant_uuid, (string) $job->snapshot_id, $position, $chunk, $job->source_fingerprint);
                $offset = $this->files->append($handle, $batch["data"], $job->tenant_uuid, $job->filters["query"]["timezone"], (int) $job->byte_limit);
                $values = ["rows" => (int) $job->rows + count($batch["data"]), "byte_offset" => $offset,
                    "last_id" => $batch["position"]["id"] ?? null, "last_occurred_at" => $batch["position"]["occurred_at"] ?? null];
                $this->jobActor($job);
                if(!$this->checkpoint($job, $lease, $values)) return true;
                $job->forceFill($values);

                if(count($batch["data"]) < $chunk) {

                    if(!$this->holds($job, $lease)) return true;
                    $this->files->publish($job->id, $handle);
                    $this->jobActor($job);
                    $this->checkpoint($job, $lease, ["status" => "ready", "reserved_bytes" => (int) $job->byte_offset, "lease_id" => null, "lease_until" => null]);

                    return true;

                }

            }while(hrtime(true) < $deadline);

            return true;

        }catch(Throwable $failure) {

            if($claimed) $this->fail($candidate, $lease, $failure);
            else if($failure instanceof HttpErrorExportFailure) $this->failUnclaimed($candidate, $failure);
            else throw $failure;

            return true;

        }finally {

            $this->files->close($handle);
            if($claimed) HttpErrorExport::query()->whereKey($candidate->id)->where("lease_id", $lease)->whereIn("status", self::ACTIVE)
                ->update(["lease_id" => null, "lease_until" => null, "updated_at" => $this->now()]);
            $current = HttpErrorExport::query()->find($candidate->id);
            if($current !== null && in_array($current->status, ["failed", "cancelled", "expired"], true)) $this->cleanTerminal($current);
            if($current === null && $this->files->remove($candidate->id)) $this->files->forgetLock($candidate->id);

        }

    }

    private function cleanTerminal(HttpErrorExport $job): void {

        if($this->files->remove($job->id)) HttpErrorExport::query()->whereKey($job->id)->whereIn("status", ["failed", "cancelled", "expired"])->update(["reserved_bytes" => 0]);

    }

    private function checkpoint(HttpErrorExport $job, string $lease, array $values): bool {

        return $this->leaseQuery($job, $lease)->update($values + ["updated_at" => $this->now()]) === 1;

    }

    private function holds(HttpErrorExport $job, string $lease): bool {

        return $this->leaseQuery($job, $lease)->exists();

    }

    private function leaseQuery(HttpErrorExport $job, string $lease): Builder {

        return HttpErrorExport::query()->whereKey($job->id)->where("lease_id", $lease)->where("status", "processing")
            ->where("lease_until", ">", $this->now())->where("expires_at", ">", $this->now());

    }

    private function fail(HttpErrorExport $job, string $lease, Throwable $failure): void {

        $values = $this->failure($failure);
        if($this->leaseQuery($job, $lease)->update($values + ["status" => "failed", "lease_id" => null, "lease_until" => null, "updated_at" => $this->now()]) === 1) $this->logFailure($job, $values);

    }

    private function failUnclaimed(HttpErrorExport $job, Throwable $failure): void {

        $values = $this->failure($failure);
        if(HttpErrorExport::query()->whereKey($job->id)->whereIn("status", self::ACTIVE)->whereNull("lease_id")
            ->update($values + ["status" => "failed", "updated_at" => $this->now()]) === 1) $this->logFailure($job, $values);

    }

    private function failure(Throwable $failure): array {

        $allowed = ["source_changed", "storage_unavailable", "artifact_incomplete", "size_limit", "permissions_changed"];
        $code = $failure instanceof HttpErrorQueryUnavailable ? "source_unavailable"
            : ($failure instanceof HttpErrorExportFailure && in_array($failure->getMessage(), $allowed, true) ? $failure->getMessage() : "preparation_failed");

        return ["failure_code" => $code, "error_id" => (string) Str::uuid()];

    }

    private function logFailure(HttpErrorExport $job, array $values): void {

        // No exception objects/messages, source configuration, request payloads or SQL in this record.
        try {

            $logger = Log::getFacadeRoot();
            $logger = $logger instanceof LogManager ? $logger->driver() : $logger;
            $logger = $logger instanceof Logger ? $logger->getLogger() : $logger;
            $logger->warning("http_error_export_failed", ["export_id" => $job->id, "error_id" => $values["error_id"], "reason" => $values["failure_code"]]);

        }catch(Throwable $ignored) {

            // The durable task still retains its safe failure UUID when the logging device is unavailable.

        }

    }

    private function owned(PlatformUser $actor, string $uuid): HttpErrorExport {

        $this->authorizeFresh($actor);
        abort_unless(Str::isUuid($uuid), 404);

        return HttpErrorExport::query()->whereKey(strtolower($uuid))->where("actor_id", $actor->getKey())->where("session_version", $actor->session_version)->firstOrFail();

    }

    private function activeFor(PlatformUser $actor): Builder {

        return HttpErrorExport::query()->where("actor_id", $actor->getKey())->where("session_version", $actor->session_version)
            ->whereIn("status", self::ACTIVE)->where("expires_at", ">", $this->now())->orderBy("created_at");

    }

    private function authorizeFresh(PlatformUser $actor): void {

        abort_unless($actor->status === "active" && (int) $actor->session_version > 0 && PlatformUser::query()->whereKey($actor->getKey())
            ->where("status", "active")->where("session_version", $actor->session_version)->exists(), 403);

    }

    private function jobActor(HttpErrorExport $job): PlatformUser {

        $actor = PlatformUser::query()->select(["id", "status", "session_version"])->whereKey($job->actor_id)->where("status", "active")
            ->where("session_version", $job->session_version)->first();
        if($actor === null) throw new HttpErrorExportFailure("permissions_changed");

        return $actor;

    }

    private function serialize(HttpErrorExport $job): array {

        $status = $this->expired($job) ? "expired" : $job->status;
        $messages = ["queued" => "Exportación en espera.", "processing" => "Preparando el archivo. Puedes seguir usando Platform.",
            "ready" => "Archivo listo para descargar.", "cancelled" => "Exportación cancelada.", "expired" => "La exportación venció. Prepara un nuevo archivo.",
            "failed" => "No fue posible preparar el archivo. Vuelve a intentarlo."];
        if($status === "failed" && $job->failure_code === "size_limit") $messages["failed"] = "El archivo supera el tamaño permitido. Acota los filtros y vuelve a exportar.";
        if($status === "failed" && $job->failure_code === "source_changed") $messages["failed"] = "El origen cambió durante la preparación. Inicia una nueva exportación.";

        $downloadRoute = "platform.api.httpErrors.exports.download";
        if(request()->route()?->getAction("legacy_canonical_name")) $downloadRoute = "legacy.".$downloadRoute;

        return ["id" => $job->id, "status" => $status, "rows" => (int) $job->rows, "bytes" => (int) $job->byte_offset,
            "expires_at" => CarbonImmutable::parse($job->expires_at, "UTC")->toJSON(), "context" => $job->context,
            "filters" => $job->filters["applied"],
            "download_url" => $status === "ready" ? route($downloadRoute, ["uuid" => $job->id], false) : null,
            "message" => $messages[$status] ?? $messages["failed"], "failure_code" => $job->failure_code, "error_id" => $job->error_id];

    }

    private function expired(HttpErrorExport $job): bool {

        return CarbonImmutable::parse($job->expires_at, "UTC")->lessThanOrEqualTo(CarbonImmutable::now("UTC"));

    }

    private function now(): string {

        return CarbonImmutable::now("UTC")->format("Y-m-d H:i:s.u");

    }

    private function limit(string $key, int $default, int $minimum, int $maximum): int {

        return max($minimum, min($maximum, (int) config("http-error-exports.".$key, $default)));

    }

}
