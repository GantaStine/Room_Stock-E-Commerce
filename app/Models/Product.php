<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'category_id', 'name', 'slug', 'brand', 'description', 'price', 'image_path', 'gallery_images', 'is_active',
    ];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'gallery_images' => 'array', 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saved(function (Product $product): void {
            $product->categories()->syncWithoutDetaching([$product->category_id]);
        });
    }

    public function getImageUrlAttribute(): ?string
    {
        $firstGalleryImage = $this->gallery_images[0] ?? null;
        $path = $this->image_path
            ?: (is_array($firstGalleryImage) ? ($firstGalleryImage['path'] ?? null) : $firstGalleryImage);

        if (! is_string($path) || $path === '') {
            return null;
        }

        return $this->imageUrlForPath($path);
    }

    public function getGalleryUrlsAttribute(): array
    {
        $images = $this->gallery_images;
        if (! is_array($images) || $images === []) {
            $images = $this->image_path ? [['path' => $this->image_path]] : [];
        }

        return collect($images)->take(3)->map(function ($image): ?array {
            if (is_string($image)) {
                $image = ['path' => $image];
            }

            if (! is_array($image) || ! is_string($image['path'] ?? null) || $image['path'] === '') {
                return null;
            }

            return [
                'url' => $this->imageUrlForPath($image['path']),
                'color' => is_string($image['color'] ?? null) && trim($image['color']) !== ''
                    ? trim($image['color'])
                    : null,
            ];
        })->filter()->values()->all();
    }

    private function imageUrlForPath(string $path): string
    {
        return str_starts_with($path, 'catalog/')
            ? asset('images/products/'.substr($path, \strlen('catalog/')))
            : asset('storage/'.$path);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    public function hasActiveCategory(): bool
    {
        if ($this->relationLoaded('categories')) {
            return $this->categories->contains(fn (Category $category): bool => $category->is_active);
        }

        return $this->categories()->where('categories.is_active', true)->exists();
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class)->where('is_visible', true);
    }
}
