<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int $category_id
 * @property string $name
 * @property string|null $sku
 * @property string|null $brand
 * @property string|null $model_number
 * @property string|null $description
 * @property string|null $specifications
 * @property string|null $image_path
 * @property string|null $image_url
 * @property array<int, string>|null $gallery_image_paths
 * @property bool $is_active
 * @property bool $excluded_from_incomplete
 */
#[Fillable([
    'category_id',
    'name',
    'sku',
    'brand',
    'model_number',
    'description',
    'specifications',
    'price',
    'compare_at_price',
    'image_url',
    'image_path',
    'gallery_image_paths',
    'badge',
    'stock_quantity',
    'is_featured',
    'is_new',
    'is_active',
])]
class Product extends Model
{
    use SoftDeletes;

    public const MAX_IMAGES = 4;

    public const MAX_IMAGE_DIMENSION = 6000;

    public const MAX_IMAGE_SIZE_KILOBYTES = 20480;

    #[Scope]
    protected function visibleOnStorefront(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->whereRelation('category', 'is_active', true);
    }

    #[Scope]
    protected function forIncompleteReview(Builder $query): Builder
    {
        return $query->where('excluded_from_incomplete', false);
    }

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'compare_at_price' => 'integer',
            'stock_quantity' => 'integer',
            'gallery_image_paths' => 'array',
            'is_featured' => 'boolean',
            'is_new' => 'boolean',
            'is_active' => 'boolean',
            'excluded_from_incomplete' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function getImageAttribute(): ?string
    {
        if ($this->image_path) {
            /** @var FilesystemAdapter $disk */
            $disk = Storage::disk('public');

            return $disk->url($this->image_path);
        }

        return $this->image_url;
    }

    /** @return array<string, array{count: int, passed: bool}> */
    public function contentChecks(): array
    {
        $specifications = $this->countWords($this->specifications);
        $description = $this->countWords($this->description);
        $images = \count($this->gallery_image_paths ?? []) + (filled($this->image_path) || filled($this->image_url) ? 1 : 0);

        return [
            'specifications' => ['count' => $specifications, 'passed' => $specifications >= 150 && $specifications <= 240],
            'description' => ['count' => $description, 'passed' => $description >= 270 && $description <= 300],
            'images' => ['count' => $images, 'passed' => $images >= 3 && $images <= self::MAX_IMAGES],
        ];
    }

    public function bulkEditVersion(): string
    {
        return hash('sha256', json_encode([
            $this->name,
            $this->sku,
            $this->brand,
            $this->model_number,
            $this->category_id,
            $this->specifications,
            $this->description,
            $this->image_path,
            $this->image_url,
            $this->gallery_image_paths,
        ], JSON_THROW_ON_ERROR));
    }

    private function countWords(?string $text): int
    {
        return preg_match_all("/[\\p{L}\\p{N}][\\p{L}\\p{N}\\p{M}]*(?:['’.\\-][\\p{L}\\p{N}][\\p{L}\\p{N}\\p{M}]*)*/u", $text ?? '') ?: 0;
    }
}
