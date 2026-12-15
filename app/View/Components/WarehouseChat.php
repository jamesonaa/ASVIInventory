<?php

namespace App\View\Components;

use App\Models\ChatMessage;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\View\Component;
use Illuminate\View\View;

/**
 * Inventory Chat. variant="card": the chat list on Home plus the clipped-paper expanded view.
 * variant="popup": the notepad Warehouse Staff open from the sidebar or the phone top bar.
 */
class WarehouseChat extends Component
{
    /** @var Collection<int, User> Everyone the signed-in user can message (New chat list). */
    public Collection $contacts;

    public function __construct(public string $variant = 'card')
    {
        $this->variant = $variant === 'popup' ? 'popup' : 'card';
        $this->contacts = ChatMessage::contactsFor(auth()->user());
    }

    public function render(): View
    {
        return view('components.warehouse-chat');
    }
}
