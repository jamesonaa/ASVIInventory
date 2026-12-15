{{-- Inventory Chat: direct messages between any two active accounts, like a messenger.
     variant="card":  Home: the chat list; a chat or New chat opens it on a clipped paper sheet
                      (chat list and conversation side by side on wide screens).
     variant="popup": Warehouse Staff: the same chat on a phone-friendly notepad, one screen at a time.
                      Any element with data-wchat-open opens it; data-wchat-badge shows the unread count.
     Messages come from /chat/... as JSON and are always added with textContent, never as HTML. --}}
@php $popup = $variant === 'popup'; @endphp

<div class="wchat-root" data-wchat data-wchat-mode="{{ $variant }}"
     data-wchat-url="{{ url('/chat/__USER__/messages') }}"
     data-wchat-convos-url="{{ route('chat.conversations') }}">

@unless($popup)
    {{-- Home: the chat list, like a messenger inbox --}}
    <div class="wchat-card-stack">{{-- the second sheet behind is drawn by this wrapper --}}
    <section class="wchat-card wchat-card--paper" aria-labelledby="wchatTitle">
        <img class="wchat-card-clip" src="{{ asset('images/chat/binder-clip.webp') }}" alt="" width="75" height="87" aria-hidden="true">
        <header class="wchat-head">
            <img class="wchat-pollo" src="{{ asset('images/chat/pollo-chat.webp') }}" alt="" width="58" height="58" aria-hidden="true">
            <div class="wchat-head-text">
                <h2 id="wchatTitle" class="wchat-title">Inventory Chat <span class="wchat-badge" data-wchat-badge hidden></span></h2>
                <p class="wchat-card-sub">Message anyone on the team &middot; chats are deleted after {{ \App\Models\ChatMessage::KEEP_DAYS }} days</p>
            </div>
            <button type="button" class="wchat-close wchat-mute" data-wchat-mute aria-pressed="false" aria-label="Mute chat sound" title="Mute chat sound">
                <i class="bi bi-volume-up" aria-hidden="true"></i>
            </button>
        </header>

        @if($contacts->isEmpty())
            <p class="wchat-none">No other active accounts to chat with yet.</p>
        @else
            <ul class="wchat-convos wchat-card-convos" data-wchat-convos aria-label="Chats">
                <li class="wchat-convos-note">Loading chats...</li>
            </ul>

            <footer class="wchat-card-foot">
                <button type="button" class="btn btn-asvi-primary btn-sm wchat-new" data-wchat-new>
                    <i class="bi bi-pencil-square me-1" aria-hidden="true"></i>New chat
                </button>
            </footer>
        @endif
    </section>
    </div>
@endunless

