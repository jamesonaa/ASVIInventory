<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * One message in the Inventory Chat: any two active accounts can message each other.
 * Messages are kept for KEEP_DAYS days, then deleted (model:prune runs hourly, see routes/console.php).
 */
class ChatMessage extends Model
{
    use Prunable;

    public const MAX_LENGTH = 1000;

    /** How long a message is kept before it is deleted. */
    public const KEEP_DAYS = 30;

    protected $fillable = ['sender_id', 'recipient_id', 'body', 'read_at'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    /** Messages older than KEEP_DAYS days: what model:prune deletes. */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /** Messages both ways between two users. */
    public function scopeBetween(Builder $query, int $a, int $b): Builder
    {
        // Wrapped in one group, so conditions added after this (like id > ?) apply to both directions
        return $query->where(function (Builder $q) use ($a, $b): void {
            $q->where(function (Builder $q) use ($a, $b): void {
                $q->where('sender_id', $a)->where('recipient_id', $b);
            })->orWhere(function (Builder $q) use ($a, $b): void {
                $q->where('sender_id', $b)->where('recipient_id', $a);
            });
        });
    }

    /**
     * Everyone $me can chat with: every other active account, by name, with its role loaded.
     *
     * @return Collection<int, User>
     */
    public static function contactsFor(?User $me): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->whereKeyNot($me?->id)
            ->with('role:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'role_id']);
    }

    /** Any two different accounts can chat, as long as both are active. */
    public static function canChat(User $from, User $to): bool
    {
        return ! $from->is($to) && $from->is_active && $to->is_active;
    }
}
