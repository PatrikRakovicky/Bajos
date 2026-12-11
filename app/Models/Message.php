<?php

namespace App\Models;

use App\Enums\OfferStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class Message extends Model
{
    protected $fillable = ['user_id', 'body', 'images', 'product_id', 'offer_cents', 'offer_status', 'offer_responded_at'];

    protected function casts(): array
    {
        return [
            'body' => 'encrypted',
            'images' => 'array',
            'offer_cents' => 'integer',
            'offer_status' => OfferStatus::class,
            'offer_responded_at' => 'datetime',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function isOffer(): bool
    {
        return $this->offer_cents !== null;
    }

    public function offerExpiresAt(): ?Carbon
    {
        return $this->offer_responded_at?->copy()->addHours((int) config('marketplace.offer_valid_hours'));
    }

    public static function unreadCountsFor(int $userId): Collection
    {
        return static::query()
            ->join('conversation_user as cu', fn ($join) => $join
                ->on('cu.conversation_id', '=', 'messages.conversation_id')
                ->where('cu.user_id', $userId))
            ->where('messages.user_id', '!=', $userId)
            ->where(fn ($query) => $query
                ->whereNull('cu.last_read_at')
                ->orWhereColumn('messages.created_at', '>', 'cu.last_read_at'))
            ->groupBy('messages.conversation_id')
            ->selectRaw('messages.conversation_id, count(*) as aggregate')
            ->pluck('aggregate', 'conversation_id');
    }
}
