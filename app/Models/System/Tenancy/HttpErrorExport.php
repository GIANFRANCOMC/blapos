<?php

declare(strict_types=1);

namespace App\Models\System\Tenancy;

use Illuminate\Database\Eloquent\{Model};

final class HttpErrorExport extends Model {

    protected $connection = "landlord";
    protected $table = "http_error_exports";
    public $incrementing = false;
    protected $keyType = "string";
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = ["filters" => "array", "context" => "array", "session_version" => "integer"];

}
