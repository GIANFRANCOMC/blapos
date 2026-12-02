<?php

declare(strict_types=1);

namespace App\Services\Platform\HttpErrors;

use Carbon\{CarbonImmutable};
use Illuminate\Support\{Str};

/** Private resumable output. Only the database's ready state authorizes a download. */
final class HttpErrorCsvFile {

    /** @var array<int, resource> A stable lock outlives data-file rename and replacement. */
    private array $locks = [];

    public const HEADERS = ["Origen", "UUID", "Código HTTP", "Fecha UTC", "Fecha Lima", "Método", "Ruta", "Patrón", "Excepción", "Archivo", "Línea"];

    public function path(string $uuid, bool $ready = false): string {

        if(!Str::isUuid($uuid)) throw new HttpErrorExportFailure("invalid_artifact");

        return rtrim((string) config("http-error-exports.path"), "/\\").DIRECTORY_SEPARATOR.strtolower($uuid).($ready ? ".csv" : ".part");

    }

    /** @return resource|null Null means another bounded worker currently owns the file. */
    public function acquire(string $uuid) {

        $directory = dirname($this->path($uuid));

        if(!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) throw new HttpErrorExportFailure("storage_unavailable");

        $lock = @fopen($this->lockPath($uuid), "c+b");
        if($lock === false) throw new HttpErrorExportFailure("storage_unavailable");
        if(!flock($lock, LOCK_EX | LOCK_NB)) { fclose($lock); return null; }

        $path = is_file($this->path($uuid, true)) ? $this->path($uuid, true) : $this->path($uuid);

        $handle = @fopen($path, "c+b");
        if($handle === false) { flock($lock, LOCK_UN); fclose($lock); throw new HttpErrorExportFailure("storage_unavailable"); }
        $this->locks[(int) $handle] = $lock;

        return $handle;

    }

    public function recover($handle, int $offset): void {

        $size = fstat($handle)["size"] ?? -1;

        if($offset > $size || !ftruncate($handle, $offset) || fseek($handle, $offset) !== 0) {

            $this->close($handle);
            throw new HttpErrorExportFailure("artifact_incomplete");

        }

    }

    public function begin($handle): void {

        if(fwrite($handle, "\xEF\xBB\xBF") !== 3 || fputcsv($handle, self::HEADERS, ";", '"', "", "\r\n") === false) throw new HttpErrorExportFailure("storage_unavailable");

    }

    /** @return resource|null The ready artifact stays protected until the native response finishes. */
    public function acquireDownloadLock(string $uuid) {

        $lock = @fopen($this->lockPath($uuid), "rb");
        if($lock === false) return null;
        if(!flock($lock, LOCK_SH | LOCK_NB)) { fclose($lock); return null; }

        return $lock;

    }

    public static function releaseDownloadLock($lock): void {

        if(is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }

    }

    public function append($handle, array $records, ?string $tenantUuid, string $timezone, int $maxBytes): int {

        foreach($records as $record) {

            if(fputcsv($handle, $this->columns($record, $tenantUuid, $timezone), ";", '"', "", "\r\n") === false) throw new HttpErrorExportFailure("storage_unavailable");
            if(ftell($handle) > $maxBytes) throw new HttpErrorExportFailure("size_limit");

        }

        return $this->checkpoint($handle);

    }

    public function checkpoint($handle): int {

        if(!fflush($handle) || !fsync($handle)) throw new HttpErrorExportFailure("storage_unavailable");
        $offset = ftell($handle);
        if($offset === false) throw new HttpErrorExportFailure("storage_unavailable");

        return $offset;

    }

    public function publish(string $uuid, $handle): void {

        // After a crash between rename and database commit, the next lease recovers this same file.
        // Close the data stream for Windows while retaining the stable UUID lock until close().
        if(is_resource($handle)) fclose($handle);
        if(is_file($this->path($uuid, true))) return;

        for($attempt = 0; $attempt < 4; $attempt++) {

            if(@rename($this->path($uuid), $this->path($uuid, true))) return;
            if($attempt < 3) usleep(20_000 * ($attempt + 1));

        }

        throw new HttpErrorExportFailure("storage_unavailable");

    }

    public function close($handle): void {

        if($handle === null) return;
        $key = (int) $handle;
        if(is_resource($handle)) fclose($handle);
        if(isset($this->locks[$key])) {

            flock($this->locks[$key], LOCK_UN);
            fclose($this->locks[$key]);
            unset($this->locks[$key]);

        }

    }

    /** A writer with a live file lock is never unlinked by cancellation or pruning. */
    public function remove(string $uuid): bool {

        if(!is_dir(dirname($this->path($uuid)))) return true;
        $lock = @fopen($this->lockPath($uuid), "c+b");
        if($lock === false) return false;
        if(!flock($lock, LOCK_EX | LOCK_NB)) { fclose($lock); return false; }

        try {

            foreach([false, true] as $ready) {

                $path = $this->path($uuid, $ready);
                if(is_file($path) && !@unlink($path) && is_file($path)) return false;

            }

            return true;

        }finally {

            flock($lock, LOCK_UN);
            fclose($lock);

        }

    }

    public function lockPath(string $uuid): string {

        return dirname($this->path($uuid)).DIRECTORY_SEPARATOR.strtolower($uuid).".lock";

    }

    /** Caller has removed terminal metadata; this UUID can never be claimed again. */
    public function forgetLock(string $uuid): void {

        $path = $this->lockPath($uuid);
        if(!is_file($path)) return;
        $lock = @fopen($path, "r+b");
        if($lock === false) return;
        if(!flock($lock, LOCK_EX | LOCK_NB)) { fclose($lock); return; }
        flock($lock, LOCK_UN);
        fclose($lock);
        @unlink($path);

    }

    public function columns(array $record, ?string $tenantUuid, string $timezone): array {

        $date = CarbonImmutable::parse($record["occurred_at"], "UTC");

        return array_map([self::class, "safeCell"], [$tenantUuid ?? "central", $record["uuid"], $record["status"],
            $date->utc()->format("Y-m-d H:i:s.u")." UTC", $date->setTimezone($timezone)->format("Y-m-d H:i:s.u")." ".$timezone,
            $record["method"], $record["route_name"], $record["route_template"], $record["exception_class"], $record["source_file"], $record["source_line"]]);

    }

    public static function safeCell(mixed $value): string {

        $text = $value === null ? "" : (string) $value;
        // Spreadsheet formula triggers can be preceded by whitespace/control characters.
        return preg_match('/^[\p{Z}\p{C}\s]*[=+@\-\t\r\n]/u', $text) === 1 ? "'".$text : $text;

    }

}
