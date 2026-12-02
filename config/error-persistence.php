<?php

declare(strict_types=1);

return [
    "enabled" => (bool) env("HTTP_ERROR_PERSISTENCE_ENABLED", true),
    "spool_path" => storage_path("app/private/http-errors"),
    "shards" => 8,
    "segments_per_shard" => 4,
    "segment_bytes" => 16777216,
    "record_bytes" => 4096,
    "batch_size" => 250,
    "drain_seconds" => 10,
    "cooldown_seconds" => 30,
    "connect_timeout_seconds" => 1,
    "read_timeout_seconds" => 2,
    "retention_days" => 30,
    "retention_batch_size" => 1000,
    "retention_batches_per_destination" => 10,
];
