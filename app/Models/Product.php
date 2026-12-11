<?php

namespace App\Models;

use App\Enums\ProductStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'category_id',
    'subcategory_id',
    'name',
    'slug',
    'description',
    'price',
    'status',
    'images',
])]
class Product extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'images' => 'array',
            'status' => ProductStatus::class,
            'sold_at' => 'datetime',
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function isSold(): bool
    {
        return $this->sold_at !== null;
    }

    public function reservingOrder(): ?Order
    {
        return $this->orders()->reserving()->latest('id')->first();
    }

    public function priceCents(): int
    {
        return (int) round(((float) $this->price) * 100);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function getImageAttribute(): ?string
    {
        $image = $this->images[0] ?? null;

        return $image ? asset('storage/'.$image) : null;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(Subcategory::class);
    }
}
