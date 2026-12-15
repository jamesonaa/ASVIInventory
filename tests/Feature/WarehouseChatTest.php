<?php

namespace Tests\Feature;

use App\Models\ChatMessage;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseChatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function user(string $role, bool $active = true): User
    {
        return User::factory()->create([
            'name' => ucfirst($role).' Person',
            'role_id' => Role::query()->where('slug', $role)->value('id'),
            'is_active' => $active,
        ]);
    }

    public function test_admin_and_warehouse_staff_can_message_each_other(): void
    {
        $admin = $this->user('admin');
        $wh = $this->user('warehouse');

        $this->actingAs($admin)
            ->postJson(route('chat.send', $wh), ['body' => '  Dumating na ba ang PO-14?  '])
            ->assertCreated()
            ->assertJsonPath('message.mine', true)
            ->assertJsonPath('message.body', 'Dumating na ba ang PO-14?');

        $this->actingAs($wh)
            ->postJson(route('chat.send', $admin), ['body' => 'Opo, na-receive na.'])
            ->assertCreated();

        $this->actingAs($admin)
            ->getJson(route('chat.messages', $wh))
            ->assertOk()
            ->assertJsonCount(2, 'messages')
            ->assertJsonPath('messages.0.mine', true)
            ->assertJsonPath('messages.1.mine', false)
            ->assertJsonPath('messages.1.sender', 'Warehouse Person');
    }

    public function test_after_returns_only_newer_messages_and_reading_marks_them_read(): void
    {
        $admin = $this->user('admin');
        $wh = $this->user('warehouse');
        $first = ChatMessage::query()->create(['sender_id' => $wh->id, 'recipient_id' => $admin->id, 'body' => 'one']);
        ChatMessage::query()->create(['sender_id' => $wh->id, 'recipient_id' => $admin->id, 'body' => 'two']);

        $this->actingAs($admin)
            ->getJson(route('chat.messages', $wh).'?after='.$first->id)
            ->assertOk()
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.body', 'two');

        $this->assertSame(0, ChatMessage::query()->whereNull('read_at')->count());
    }

    public function test_messages_are_private_to_the_two_people(): void
    {
        $admin = $this->user('admin');
        $wh = $this->user('warehouse');
        $otherWh = $this->user('warehouse');
        ChatMessage::query()->create(['sender_id' => $admin->id, 'recipient_id' => $otherWh->id, 'body' => 'not for you']);

        $this->actingAs($admin)
            ->getJson(route('chat.messages', $wh))
            ->assertOk()
            ->assertJsonCount(0, 'messages');
    }

    public function test_any_two_active_accounts_can_chat_but_not_themselves_or_inactive_ones(): void
    {
        $admin = $this->user('admin');
        $otherAdmin = $this->user('admin');
        $staff = $this->user('staff');
        $crew = $this->user('crew_lead');
        $wh = $this->user('warehouse');

        $this->actingAs($staff)->postJson(route('chat.send', $wh), ['body' => 'hi'])->assertCreated();
        $this->actingAs($crew)->postJson(route('chat.send', $staff), ['body' => 'hi'])->assertCreated();
        $this->actingAs($admin)->postJson(route('chat.send', $otherAdmin), ['body' => 'hi'])->assertCreated();
        $this->actingAs($wh)->getJson(route('chat.messages', $crew))->assertOk();

        $this->actingAs($admin)->postJson(route('chat.send', $admin), ['body' => 'hi'])->assertForbidden();
        $this->actingAs($admin)->postJson(route('chat.send', $this->user('warehouse', false)), ['body' => 'hi'])->assertForbidden();

        $this->assertSame(3, ChatMessage::query()->count());
    }

    public function test_message_text_is_required_and_limited(): void
    {
        $admin = $this->user('admin');
        $wh = $this->user('warehouse');

        $this->actingAs($admin)->postJson(route('chat.send', $wh), ['body' => ''])->assertUnprocessable();
        $this->actingAs($admin)->postJson(route('chat.send', $wh), ['body' => str_repeat('a', ChatMessage::MAX_LENGTH + 1)])->assertUnprocessable();
        $this->assertSame(0, ChatMessage::query()->count());
    }

    public function test_unread_counts_per_sender_and_clear_once_read(): void
    {
        $admin = $this->user('admin');
        $otherAdmin = $this->user('admin');
        $wh = $this->user('warehouse');
        ChatMessage::query()->create(['sender_id' => $admin->id, 'recipient_id' => $wh->id, 'body' => 'a']);
        ChatMessage::query()->create(['sender_id' => $admin->id, 'recipient_id' => $wh->id, 'body' => 'b']);
        ChatMessage::query()->create(['sender_id' => $otherAdmin->id, 'recipient_id' => $wh->id, 'body' => 'c']);

        $unread = fn () => collect($this->actingAs($wh)->getJson(route('chat.conversations'))->assertOk()->json('conversations'))
            ->pluck('unread', 'id');

        $this->assertSame(2, $unread()[$admin->id]);
        $this->assertSame(1, $unread()[$otherAdmin->id]);

        $this->actingAs($wh)->getJson(route('chat.messages', $admin))->assertOk();

        $this->assertSame(0, $unread()[$admin->id]);
        $this->assertSame(1, $unread()[$otherAdmin->id]);
    }

    public function test_each_message_carries_its_philippine_date_and_time(): void
    {
        $admin = $this->user('admin');
        $wh = $this->user('warehouse');
        $m = ChatMessage::query()->create(['sender_id' => $wh->id, 'recipient_id' => $admin->id, 'body' => 'late']);
        $m->forceFill(['created_at' => '2026-12-14 17:30:00'])->save();   // UTC: 1:30 AM on the 15th in Manila

        $this->actingAs($admin)->getJson(route('chat.messages', $wh))
            ->assertJsonPath('messages.0.day', '2026-12-15')
            ->assertJsonPath('messages.0.time', '1:30 AM')
            ->assertJsonPath('messages.0.date', 'Dec 15, 2026');
    }

    public function test_warehouse_staff_get_the_chat_in_the_menu_and_top_bar(): void
    {
        $this->user('admin');

        $this->actingAs($this->user('warehouse'))->get(route('warehouse.dashboard'))
            ->assertOk()
            ->assertSee('data-wchat-open', false)
            ->assertSee('wchat-top-btn', false)
            ->assertSee('wchat-note', false);

        $this->actingAs($this->user('admin'))->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('wchat-top-btn', false);
    }

    public function test_home_shows_the_chat_to_every_role_that_opens_home(): void
    {
        $wh = $this->user('warehouse');

        foreach (['admin', 'staff', 'crew_lead'] as $role) {
            $this->actingAs($this->user($role))->get(route('portal.index'))
                ->assertOk()
                ->assertSee('Inventory Chat')
                ->assertSee('data-wchat-new', false)
                ->assertSee($wh->name);
        }
    }

    public function test_after_skips_older_messages_in_both_directions(): void
    {
        $admin = $this->user('admin');
        $wh = $this->user('warehouse');
        ChatMessage::query()->create(['sender_id' => $admin->id, 'recipient_id' => $wh->id, 'body' => 'old mine']);
        $seen = ChatMessage::query()->create(['sender_id' => $wh->id, 'recipient_id' => $admin->id, 'body' => 'old theirs']);
        ChatMessage::query()->create(['sender_id' => $admin->id, 'recipient_id' => $wh->id, 'body' => 'new mine']);

        $this->actingAs($admin)
            ->getJson(route('chat.messages', $wh).'?after='.$seen->id)
            ->assertOk()
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.body', 'new mine');
    }

    public function test_chat_list_shows_last_message_and_unread_newest_first(): void
    {
        $admin = $this->user('admin');
        $ana = User::factory()->create(['name' => 'Ana Cruz', 'role_id' => Role::query()->where('slug', 'warehouse')->value('id'), 'is_active' => true]);
        $ben = User::factory()->create(['name' => 'Ben Reyes', 'role_id' => Role::query()->where('slug', 'warehouse')->value('id'), 'is_active' => true]);
        $carl = User::factory()->create(['name' => 'Carl Lim', 'role_id' => Role::query()->where('slug', 'warehouse')->value('id'), 'is_active' => true]);
        $this->user('staff');   // can be messaged too, but no chat with them yet

        ChatMessage::query()->create(['sender_id' => $admin->id, 'recipient_id' => $ana->id, 'body' => 'Ready na ba?']);
        ChatMessage::query()->create(['sender_id' => $ben->id, 'recipient_id' => $admin->id, 'body' => 'Dumating na po']);
        ChatMessage::query()->create(['sender_id' => $ben->id, 'recipient_id' => $admin->id, 'body' => 'Kumpleto po']);

        $this->actingAs($admin)
            ->getJson(route('chat.conversations'))
            ->assertOk()
            ->assertJsonCount(4, 'conversations')
            ->assertJsonPath('conversations.0.name', 'Ben Reyes')
            ->assertJsonPath('conversations.0.role', 'Warehouse Staff')
            ->assertJsonPath('conversations.0.unread', 2)
            ->assertJsonPath('conversations.0.last.body', 'Kumpleto po')
            ->assertJsonPath('conversations.0.last.mine', false)
            ->assertJsonPath('conversations.1.name', 'Ana Cruz')
            ->assertJsonPath('conversations.1.unread', 0)
            ->assertJsonPath('conversations.1.last.mine', true)
            ->assertJsonPath('conversations.2.name', $carl->name)
            ->assertJsonPath('conversations.2.last', null)
            ->assertJsonPath('conversations.3.name', 'Staff Person');

        // Opening Ben's chat clears his unread count
        $this->actingAs($admin)->getJson(route('chat.messages', $ben))->assertOk();
        $this->actingAs($admin)
            ->getJson(route('chat.conversations'))
            ->assertJsonPath('conversations.0.unread', 0);
    }

    public function test_new_chat_lists_every_other_active_account(): void
    {
        $staff = $this->user('staff');
        $this->user('admin');
        $this->user('crew_lead');
        $this->user('warehouse');
        $this->user('warehouse', false);

        $names = collect($this->actingAs($staff)->getJson(route('chat.conversations'))->assertOk()->json('conversations'))
            ->pluck('name')->sort()->values()->all();

        $this->assertSame(['Admin Person', 'Crew_lead Person', 'Warehouse Person'], $names);
    }

    public function test_polling_never_uses_up_sending(): void
    {
        $admin = $this->user('admin');
        $wh = $this->user('warehouse');

        for ($i = 0; $i < 35; $i++) {
            $this->actingAs($admin)->getJson(route('chat.conversations'))->assertOk();
        }

        $this->actingAs($admin)->postJson(route('chat.send', $wh), ['body' => 'Still sends'])->assertCreated();
    }

    public function test_messages_older_than_30_days_are_deleted_and_newer_ones_kept(): void
    {
        $admin = $this->user('admin');
        $wh = $this->user('warehouse');
        $old = ChatMessage::query()->create(['sender_id' => $admin->id, 'recipient_id' => $wh->id, 'body' => 'old']);
        $old->forceFill(['created_at' => now()->subDays(ChatMessage::KEEP_DAYS + 1)])->save();
        $edge = ChatMessage::query()->create(['sender_id' => $wh->id, 'recipient_id' => $admin->id, 'body' => 'still here']);
        $edge->forceFill(['created_at' => now()->subDays(ChatMessage::KEEP_DAYS - 1)])->save();

        $this->artisan('model:prune', ['--model' => [ChatMessage::class]])->assertSuccessful();

        $this->assertSame(['still here'], ChatMessage::query()->pluck('body')->all());
    }

    public function test_the_chat_says_messages_are_deleted_after_30_days(): void
    {
        $this->user('warehouse');

        $this->actingAs($this->user('admin'))->get(route('portal.index'))
            ->assertOk()
            ->assertSee('chats are deleted after 30 days')
            ->assertSee('Messages are deleted after 30 days.');
    }
}
