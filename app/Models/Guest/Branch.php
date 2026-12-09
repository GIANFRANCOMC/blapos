<?php

namespace App\Models\Guest;

use App\Helpers\System\{Utilities};
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Validation\{Rule};
use Illuminate\Validation\Rules\{Exists};

class Branch extends Model {

    private const STATUS_ACTIVE = "active";

    protected $table = "branches";

    protected $primaryKey = "id";

    public $incrementing = true;

    public $timestamps = true;

    public static $snakeAttributes = true;

    protected $appends = [
        "formatted_status",
    ];

    protected $fillable = [
        "company_id",
        "name",
        "address",
        "status",
        "created_at",
        "created_by",
        "updated_at",
        "updated_by",
    ];

    // Appends
    public function getFormattedStatusAttribute() {

        return self::getStatuses("first", $this->attributes["status"] ?? "")["label"] ?? "";

    }

    // Functions
    public static function getStatuses($type = "all", $code = "") {

        $statuses = [
            ["code" => self::STATUS_ACTIVE, "label" => "Activo"],
            ["code" => "inactive", "label" => "Inactivo"],
        ];

        return Utilities::getValues($statuses, $type, $code);

    }

    public function scopeActive(Builder $query): Builder {

        return $query->where("status", self::STATUS_ACTIVE);

    }

    public static function activeIdRule(): Exists {

        return Rule::exists(self::class, "id")->where("status", self::STATUS_ACTIVE);

    }

    // Relationships
    public function company() {

        return $this->belongsTo(Company::class, "company_id", "id");

    }

}
