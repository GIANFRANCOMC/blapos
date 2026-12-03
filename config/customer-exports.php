<?php

declare(strict_types=1);

return [
    "path" => storage_path("app/private/customer-exports"),
    "chunk_size" => 20000,
    "lease_seconds" => 120,
    "lifetime_hours" => 2,
    "max_active" => 4,
    "max_retained" => 32,
    "max_raw_bytes" => 4 * 1024 * 1024 * 1024,
    "max_total_reserved_bytes" => 16 * 1024 * 1024 * 1024,
    "prune_limit" => 20,
    "sync_max_rows" => 10000,
];
