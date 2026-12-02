<?php

return [
    // This private directory must be shared by every application/scheduler node.
    "path" => env("HTTP_ERROR_EXPORT_PATH", storage_path("app/private/http-error-exports")),
    "chunk_size" => 500,
    "advance_milliseconds" => 1000,
    "lease_seconds" => 30,
    "max_bytes" => 512 * 1024 * 1024,
    "max_active" => 8,
    "max_retained" => 64,
    "max_total_bytes" => 2 * 1024 * 1024 * 1024,
    "lifetime_hours" => 24,
    "scheduler_seconds" => 20,
    "prune_limit" => 100,
];
