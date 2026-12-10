<?php

declare(strict_types=1);

namespace App\Models\System\Operations;

use App\Models\System\Organizations\{Branch, Company};
use Illuminate\Database\Eloquent\{Model};
use Illuminate\Database\Eloquent\Relations\{HasMany};

final class ServiceFloor extends Model {

    protected $table = "service_floors";

    protected $fillable = [
        "branch_id",
        "code",
        "name",
        "level_number",
        "sort_order",
        "background_color",
        "description",
        "status",
        "created_at",
        "created_by",
        "updated_at",
        "updated_by",
    ];

    protected $casts = [
        "level_number" => "integer",
        "sort_order" => "integer",
    ];

    public function branch() {

        return $this->belongsTo(Branch::class, "branch_id", "id");

    }

    public function stations() {

        return $this->hasMany(ServiceStation::class, "service_floor_id", "id");

    }

    public function areas(): HasMany {
        return $this->hasMany(ServiceFloorArea::class, "service_floor_id");
    }

}
