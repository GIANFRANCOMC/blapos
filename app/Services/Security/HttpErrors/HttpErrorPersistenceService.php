<?php

declare(strict_types=1);

namespace App\Services\Security\HttpErrors;

use App\Services\Security\{ErrorReferenceService};
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\{Request};
use Illuminate\Routing\{Route};
use Symfony\Component\HttpFoundation\{Response};
use Throwable;

final class HttpErrorPersistenceService {

    public function __construct(private readonly HttpErrorSpool $spool, private readonly HttpErrorDatabaseWriter $writer) {

    }

    /** No SQL, queue dispatch or tenant lookup occurs on the HTTP path. */
    public function capture(Request $request, Response $response): void {

        try {

            if($response->getStatusCode() < 400 || $response->getStatusCode() > 599) return;

            $references = app(ErrorReferenceService::class);
            $references->attach($request, $response);
            $references->log($request, $response->getStatusCode());
            $reference = $references->reference($request);

            if($reference->captured || !config("error-persistence.enabled", true)) return;

            $reference->captured = true;
            $destination = $request->attributes->get(HttpErrorDestination::ATTRIBUTE);
            $destination = $destination instanceof HttpErrorDestination ? $destination : HttpErrorDestination::central();
            $route = $request->route();
            $context = $reference->exceptionContext ?? [];
            $record = [
                "uuid" => $reference->id,
                "occurred_at" => (new DateTimeImmutable("now", new DateTimeZone("UTC")))->format("Y-m-d H:i:s.u"),
                "status" => $response->getStatusCode(),
                "method" => $this->bounded($request->method(), 16),
                "route_name" => $route instanceof Route ? $this->bounded($route->getName(), 160) : null,
                "route_template" => $route instanceof Route ? $this->bounded($route->uri(), 255) : null,
                "exception_class" => $this->bounded($context["exception_class"] ?? null, 191),
                "source_file" => $this->bounded($context["file"] ?? null, 255),
                "source_line" => isset($context["line"]) ? max(0, min(4294967295, (int) $context["line"])) : null,
            ];

            $this->spool->append(["destination" => $destination->toArray(), "record" => $record]);

        }catch(Throwable $failure) {

            HttpErrorSpool::alarm("capture_failed");

        }

    }

    public function drain(): array {

        if(!config("error-persistence.enabled", true)) return ["delivered" => 0, "failed" => 0, "invalid" => 0, "segments" => 0, "io_failed" => 0];

        $cooldowns = [];

        return $this->spool->consume(function(array $destination, array $records) use (&$cooldowns): void {

            $key = ($destination["type"] ?? "").":".($destination["tenant_uuid"] ?? "");

            if(($cooldowns[$key] ?? 0) > microtime(true)) throw new \RuntimeException("error_destination_cooling_down");

            try {

                $this->writer->write($destination, $records);

            }catch(Throwable $failure) {

                $cooldowns[$key] = microtime(true) + max(1, (int) config("error-persistence.cooldown_seconds", 30));
                HttpErrorSpool::alarm("delivery_failed");

                throw $failure;

            }

        });

    }

    public function prune(): array {

        $result = ["deleted" => 0, "failed" => 0, "destinations" => 0, "backlog_possible" => 0];

        if(!config("error-persistence.enabled", true)) return $result;

        $deadline = microtime(true) + max(1, (int) config("error-persistence.drain_seconds", 10));
        $lock = null;

        try {

            $directory = $this->spool->path();

            if(!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) throw new \RuntimeException("retention_directory_unavailable");

            $lock = @fopen($directory."/retention.lock", "c+b");

            if($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) return $result;

            $cursor = is_file($directory."/retention.cursor") ? (int) file_get_contents($directory."/retention.cursor") : -1;
            $completedRound = true;
            $limit = max(1, min(10000, (int) config("error-persistence.retention_batch_size", 1000)));
            $batches = max(1, min(100, (int) config("error-persistence.retention_batches_per_destination", 10)));

            foreach($this->writer->destinations($cursor) as $destination) {

                if(microtime(true) >= $deadline) {

                    $completedRound = false;

                    break;

                }

                try {

                    $deleted = 0;

                    for($batch = 0; $batch < $batches && microtime(true) < $deadline; $batch++) {

                        $deleted = $this->writer->prune($destination, (int) config("error-persistence.retention_days", 30), $limit);
                        $result["deleted"] += $deleted;

                        if($deleted < $limit) break;

                    }

                    if($deleted === $limit) $result["backlog_possible"]++;

                    $result["destinations"]++;

                }catch(Throwable $failure) {

                    $result["failed"]++;

                }

                // Advance after failures too: a slow prefix cannot indefinitely starve later tenants.
                $this->spool->checkpoint("retention.cursor", (string) ($destination["registry_id"] ?? 0));

            }

            if($completedRound) $this->spool->checkpoint("retention.cursor", "-1");

        }catch(Throwable $failure) {

            $result["failed"]++;
            HttpErrorSpool::alarm("retention_failed");

        }finally {

            if(is_resource($lock)) {

                flock($lock, LOCK_UN);
                fclose($lock);

            }

        }

        if($result["failed"] > 0) HttpErrorSpool::alarm("retention_destination_failed");

        return $result;

    }

    private function bounded(?string $value, int $maximum): ?string {

        return $value === null ? null : mb_substr(mb_convert_encoding($value, "UTF-8", "UTF-8"), 0, $maximum);

    }

}
