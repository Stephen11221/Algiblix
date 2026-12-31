<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $name
 * @property string|null $image_path
 * @property string|null $image_url
 * @property bool $is_active
 * @property-read string|null $image
 * @property-read int|null $products_count
 */
#[Fillable(['name', 'slug', 'description', 'image_url', 'image_path', 'is_active', 'sort_order'])]
class Category extends Model
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function getImageAttribute(): ?string
    {
        return $this->image_path
            ? Storage::disk('public')->url($this->image_path)
            : $this->image_url;
    }

    public static function preferredForMerge(Category $first, Category $second): ?int
    {
        $firstHasImage = (bool) $first->image;
        $secondHasImage = (bool) $second->image;

        if ($firstHasImage !== $secondHasImage) {
            return $firstHasImage ? $first->id : $second->id;
        }

        if ($first->products_count === $second->products_count) {
            return null;
        }

        return $first->products_count > $second->products_count ? $first->id : $second->id;
    }
}