@if($contacts->isNotEmpty() || $popup)
    <div class="modal fade wchat-modal {{ $popup ? 'wchat-note-modal' : '' }}" id="wchatModal" tabindex="-1" aria-labelledby="wchatModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down {{ $popup ? '' : 'modal-lg' }}">
            @if($popup)
                {{-- Warehouse Staff: a notepad, one screen at a time --}}
                <div class="modal-content wchat-note wchat-messenger wchat-messenger--single" data-wchat-sheet>
                    <header class="wchat-note-head">
                        <img class="wchat-pollo wchat-pollo--note" src="{{ asset('images/chat/pollo-chat.webp') }}" alt="" width="46" height="46" aria-hidden="true">
                        <h2 id="wchatModalTitle" class="wchat-note-title">Inventory Chat</h2>
                        <div class="wchat-head-actions">
                            <button type="button" class="wchat-close wchat-mute" data-wchat-mute aria-pressed="false" aria-label="Mute chat sound" title="Mute chat sound">
                                <i class="bi bi-volume-up" aria-hidden="true"></i>
                            </button>
                            <button type="button" class="wchat-close" data-bs-dismiss="modal" aria-label="Close chat">
                                <i class="bi bi-x-lg" aria-hidden="true"></i>
                            </button>
                        </div>
                    </header>
            @else
                {{-- Home, expanded: a ruled sheet held by a binder clip --}}
                <div class="modal-content wchat-paper wchat-messenger" data-wchat-sheet>
                    <img class="wchat-clip" src="{{ asset('images/chat/binder-clip.webp') }}" alt="" width="75" height="87" aria-hidden="true">
                    <header class="wchat-paper-head">
                        <div class="wchat-paper-brand">
                            <img class="wchat-pollo wchat-pollo--sheet" src="{{ asset('images/chat/pollo-chat.webp') }}" alt="" width="52" height="52" aria-hidden="true">
                            <h2 id="wchatModalTitle" class="wchat-paper-title">Inventory Chat</h2>
                        </div>
                        <div class="wchat-head-actions">
                            <button type="button" class="wchat-close wchat-mute" data-wchat-mute aria-pressed="false" aria-label="Mute chat sound" title="Mute chat sound">
                                <i class="bi bi-volume-up" aria-hidden="true"></i>
                            </button>
                            <button type="button" class="wchat-close" data-bs-dismiss="modal" aria-label="Close chat">
                                <i class="bi bi-x-lg" aria-hidden="true"></i>
                            </button>
                        </div>
                    </header>
            @endif

            @if($contacts->isEmpty())
                    <p class="wchat-none">No other active accounts to chat with yet.</p>
            @else
                    <div class="wchat-panes">
                        <aside class="wchat-side">
                            <div class="wchat-side-head" data-wchat-side-chats>
                                <span class="wchat-side-title">Chats</span>
                                <button type="button" class="wchat-side-btn" data-wchat-new>
                                    <i class="bi bi-pencil-square me-1" aria-hidden="true"></i>New chat
                                </button>
                            </div>
                            <ul class="wchat-convos" data-wchat-convos aria-label="Chats"></ul>

                            {{-- New chat: every account you can message --}}
                            <div class="wchat-picker" data-wchat-picker hidden>
                                <div class="wchat-side-head">
                                    <button type="button" class="wchat-icon-btn" data-wchat-picker-close aria-label="Back to chats">
                                        <i class="bi bi-arrow-left" aria-hidden="true"></i>
                                    </button>
                                    <span class="wchat-side-title">New chat</span>
                                </div>
                                <div class="wchat-search">
                                    <i class="bi bi-search" aria-hidden="true"></i>
                                    <label for="wchatSearch" class="visually-hidden">Search people</label>
                                    <input type="search" id="wchatSearch" class="form-control form-control-sm" data-wchat-search
                                           placeholder="Search name or role" autocomplete="off">
                                </div>
                                <ul class="wchat-convos" data-wchat-people aria-label="People you can message">
                                    @foreach($contacts as $contact)
                                        @php $initials = collect(preg_split('/\s+/', trim($contact->name)))->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode(''); @endphp
                                        <li data-wchat-find="{{ mb_strtolower($contact->name.' '.($contact->role?->name ?? '')) }}">
                                            <button type="button" class="wchat-convo" data-wchat-pick="{{ $contact->id }}"
                                                    data-name="{{ $contact->name }}" data-role="{{ $contact->role?->name }}">
                                                <span class="wchat-avatar wchat-avatar--them" aria-hidden="true">{{ mb_strtoupper($initials) }}</span>
                                                <span class="wchat-convo-text">
                                                    <span class="wchat-convo-name">{{ $contact->name }}</span>
                                                    <span class="wchat-convo-last">{{ $contact->role?->name }}</span>
                                                </span>
                                            </button>
                                        </li>
                                    @endforeach
                                    <li class="wchat-convos-note" data-wchat-no-match hidden>No one matches that search.</li>
                                </ul>
                            </div>
                        </aside>

                        <section class="wchat-thread" aria-label="Conversation">
                            <div class="wchat-thread-empty" data-wchat-thread-empty>
                                <i class="bi bi-chat-left-text" aria-hidden="true"></i>
                                <p>Pick a chat, or start a new one.</p>
                                <p class="wchat-keep-note">Chats are deleted after {{ \App\Models\ChatMessage::KEEP_DAYS }} days.</p>
                            </div>

                            <div class="wchat-thread-main" data-wchat-thread hidden>
                                <header class="wchat-thread-head">
                                    <button type="button" class="wchat-icon-btn wchat-back" data-wchat-back aria-label="Back to chats">
                                        <i class="bi bi-arrow-left" aria-hidden="true"></i>
                                    </button>
                                    <span class="wchat-avatar wchat-avatar--them" data-wchat-thread-initials aria-hidden="true"></span>
                                    <div class="wchat-thread-who">
                                        <div class="wchat-thread-name" data-wchat-thread-name></div>
                                        <div class="wchat-thread-role" data-wchat-thread-role></div>
                                    </div>
                                </header>

                                <p class="wchat-keep"><i class="bi bi-clock-history" aria-hidden="true"></i>Messages are deleted after {{ \App\Models\ChatMessage::KEEP_DAYS }} days.</p>

                                <div class="wchat-list wchat-paper-list" data-wchat-list role="log" aria-live="polite" aria-label="Messages"></div>

                                <form class="wchat-compose wchat-paper-compose" data-wchat-form>
                                    <label for="wchatInput" class="visually-hidden">Message</label>
                                    <input type="text" id="wchatInput" class="form-control wchat-input" data-wchat-input
                                           maxlength="{{ \App\Models\ChatMessage::MAX_LENGTH }}" autocomplete="off"
                                           placeholder="Type a message...">
                                    <button type="submit" class="btn btn-asvi-primary wchat-send" aria-label="Send">
                                        <i class="bi bi-send-fill" aria-hidden="true"></i><span class="wchat-send-text">Send</span>
                                    </button>
                                </form>
                                <p class="wchat-error wchat-paper-error" data-wchat-error role="alert" hidden></p>
                            </div>
                        </section>
                    </div>
            @endif
                </div>
        </div>
    </div>
