<?php

declare(strict_types=1);

namespace App\Models\Guest;

use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Relations\{BelongsToMany};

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

    public function publicItems(): BelongsToMany {

        return $this->belongsToMany(Item::class, "category_items", "category_id", "item_id")
            ->wherePivot("status", "active")
            ->published();

    }

}
