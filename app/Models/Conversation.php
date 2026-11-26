<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class Conversation extends Model
{
    protected $fillable = ['last_message_at'];

    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
        ];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot('last_read_at')
            ->withTimestamps();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    #[Scope]
    protected function forUser(Builder $query, int $userId): void
    {
        $query->with('users')->whereHas('users', fn($q) => $q->where('users.id', $userId));
    }

    public function otherUser(int $userId): ?User
    {
        return $this->users->firstWhere('id', '!=', $userId);
    }

    public function readAtFor(int $userId): ?Carbon
    {
        return Carbon::make($this->users->firstWhere('id', $userId)?->pivot?->last_read_at);
    }

    public function markReadFor(int $userId): void
    {
        $this->users()->updateExistingPivot($userId, ['last_read_at' => now()]);
    }

    public static function between(User $a, User $b): self
    {
        $existing = static::query()
            ->whereHas('users', fn($query) => $query->where('users.id', $a->id))
            ->whereHas('users', fn($query) => $query->where('users.id', $b->id))
            ->has('users', '=', 2)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use ($a, $b): self {
            $conversation = static::create(['last_message_at' => now()]);

            $conversation->users()->attach([
                $a->id => ['last_read_at' => now()],
                $b->id => ['last_read_at' => now()],
            ]);

            return $conversation;
        });
    }
}