@endif
</div>

@once
@push('scripts')
<script>
(function () {
    var root = document.querySelector('[data-wchat]');
    if (!root) return;

    var modal = document.getElementById('wchatModal');
    var token = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var all = function (sel) { return Array.prototype.slice.call(root.querySelectorAll(sel)); };
    var one = function (sel) { return root.querySelector(sel); };
    var lists = all('[data-wchat-list]');
    var errors = all('[data-wchat-error]');
    var urlFor = function (id) { return root.dataset.wchatUrl.replace('__USER__', encodeURIComponent(id)); };
    var getJson = function (url) {
        return fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); });
    };
    var hasHover = function () { return window.matchMedia('(hover: hover)').matches; };
    var isOpen = function () { return modal && modal.classList.contains('show'); };

    function showModal() {
        if (modal && window.bootstrap) bootstrap.Modal.getOrCreateInstance(modal).show();
    }

    // Anything with data-wchat-open opens the chat (closing the phone menu first if it is open)
    document.querySelectorAll('[data-wchat-open]').forEach(function (opener) {
        opener.addEventListener('click', function (e) {
            e.preventDefault();
            if (!modal || !window.bootstrap) return;
            var menu = document.querySelector('.offcanvas.show');
            if (menu) {
                menu.addEventListener('hidden.bs.offcanvas', showModal, { once: true });
                bootstrap.Offcanvas.getOrCreateInstance(menu).hide();
            } else {
                showModal();
            }
        });
    });

    // Unread badges: sidebar, phone top bar, the Home card title and the browser tab ("(2) Home")
    var baseTitle = document.title;
    function setBadges(total) {
        document.title = (total ? '(' + (total > 9 ? '9+' : total) + ') ' : '') + baseTitle;
        document.querySelectorAll('[data-wchat-badge]').forEach(function (b) {
            b.textContent = total > 9 ? '9+' : String(total);
            b.hidden = !total;
        });
        document.querySelectorAll('[data-wchat-open]').forEach(function (o) {
            o.setAttribute('aria-label', total ? 'Chat, ' + total + ' unread' : 'Chat');
        });
    }

    if (!lists.length) return;   // nobody to chat with

    var sheet = modal.querySelector('[data-wchat-sheet]');
    var convoLists = all('[data-wchat-convos]');
    var sheetConvos = sheet.querySelector('[data-wchat-convos]');
    var picker = one('[data-wchat-picker]');
    var sideChats = one('[data-wchat-side-chats]');
    var search = one('[data-wchat-search]');
    var threadEmpty = one('[data-wchat-thread-empty]');
    var thread = one('[data-wchat-thread]');

    var contactId = null;
    var contactLabel = '';
    var lastId = 0;
    var lastDay = null;
    var polling = false;

    // How often to check. On screen: fast while a chat is busy, a little slower when nothing new comes in.
    // Off screen (another tab, minimised or covered window): still every 15 s, so new messages still chime.
    var FAST_THREAD = 2500, SLOW_THREAD = 6000, FAST_LIST = 4000, SLOW_LIST = 10000, HIDDEN = 15000;
    var nextDelay = function (delay, busy, fast, slow) {
        if (busy) return fast;
        return document.hidden ? HIDDEN : Math.min(delay * 1.5, slow);
    };
    var threadDelay = FAST_THREAD, threadTimer = null;
    var listDelay = FAST_LIST, listTimer = null;
    var lastConvos = '';
    var convoData = [];

    // ---- New-message sound: a short two-note chime made in the browser (no audio file) ----
    // Browsers only allow sound after the person has clicked or typed on the page, so it is switched on then.
    var audioCtx = null;
    var lastDing = 0;
    var heardId = null;   // newest message from someone else already known about
    function unlockAudio() {
        try {
            if (!audioCtx) {
                var AC = window.AudioContext || window.webkitAudioContext;
                if (AC) audioCtx = new AC();
            }
            if (audioCtx && audioCtx.state === 'suspended') audioCtx.resume();
        } catch (e) { /* no sound on this browser */ }
    }
    ['pointerdown', 'keydown', 'touchstart'].forEach(function (type) {
        document.addEventListener(type, unlockAudio, { passive: true });
    });
    // Mute: remembered on this browser, so it stays muted on every page
    var MUTE_KEY = 'asvi-chat-muted';
    var muted = false;
    try { muted = localStorage.getItem(MUTE_KEY) === '1'; } catch (e) { /* private mode: not remembered */ }
    function showMute() {
        document.querySelectorAll('[data-wchat-mute]').forEach(function (b) {
            var label = muted ? 'Turn chat sound on' : 'Mute chat sound';
            b.setAttribute('aria-pressed', muted ? 'true' : 'false');
            b.setAttribute('aria-label', label);
            b.title = label;
            b.classList.toggle('is-muted', muted);
            b.querySelector('.bi').className = 'bi ' + (muted ? 'bi-volume-mute' : 'bi-volume-up');
        });
    }
    document.querySelectorAll('[data-wchat-mute]').forEach(function (b) {
        b.addEventListener('click', function (e) {
            e.stopPropagation();
            muted = !muted;
            try { localStorage.setItem(MUTE_KEY, muted ? '1' : '0'); } catch (err) { /* not remembered */ }
            showMute();
        });
    });
    showMute();

    function ding() {
        if (muted || !audioCtx || audioCtx.state !== 'running' || Date.now() - lastDing < 1500) return;
        lastDing = Date.now();
        var t = audioCtx.currentTime;
        [[880, 0], [1320, 0.13]].forEach(function (note) {
            var osc = audioCtx.createOscillator();
            var gain = audioCtx.createGain();
            osc.type = 'sine';
            osc.frequency.value = note[0];
            gain.gain.setValueAtTime(0.0001, t + note[1]);
            gain.gain.exponentialRampToValueAtTime(0.2, t + note[1] + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.0001, t + note[1] + 0.28);
            osc.connect(gain);
            gain.connect(audioCtx.destination);
            osc.start(t + note[1]);
            osc.stop(t + note[1] + 0.3);
        });
    }
    // Chime only for messages newer than any seen before; the first look (page load, opening a chat) stays quiet
    function heard(ids, quiet) {
        var top = Math.max.apply(null, [0].concat(ids));
        if (heardId === null) { heardId = top; return; }
        if (top > heardId) {
            heardId = top;
            if (!quiet) ding();
        }
    }

    // Dates follow Philippine time, whatever the device's own time zone is
    function manilaDay(daysAgo) {
        return new Date(Date.now() - daysAgo * 864e5).toLocaleDateString('en-CA', { timeZone: 'Asia/Manila' });
    }
    function dayLabel(m) {
        if (m.day === manilaDay(0)) return 'Today';
        if (m.day === manilaDay(1)) return 'Yesterday';
        return m.date;
    }
    function whenLabel(last) {
        if (last.day === manilaDay(0)) return last.time;
        if (last.day === manilaDay(1)) return 'Yesterday';
        return last.short;
    }
    function initials(name) {
        return name.trim().split(/\s+/).slice(0, 2).map(function (w) { return w.charAt(0); }).join('').toUpperCase();
    }
    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text !== undefined) n.textContent = text;   // text only: nothing from a message is read as HTML
        return n;
    }
    function showError(msg) {
        errors.forEach(function (e) { e.textContent = msg || ''; e.hidden = !msg; });
    }
    function placeholder(text) {
        lists.forEach(function (list) { list.replaceChildren(el('p', 'wchat-empty', text)); });
    }

    // ---- Messages in the open conversation ----
    function add(messages) {
        // Only messages newer than the last one shown, so overlapping requests never double up
        messages = messages.filter(function (m) { return m.id > lastId; });
        if (!messages.length) return;
        lists.forEach(function (list) {
            var empty = list.querySelector('.wchat-empty');
            if (empty) empty.remove();
            var prevDay = lastDay;
            messages.forEach(function (m) {
                if (m.day !== prevDay) {
                    var sep = el('div', 'wchat-day');
                    sep.appendChild(el('span', '', dayLabel(m)));
                    list.appendChild(sep);
                    prevDay = m.day;
                }
                var row = el('div', 'wchat-msg ' + (m.mine ? 'is-mine' : 'is-theirs'));
                row.appendChild(el('span', 'wchat-avatar', initials(m.sender)));
                var body = el('div', 'wchat-msg-body');
                var meta = el('div', 'wchat-meta');
                meta.appendChild(el('span', 'wchat-who', m.mine ? 'You' : m.sender));
                var time = el('time', 'wchat-time', m.time);
                time.dateTime = m.day;
                time.title = m.date + ', ' + m.time;
                meta.appendChild(time);
                body.appendChild(meta);
                body.appendChild(el('div', 'wchat-bubble', m.body));
                row.appendChild(body);
                list.appendChild(row);
            });
            list.scrollTop = list.scrollHeight;
        });
        lastId = messages[messages.length - 1].id;
        lastDay = messages[messages.length - 1].day;
    }

    function load(fresh) {
        var forId = contactId;
        if (!forId) return Promise.resolve();
        return getJson(urlFor(forId) + (fresh ? '' : '?after=' + lastId))
            .then(function (data) {
                if (forId !== contactId) return;   // switched person while this was loading
                if (fresh) {
                    lastId = 0;
                    lastDay = null;
                    if (!data.messages.length) {
                        placeholder('No messages yet. Say hi to ' + contactLabel + '!');
                    } else {
                        lists.forEach(function (list) { list.replaceChildren(); });
                    }
                }
                heard(data.messages.filter(function (m) { return !m.mine; }).map(function (m) { return m.id; }), fresh);
                add(data.messages);
                showError('');
                if (data.messages.length) refreshConvos();   // what was just read no longer counts as unread
                return data.messages.length;
            })
            .catch(function () {
                if (!fresh || forId !== contactId) return;
                showError('Could not load messages. Check the connection.');
                placeholder('Could not load messages. Check the connection.');
            });
    }

    function scheduleThread(reset) {
        clearTimeout(threadTimer);
        if (reset) threadDelay = FAST_THREAD;
        if (!contactId || !isOpen()) return;
        threadTimer = setTimeout(function () {
            // Off screen the open chat waits (reading it would mark messages read unseen); the chat list keeps checking
            if (polling || document.hidden) {
                if (document.hidden) threadDelay = HIDDEN;
                return scheduleThread(false);
            }
            polling = true;
            load(false).then(function (count) {
                polling = false;
                threadDelay = nextDelay(threadDelay, count > 0, FAST_THREAD, SLOW_THREAD);
                scheduleThread(false);
            }, function () {
                polling = false;
                threadDelay = nextDelay(threadDelay, false, FAST_THREAD, SLOW_THREAD);
                scheduleThread(false);
            });
        }, threadDelay);
    }

    function scheduleList(reset) {
        clearTimeout(listTimer);
        if (reset) listDelay = FAST_LIST;
        listTimer = setTimeout(function () {
            refreshConvos().then(function (changed) {
                listDelay = nextDelay(listDelay, changed, FAST_LIST, SLOW_LIST);
                scheduleList(false);
            });
        }, listDelay);
    }

    // Someone is using the chat: check quickly again
    function wakeUp() {
        if (threadDelay > FAST_THREAD) scheduleThread(true);
        if (listDelay > FAST_LIST) scheduleList(true);
    }

    function send(form) {
        var input = form.querySelector('[data-wchat-input]');
        var button = form.querySelector('button[type="submit"]');
        var text = input.value.trim();
        if (!text || !contactId) return;
        button.disabled = true;
        fetch(urlFor(contactId), {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify({ body: text })
        })
            .then(function (r) {
                if (r.status === 419) throw new Error('Your session expired. Reload the page and sign in again.');
                if (r.status === 429) throw new Error('Sending too fast. Wait a moment, then try again.');
                if (!r.ok) throw new Error('Message not sent. Try again.');
                return r.json();
            })
            .then(function () {
                input.value = '';
                showError('');
                load(false);   // picks up the new message (and any reply) in order
                scheduleThread(true);
                scheduleList(true);
            })
            .catch(function (e) { showError(e.message); })
            .finally(function () { button.disabled = false; input.focus(); });
    }

    all('[data-wchat-form]').forEach(function (form) {
        form.addEventListener('submit', function (e) { e.preventDefault(); send(form); });
        form.addEventListener('input', wakeUp);   // typing: a reply is likely on its way
    });

    // ---- The chat list ----
    function convoItem(c) {
        var li = el('li');
        var b = el('button', 'wchat-convo' + (c.unread ? ' is-unread' : '') + (String(c.id) === contactId ? ' is-active' : ''));
        b.type = 'button';
        b.dataset.wchatChat = c.id;
        b.dataset.name = c.name;
        b.dataset.role = c.role || '';
        b.appendChild(el('span', 'wchat-avatar wchat-avatar--them', initials(c.name)));
        var text = el('span', 'wchat-convo-text');
        var top = el('span', 'wchat-convo-top');
        top.appendChild(el('span', 'wchat-convo-name', c.name));
        var t = el('time', 'wchat-convo-time', whenLabel(c.last));
        t.dateTime = c.last.day;
        t.title = c.last.date + ', ' + c.last.time;
        top.appendChild(t);
        text.appendChild(top);
        var bottom = el('span', 'wchat-convo-bottom');
        bottom.appendChild(el('span', 'wchat-convo-last', (c.last.mine ? 'You: ' : '') + c.last.body));
        if (c.unread) bottom.appendChild(el('span', 'wchat-convo-count', c.unread > 9 ? '9+' : String(c.unread)));
        text.appendChild(bottom);
        b.appendChild(text);
        b.setAttribute('aria-label', c.name + (c.role ? ', ' + c.role : '') + (c.unread ? ', ' + c.unread + ' unread' : ''));
        li.appendChild(b);
        return li;
    }

    function renderConvos(force) {
        var key = JSON.stringify([convoData, contactId, manilaDay(0)]);
        if (!force && key === lastConvos) return false;   // unchanged: keep the list (and keyboard focus) as it is
        lastConvos = key;
        var started = convoData.filter(function (c) { return c.last; });
        convoLists.forEach(function (ul) {
            if (!started.length) {
                ul.replaceChildren(el('li', 'wchat-convos-note', 'No chats yet. Tap New chat to start one.'));
                return;
            }
            ul.replaceChildren.apply(ul, started.map(convoItem));
        });
        setBadges(convoData.reduce(function (n, c) { return n + (c.unread || 0); }, 0));
        return true;
    }

    function refreshConvos() {
        return getJson(root.dataset.wchatConvosUrl)
            .then(function (data) {
                convoData = data.conversations || [];
                heard(convoData.filter(function (c) { return c.last && !c.last.mine; }).map(function (c) { return c.last.id; }), false);
                return renderConvos(false);
            })
            .catch(function () {
                if (!lastConvos) {
                    convoLists.forEach(function (ul) {
                        ul.replaceChildren(el('li', 'wchat-convos-note', 'Could not load chats. Check the connection.'));
                    });
                }
                return false;
            });
    }

    // ---- Screens: chat list, New chat (people), conversation ----
    function filterPeople() {
        var q = search.value.trim().toLowerCase();
        var shown = 0;
        all('[data-wchat-find]').forEach(function (li) {
            var hit = !q || li.dataset.wchatFind.indexOf(q) !== -1;
            li.hidden = !hit;
            if (hit) shown++;
        });
        one('[data-wchat-no-match]').hidden = shown > 0;
    }

    function showPicker(on) {
        picker.hidden = !on;
        sideChats.hidden = on;
        sheetConvos.hidden = on;
        if (on) {
            sheet.classList.remove('is-thread');
            search.value = '';
            filterPeople();
        }
    }

    function focusPicker() {
        setTimeout(function () {
            if (hasHover()) search.focus(); else modal.focus();
        }, 0);
    }

    // The shared modal code in app.js focuses the first field once a modal opens.
    // This runs just after it: desktops get the message box, phones get the sheet itself (no keyboard popping up).
    function focusComposer() {
        setTimeout(function () {
            var input = modal.querySelector('[data-wchat-input]');
            if (contactId && input && input.offsetParent && hasHover()) input.focus();
            else modal.focus();
        }, 0);
    }

    function openChat(id, name, role) {
        contactId = String(id);
        contactLabel = name;
        showPicker(false);
        threadEmpty.hidden = true;
        thread.hidden = false;
        sheet.classList.add('is-thread');
        one('[data-wchat-thread-name]').textContent = name;
        one('[data-wchat-thread-role]').textContent = role || '';
        one('[data-wchat-thread-initials]').textContent = initials(name);
        showError('');
        placeholder('Loading...');
        renderConvos(true);
        load(true);
        scheduleThread(true);
        if (isOpen()) focusComposer(); else showModal();
    }

    function closeChat() {
        contactId = null;
        contactLabel = '';
        thread.hidden = true;
        threadEmpty.hidden = false;
        sheet.classList.remove('is-thread');
        renderConvos(true);
    }

    // A chat, in the Home card or in the sheet
    convoLists.forEach(function (ul) {
        ul.addEventListener('click', function (e) {
            var b = e.target.closest('[data-wchat-chat]');
            if (b) openChat(b.dataset.wchatChat, b.dataset.name, b.dataset.role);
        });
    });
    // New chat: the list of people to pick from
    document.querySelectorAll('[data-wchat-new]').forEach(function (b) {
        b.addEventListener('click', function () {
            showPicker(true);
            if (isOpen()) focusPicker(); else showModal();
        });
    });
    one('[data-wchat-people]').addEventListener('click', function (e) {
        var b = e.target.closest('[data-wchat-pick]');
        if (b) openChat(b.dataset.wchatPick, b.dataset.name, b.dataset.role);
    });
    search.addEventListener('input', filterPeople);
    search.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        var first = picker.querySelector('[data-wchat-find]:not([hidden]) [data-wchat-pick]');
        if (first) first.click();
    });
    one('[data-wchat-picker-close]').addEventListener('click', function () { showPicker(false); });
    one('[data-wchat-back]').addEventListener('click', closeChat);

    modal.addEventListener('show.bs.modal', function () {
        refreshConvos();
        scheduleList(true);
    });
    modal.addEventListener('shown.bs.modal', function () {
        scheduleThread(true);   // starts once the sheet is open (a chat picked before it opened waits for this)
        lists.forEach(function (list) { list.scrollTop = list.scrollHeight; });
        if (!picker.hidden) focusPicker(); else focusComposer();
    });
    modal.addEventListener('hidden.bs.modal', function () {
        clearTimeout(threadTimer);
        showPicker(false);
        closeChat();
        refreshConvos();
    });

    // Coming back to the tab: catch up at once
    document.addEventListener('visibilitychange', function () {
        if (document.hidden) return;
        refreshConvos();
        scheduleList(true);
        if (contactId && isOpen()) load(false);
        scheduleThread(true);
    });

    refreshConvos();
    scheduleList(true);
})();
</script>
@endpush
@endonce
