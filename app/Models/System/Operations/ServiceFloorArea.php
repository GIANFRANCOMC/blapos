<?php

declare(strict_types=1);

namespace App\Models\System\Operations;

use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

final class ServiceFloorArea extends Model {
    public const DISPLAY_FIELDS = ["id", "service_floor_id", "code", "name", "sort_order", "description", "status"];

    protected $table = "service_floor_areas";

    protected $fillable = [
        "service_floor_id",
        "code",
        "name",
        "sort_order",
        "description",
        "status",
        "created_by",
        "updated_by",
    ];

    protected $casts = [
        "service_floor_id" => "integer",
        "sort_order" => "integer",
    ];

    public function floor(): BelongsTo {
        return $this->belongsTo(ServiceFloor::class, "service_floor_id");
    }

    public function stations(): HasMany {
        return $this->hasMany(ServiceStation::class, "service_floor_area_id");
    }

    public function scopeInDisplayOrder(Builder $query): Builder {
        return $query->orderBy("sort_order")->orderBy("name")->orderBy("id");
    }
}
