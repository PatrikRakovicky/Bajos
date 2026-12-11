<?php

namespace App\Models;

use App\Enums\SellerAccountState;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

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
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'stripe_payouts_enabled' => 'boolean',
            'stripe_transfers_enabled' => 'boolean',
            'stripe_account_state' => SellerAccountState::class,
            'birth_date' => 'encrypted',
            'address_line1' => 'encrypted',
        ];
    }

    public function hasActiveBalance(): bool
    {
        return filled($this->stripe_account_id) && $this->stripe_transfers_enabled;
    }

    public function canWithdraw(): bool
    {
        return $this->hasActiveBalance() && $this->stripe_payouts_enabled && filled($this->bank_last4);
    }

    protected function legalName(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->legal_first_name ? trim($this->legal_first_name.' '.$this->legal_last_name) : null);
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Order::class, 'buyer_id');
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Order::class, 'seller_id');
    }

    protected function avatarUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => match (true) {
            blank($this->profile_picture) => null,
            str_starts_with($this->profile_picture, 'http') => $this->profile_picture,
            default => asset('storage/'.$this->profile_picture),
        });
    }

    protected function initials(): Attribute
    {
        return Attribute::get(function () {
            $parts = preg_split('/\s+/', trim($this->username));

            return mb_strtoupper(
                collect($parts)->filter()->take(2)->map(fn ($part) => mb_substr($part, 0, 1))->implode('')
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
            fn () => round($this->reviewsReceived()->avg('rating') ?? 0, 1)
        );
    }

    protected function totalReviews(): Attribute
    {
        return Attribute::get(
            fn () => $this->reviewsReceived()->count()
        );
    }

    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        $query->where('username', 'like', '%'.addcslashes($term, '%_\\').'%')->orderBy('username');
    }
}
