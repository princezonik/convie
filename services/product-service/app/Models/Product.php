<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, SoftDeletes;

    public const PENDING_REVIEW = 'pending_review';
    public const ACTIVE = 'active';
    public const REJECTED = 'rejected';

    protected $fillable = ['vendor_id', 'name', 'description', 'category', 'price_minor', 'currency', 'stock', 'images'];

    protected function casts(): array
    {
        return [
            'vendor_id' => 'integer',
            'price_minor' => 'integer',
            'stock' => 'integer',
            'images' => 'array',
            'approved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Product $product) {
            $base = Str::slug($product->name) ?: 'product';
            $slug = $base;
            while (static::withTrashed()->where('slug', $slug)->exists()) {
                $slug = $base.'-'.Str::lower(Str::random(6));
            }
            $product->slug = $slug;
        });
    }

    public function vendor()
    {
        return $this->belongsTo(VendorProjection::class, 'vendor_id', 'vendor_id');
    }

    /** Buyers see a product when it is active and its vendor is approved. */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('status', self::ACTIVE)
            ->whereIn('vendor_id', VendorProjection::where('status', 'approved')->select('vendor_id'));
    }

    public function isVisible(): bool
    {
        return $this->status === self::ACTIVE && ! $this->trashed() && $this->vendor?->status === 'approved';
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'vendor_id' => $this->vendor_id,
            'vendor' => $this->vendor ? ['name' => $this->vendor->name, 'slug' => $this->vendor->slug, 'country' => $this->vendor->country] : null,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'category' => $this->category,
            'price_minor' => $this->price_minor,
            'currency' => $this->currency,
            'stock' => $this->stock,
            'images' => $this->images ?? [],
            'status' => $this->status,
            'rejection_reason' => $this->rejection_reason,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
