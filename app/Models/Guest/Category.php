<?php

declare(strict_types=1);

namespace App\Models\Guest;

use Illuminate\Database\Eloquent\{Builder, Model};

final class Category extends Model {

    protected $table = "categories";

    protected $casts = [
        "image_urls" => "array",
    ];

    protected $hidden = [
        "created_by", "updated_by", "created_at", "updated_at", "pivot",
    ];

    public function scopeActive(Builder $query): Builder {

        return $query->where($this->qualifyColumn("status"), "active");

    }

}
