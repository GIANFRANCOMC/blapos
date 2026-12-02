<?php

declare(strict_types=1);

namespace App\Services\Security\HttpErrors;

use Closure;
use RuntimeException;
use Throwable;

/** Fixed slots bound disk usage. Records are checksummed; acknowledgements follow SQL commits. */
class HttpErrorSpool {

    /** NUL and FF cannot occur literally in the UTF-8 JSON produced by json_encode. */
    private const MAGIC = "\0BHE\xFF\r\n\0";

    private static int $lastAlarm = 0;

    public function append(array $event): bool {

        try {

            $json = json_encode($event, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            $length = strlen($json);

            if($length > $this->recordBytes()) throw new RuntimeException("record_too_large");

            $frame = self::MAGIC.pack("N", $length).hash("crc32b", $json, true).$json;
            $slots = $this->slots();
            $start = random_int(0, count($slots) - 1);

            foreach(array_merge(array_slice($slots, $start), array_slice($slots, 0, $start)) as $slot) {

                $lock = $this->lock($slot);

                if($lock === null) continue;

                try {

                    if(is_file($slot.".processing")) continue;

                    $stream = @fopen($slot.".open", "c+b");

                    if($stream === false) continue;

                    try {

                        fseek($stream, 0, SEEK_END);
                        $offset = ftell($stream);

                        if($offset === false || $offset + strlen($frame) > $this->segmentBytes()) continue;

                        try {

                            $this->writeAll($stream, $frame);

                            if(!fsync($stream)) throw new RuntimeException("spool_sync_failed");

                        }catch(Throwable $failure) {

                            // An incomplete frame must not poison otherwise valid records in this slot.
                            @ftruncate($stream, $offset);
                            @fsync($stream);

                            throw $failure;

                        }

                        return true;

                    }finally {

                        fclose($stream);

                    }

                }finally {

                    flock($lock, LOCK_UN);
                    fclose($lock);

                }

            }

            self::alarm("spool_capacity_or_lock");

        }catch(Throwable $failure) {

            self::alarm("spool_write_failed");

        }

        return false;

    }

    /** The callback returns only after committing its independent SQL transaction. */
    public function consume(Closure $deliver): array {

        $result = ["delivered" => 0, "failed" => 0, "invalid" => 0, "segments" => 0, "io_failed" => 0];
        $deadline = microtime(true) + max(1, (int) config("error-persistence.drain_seconds", 10));
        $runLock = null;

        try {

            $this->directory();
            $runLock = @fopen($this->path()."/drain.lock", "c+b");

            if($runLock === false) {

                $result["io_failed"]++;
                self::alarm("spool_io_failed");

                return $result;

            }

            if(!flock($runLock, LOCK_EX | LOCK_NB)) return $result;

            $slots = $this->slots();
            $residualPath = $this->path()."/compact.retry.tmp";
            $failuresPath = $this->path()."/compact.failed.tmp";
            // Two global drafts under drain.lock bound even crash leftovers, independently of slot count.
            @unlink($residualPath);
            @unlink($failuresPath);

            $cursor = is_file($this->path()."/drain.cursor") ? (int) file_get_contents($this->path()."/drain.cursor") : 0;
            $cursor = max(0, $cursor) % count($slots);
            $orderedSlots = array_merge(array_slice($slots, $cursor), array_slice($slots, 0, $cursor));

            foreach($orderedSlots as $slot) {

                if(microtime(true) >= $deadline) break;

                clearstatcache(true, $slot.".open");

                $lock = $this->lock($slot);

                if($lock === null) continue;

                try {

                    if(!is_file($slot.".processing") && is_file($slot.".open") && filesize($slot.".open") > 0) {

                        if(!$this->replaceFile($slot.".open", $slot.".processing")) {

                            $result["io_failed"]++;

                            continue;

                        }

                    }

                }finally {

                    flock($lock, LOCK_UN);
                    fclose($lock);

                }

                if(!is_file($slot.".processing")) continue;

                $stream = @fopen($slot.".processing", "rb");

                if($stream === false) {

                    $result["io_failed"]++;

                    continue;

                }

                $result["segments"]++;

                $this->checkpoint("drain.cursor", (string) ((array_search($slot, $slots, true) + 1) % count($slots)));
                $residual = @fopen($residualPath, "wb");
                $failures = @fopen($failuresPath, "w+b");

                if($residual === false || $failures === false) {

                    $result["io_failed"]++;
                    fclose($stream);

                    if(is_resource($residual)) fclose($residual);

                    if(is_resource($failures)) fclose($failures);

                    continue;

                }

                $valid = false;

                $residualBytes = null;

                try {

                    while(!feof($stream) && microtime(true) < $deadline) {

                        $groups = [];
                        $limit = max(1, min(1000, (int) config("error-persistence.batch_size", 250)));

                        for($index = 0; $index < $limit; $index++) {

                            $event = $this->read($stream, $result["invalid"], $deadline);

                            if($event === null) break;

                            $key = json_encode($event["destination"], JSON_THROW_ON_ERROR);
                            $groups[$key]["destination"] = $event["destination"];
                            $groups[$key]["records"][] = $event["record"];

                        }

                        if($groups === []) break;

                        foreach($groups as $group) {

                            if(microtime(true) >= $deadline) {

                                foreach($group["records"] as $record) $this->writeAll($residual, $this->frame(["destination" => $group["destination"], "record" => $record]));

                                continue;

                            }

                            try {

                                $deliver($group["destination"], $group["records"]);
                                $result["delivered"] += count($group["records"]);

                            }catch(Throwable $failure) {

                                $result["failed"] += count($group["records"]);

                                foreach($group["records"] as $record) $this->writeAll($failures, $this->frame(["destination" => $group["destination"], "record" => $record]));

                            }

                        }

                    }

                    // Preserve the unvisited tail without growing RAM; budget expiry never drops an event.

                    while(!feof($stream)) {

                        $tail = fread($stream, 65536);

                        if($tail === false) throw new RuntimeException("spool_read_failed");

                        $this->writeAll($residual, $tail);

                    }

                    // Unvisited work goes first next time; many slow destinations cannot monopolize the prefix.
                    rewind($failures);

                    while(!feof($failures)) {

                        $tail = fread($failures, 65536);

                        if($tail === false) throw new RuntimeException("spool_read_failed");

                        $this->writeAll($residual, $tail);

                    }

                    if(!fsync($residual)) throw new RuntimeException("residual_sync_failed");

                    $residualBytes = ftell($residual);
                    $valid = true;

                }catch(Throwable $failure) {

                    $result["io_failed"]++;
                    self::alarm("spool_io_failed");

                }finally {

                    fclose($stream);
                    fclose($residual);
                    fclose($failures);
                    @unlink($failuresPath);

                }

                if($valid) {

                    $lock = $this->lock($slot);

                    if($lock !== null) {

                        // The original remains until this atomic replacement. COMMIT+crash replays UUIDs.
                        // Reopen only failed records: a down tenant cannot strand healthy records behind it.
                        if($this->replaceFile($residualPath, $slot.".processing")) {

                            if($residualBytes === 0) {

                                if(!@unlink($slot.".processing")) $result["io_failed"]++;

                            }else {

                                if(!$this->replaceFile($slot.".processing", $slot.".open")) $result["io_failed"]++;

                            }

                        }else {

                            $result["io_failed"]++;

                        }

                        flock($lock, LOCK_UN);
                        fclose($lock);

                    }

                }

                // Failed/no-lock replacement has no acknowledgement; keep the original and discard its draft.
                @unlink($residualPath);

            }

        }catch(Throwable $failure) {

            $result["io_failed"]++;
            self::alarm("spool_drain_failed");

        }finally {

            if(is_resource($runLock)) {

                flock($runLock, LOCK_UN);
                fclose($runLock);

            }

        }

        if($result["io_failed"] > 0) self::alarm("spool_io_failed");

        if($result["invalid"] > 0) self::alarm("spool_invalid_fragment");

        return $result;

    }

    public function path(): string {

        return rtrim((string) config("error-persistence.spool_path", storage_path("app/private/http-errors")), "/\\");

    }

    public function checkpoint(string $name, string $value): void {

        if(!in_array($name, ["drain.cursor", "retention.cursor"], true)) throw new RuntimeException("invalid_checkpoint");

        $this->directory();
        $stream = @fopen($this->path()."/".$name.".tmp", "wb");

        if($stream === false) throw new RuntimeException("checkpoint_unavailable");

        try {

            $this->writeAll($stream, $value);

            if(!fsync($stream)) throw new RuntimeException("checkpoint_sync_failed");

        }finally {

            fclose($stream);

        }

        if(!$this->replaceFile($this->path()."/".$name.".tmp", $this->path()."/".$name)) throw new RuntimeException("checkpoint_replace_failed");

    }

    /** Background-only replacement. Never unlink the destination: a failed move must preserve its prior state. */
    protected function replaceFile(string $source, string $destination): bool {

        for($attempt = 0; $attempt < 5; $attempt++) {

            if($this->renameFile($source, $destination)) {

                clearstatcache(true, $source);
                clearstatcache(true, $destination);

                return true;

            }

            if($attempt < 4) usleep(5000 * (1 << $attempt));

        }

        return false;

    }

    /** Separate native operation permits deterministic recovery tests without replacing journal/SQL logic. */
    protected function renameFile(string $source, string $destination): bool {

        return @rename($source, $destination);

    }

    public static function alarm(string $reason): void {

        if(time() - self::$lastAlarm < 60) return;

        self::$lastAlarm = time();
        // Deliberately bypass Laravel/Handler: persistence failures must never recursively persist themselves.
        @error_log("blapos_http_error_persistence ".$reason);

    }

    private function directory(): void {

        if(!is_dir($this->path()) && !@mkdir($this->path(), 0700, true) && !is_dir($this->path())) throw new RuntimeException("spool_unavailable");

    }

    private function slots(): array {

        $this->directory();
        $slots = [];

        for($shard = 0; $shard < max(1, min(64, (int) config("error-persistence.shards", 8))); $shard++) {

            for($segment = 0; $segment < max(1, min(16, (int) config("error-persistence.segments_per_shard", 4))); $segment++) {

                $slots[] = $this->path().sprintf("/shard-%02d-slot-%02d", $shard, $segment);

            }

        }

        return $slots;

    }

    private function lock(string $slot) {

        $stream = @fopen($slot.".lock", "c+b");

        if($stream === false) return null;

        if(!flock($stream, LOCK_EX | LOCK_NB)) {

            fclose($stream);

            return null;

        }

        return $stream;

    }

    private function segmentBytes(): int {

        return max(1024, min(16777216, (int) config("error-persistence.segment_bytes", 16777216)));

    }

    private function recordBytes(): int {

        return max(256, min(16384, (int) config("error-persistence.record_bytes", 4096)));

    }

    private function read($stream, int &$invalid, float $deadline): ?array {

        while(microtime(true) < $deadline) {

            $start = ftell($stream);
            $header = fread($stream, 16);

            if($header === false || $start === false) throw new RuntimeException("spool_read_failed");

            if($header === "" && feof($stream)) return null;

            if(strlen($header) === 16 && substr($header, 0, 8) === self::MAGIC) {

                $length = unpack("Nlength", substr($header, 8, 4))["length"];

                if($length > 0 && $length <= $this->recordBytes()) {

                    $payload = fread($stream, $length);

                    if($payload === false) throw new RuntimeException("spool_read_failed");

                    if(strlen($payload) === $length && hash_equals(substr($header, 12, 4), hash("crc32b", $payload, true))) {

                        try {

                            $event = json_decode($payload, true, 16, JSON_THROW_ON_ERROR);

                            if(is_array($event) && is_array($event["destination"] ?? null) && is_array($event["record"] ?? null)) return $event;

                        }catch(\JsonException $failure) {

                            // Damaged content is observable; it must not strand complete frames after it.

                        }

                    }

                }

            }

            $invalid++;

            // A killed producer can leave a partial frame before a later complete append. The original
            // claimed length may have consumed that later marker, so search from the failed start + 1.

            if(!$this->seekNextFrame($stream, $start + 1, $deadline)) return null;

        }

        return null;

    }

    private function seekNextFrame($stream, int $offset, float $deadline): bool {

        if(fseek($stream, $offset) !== 0) throw new RuntimeException("spool_seek_failed");

        while(microtime(true) < $deadline) {

            $start = ftell($stream);
            $chunk = fread($stream, 65536);

            if($chunk === false || $start === false) throw new RuntimeException("spool_read_failed");

            $position = strpos($chunk, self::MAGIC);

            if($position !== false) {

                if(fseek($stream, $start + $position) !== 0) throw new RuntimeException("spool_seek_failed");

                return true;

            }

            if(strlen($chunk) < 8 || feof($stream)) return false;

            // Retain marker overlap across blocks; never perform a syscall for every damaged byte.

            if(fseek($stream, -7, SEEK_CUR) !== 0) throw new RuntimeException("spool_seek_failed");

        }

        return false;

    }

    private function frame(array $event): string {

        $json = json_encode($event, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        return self::MAGIC.pack("N", strlen($json)).hash("crc32b", $json, true).$json;

    }

    private function writeAll($stream, string $bytes): void {

        $written = 0;

        while($written < strlen($bytes)) {

            $count = fwrite($stream, substr($bytes, $written));

            if($count === false || $count === 0) throw new RuntimeException("spool_write_failed");

            $written += $count;

        }

    }

}
