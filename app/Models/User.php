<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'username',
    'email',
    'phone',
    'profile_picture',
    'location',
    'password',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    protected function initials(): Attribute
    {
        return Attribute::get(function () {
            $parts = preg_split('/\s+/', trim($this->username));

            return mb_strtoupper(
                collect($parts)->filter()->take(2)->map(fn($part) => mb_substr($part, 0, 1))->implode('')
            );
        });
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function reviewsReceived(): HasMany
    {
        return $this->hasMany(Review::class, 'reviewed_user_id');
    }

    public function reviewsWritten(): HasMany
    {
        return $this->hasMany(Review::class, 'reviewer_id');
    }

    protected function averageRating(): Attribute
    {
        return Attribute::get(
            fn() => round($this->reviewsReceived()->avg('rating') ?? 0, 1)
        );
    }

    protected function totalReviews(): Attribute
    {
        return Attribute::get(
            fn() => $this->reviewsReceived()->count()
        );
    }

    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        $query->where('username', 'like', '%' . addcslashes($term, '%_\\') . '%')->orderBy('username');
    }
}
