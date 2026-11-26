<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class Message extends Model
{
    protected $fillable = ['user_id', 'body'];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function unreadCountsFor(int $userId): Collection
    {
        return static::query()
            ->join('conversation_user as cu', fn($join) => $join
                ->on('cu.conversation_id', '=', 'messages.conversation_id')
                ->where('cu.user_id', $userId))
            ->where('messages.user_id', '!=', $userId)
            ->where(fn($query) => $query
                ->whereNull('cu.last_read_at')
                ->orWhereColumn('messages.created_at', '>', 'cu.last_read_at'))
            ->groupBy('messages.conversation_id')
            ->selectRaw('messages.conversation_id, count(*) as aggregate')
            ->pluck('aggregate', 'conversation_id');
    }
}
