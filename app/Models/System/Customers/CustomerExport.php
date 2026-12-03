<?php

declare(strict_types=1);

namespace App\Models\System\Customers;

use Illuminate\Database\Eloquent\{Model};

final class CustomerExport extends Model {

    protected $table = "customer_exports";
    public $incrementing = false;
    protected $keyType = "string";
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = ["filters" => "array", "writer_state" => "array", "session_version" => "integer", "snapshot_id" => "integer", "rows" => "integer", "bytes" => "integer", "reserved_bytes" => "integer"];

}
