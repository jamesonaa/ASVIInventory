<?php

namespace App\Http\Controllers;

use App\Models\ChatMessage;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Inventory Chat: JSON endpoints the chat list and conversations poll and post to. */
class ChatController extends Controller
{
    /** Messages with $user: the latest 50, or only the ones after ?after=<id>. Marks theirs as read. */
    public function messages(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        abort_unless(ChatMessage::canChat($me, $user), 403, 'You cannot chat with this user.');

        $after = max(0, (int) $request->query('after', 0));

        $query = ChatMessage::query()->between($me->id, $user->id)->with('sender:id,name');
        $messages = $after > 0
            ? $query->where('id', '>', $after)->orderBy('id')->limit(100)->get()
            : $query->orderByDesc('id')->limit(50)->get()->reverse()->values();

        ChatMessage::query()
            ->where('sender_id', $user->id)
            ->where('recipient_id', $me->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json([
            'messages' => $messages->map(fn (ChatMessage $m) => $this->present($m, $me))->all(),
        ]);
    }

    /**
     * The chat list: everyone I can chat with, their last message and my unread count from them.
     * People with messages come first, newest conversation on top; the rest follow by name.
     */
    public function conversations(Request $request): JsonResponse
    {
        $me = $request->user();
        $contacts = ChatMessage::contactsFor($me);

        // The newest message with each person: one id per conversation, then just those rows
        $lastIds = ChatMessage::query()
            ->where(fn ($q) => $q->where('sender_id', $me->id)->orWhere('recipient_id', $me->id))
            ->selectRaw('MAX(id) as id')
            ->groupByRaw('CASE WHEN sender_id = ? THEN recipient_id ELSE sender_id END', [$me->id])
            ->pluck('id');

        $last = ChatMessage::query()
            ->whereIn('id', $lastIds)
            ->get()
            ->keyBy(fn (ChatMessage $m) => $m->sender_id === $me->id ? $m->recipient_id : $m->sender_id)
            ->all();

        $unread = ChatMessage::query()
            ->where('recipient_id', $me->id)
            ->whereNull('read_at')
            ->selectRaw('sender_id, count(*) as total')
            ->groupBy('sender_id')
            ->pluck('total', 'sender_id');

        $list = $contacts->map(function (User $c) use ($last, $unread, $me) {
            $m = $last[$c->id] ?? null;

            return [
                'id' => $c->id,
                'name' => $c->name,
                'role' => $c->role?->name ?? '',
                'unread' => (int) ($unread[$c->id] ?? 0),
                'last' => $m ? ['id' => $m->id, 'body' => Str::limit($m->body, 80)] + $this->stamp($m) + ['mine' => $m->sender_id === $me->id] : null,
            ];
        })
            ->sortBy(fn (array $c) => $c['last'] ? -$c['last']['id'] : PHP_INT_MAX)
            ->values();

        return response()->json(['conversations' => $list->all()]);
    }

    public function send(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        abort_unless(ChatMessage::canChat($me, $user), 403, 'You cannot chat with this user.');

        $data = $request->validate([
            'body' => ['required', 'string', 'max:'.ChatMessage::MAX_LENGTH],
        ]);

        $body = trim($data['body']);
        abort_if($body === '', 422, 'Type a message first.');

        $message = ChatMessage::query()->create([
            'sender_id' => $me->id,
            'recipient_id' => $user->id,
            'body' => $body,
        ]);
        $message->setRelation('sender', $me);

        // Backup for servers where the daily scheduler does not run: now and then, a send clears out old messages
        if (random_int(1, 50) === 1) {
            $message->prunable()->delete();
        }

        return response()->json(['message' => $this->present($message, $me)], 201);
    }

    /** Plain text only: the page puts it in with textContent, never as HTML. */
    private function present(ChatMessage $m, User $me): array
    {
        return [
            'id' => $m->id,
            'mine' => $m->sender_id === $me->id,
            'sender' => $m->sender?->name ?? 'Unknown',
            'body' => $m->body,
        ] + $this->stamp($m);
    }

    /** When it was sent, in Philippine time. */
    private function stamp(ChatMessage $m): array
    {
        $local = $m->created_at->copy()->timezone('Asia/Manila');

        return [
            'time' => $local->format('g:i A'),
            'date' => $local->format('M j, Y'),
            'short' => $local->format('M j'),
            'day' => $local->format('Y-m-d'),
        ];
    }
}
