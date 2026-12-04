<?php

declare(strict_types=1);

namespace App\Support\System;

use Illuminate\Support\Facades\{Cache, DB};
use Illuminate\Support\{Str};

/** Request-scoped memoization; physical identity makes CLI aliases invalidate HTTP UUID namespaces. */
final class NavigationCacheRevision {
    private array $revisions = [];

    public function current(): string {
        $key = $this->key();
        if(!array_key_exists($key, $this->revisions)) {
            $revision = Cache::get($key);
            // A cache eviction must never reuse an older namespace whose menu entries can still exist.
            if(!is_string($revision) || !Str::isUuid($revision)) {
                $revision = (string) Str::uuid();
                Cache::forever($key, $revision);
            }
            $this->revisions[$key] = $revision;
        }

        return $this->revisions[$key];
    }

    public function rotate(): string {
        $previous = $this->current();
        $key = $this->key();
        $revision = (string) Str::uuid();
        Cache::forever($key, $revision);
        $this->revisions[$key] = $revision;

        return $previous;
    }

    private function key(): string {
        $connection = DB::connection();
        $identity = [$connection->getDriverName(), $connection->getConfig("host"), $connection->getConfig("port"),
            $connection->getConfig("unix_socket"), $connection->getDatabaseName()];

        return "navigation_revision:v1:".hash("sha256", json_encode($identity, JSON_THROW_ON_ERROR));
    }
}
