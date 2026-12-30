{{--
    Comment inbox: conversation list on the left, open conversation on the right
    (one at a time on phones).
    Own CSS on purpose: the admin panel CSS does not scan this view.
--}}
@php
    use App\Enums\CommentPlatform;
    use App\Enums\CommentThreadStatus;
    use App\Filament\Pages\Comments;

    $isPending = $status === CommentThreadStatus::Pending->value;
    $visibleThreads = $this->threads->take($limit);
    $thread = $this->thread;
    $initial = fn (?string $name) => mb_strtoupper(mb_substr(ltrim((string) $name, '@') ?: '?', 0, 1));
@endphp

<x-filament-panels::page>
    <style>
        .ci { --ci-line: rgba(127,127,127,.22); --ci-soft: rgba(127,127,127,.09); --ci-card: #fff; --ci-accent: #2563eb; --ci-accent-soft: rgba(37,99,235,.09); display: grid; gap: 14px; font-size: 14px; line-height: 1.45 }
        .dark .ci { --ci-card: #18181b; --ci-accent: #60a5fa; --ci-accent-soft: rgba(96,165,250,.14) }
        .ci button { cursor: pointer }
        .ci-filters { display: grid; gap: 12px }
        .ci-row { display: flex; align-items: center; gap: 8px; flex-wrap: wrap }
        .ci-tabs { display: flex; gap: 4px; border-bottom: 1px solid var(--ci-line); overflow-x: auto }
        .ci-tab { padding: 9px 14px; font-weight: 600; white-space: nowrap; border-bottom: 2px solid transparent; margin-bottom: -1px; opacity: .7 }
        .ci-tab[aria-pressed=true] { opacity: 1; border-color: var(--ci-accent); color: var(--ci-accent) }
        .ci-count { display: inline-block; min-width: 20px; padding: 0 6px; margin-left: 4px; border-radius: 99px; background: var(--ci-soft); font-size: 12px; text-align: center }
        .ci-chip { padding: 6px 12px; border-radius: 99px; border: 1px solid var(--ci-line); background: var(--ci-card); white-space: nowrap }
        .ci-chip[aria-pressed=true] { border-color: var(--ci-accent); background: var(--ci-accent-soft); color: var(--ci-accent); font-weight: 600 }
        .ci-search { flex: 1 1 200px; min-width: 0; padding: 8px 12px; border-radius: 8px; border: 1px solid var(--ci-line); background: var(--ci-card); font-size: 14px }
        .ci-panes { display: grid; gap: 14px; grid-template-columns: minmax(0,1fr) }
        .ci-pane { background: var(--ci-card); border: 1px solid var(--ci-line); border-radius: 12px; overflow: hidden; min-width: 0 }
        .ci-bulk { padding: 10px 12px; border-bottom: 1px solid var(--ci-line); background: var(--ci-soft) }
        .ci-item { display: flex; align-items: stretch; border-bottom: 1px solid var(--ci-line) }
        .ci-item:last-child { border-bottom: 0 }
        .ci-item[data-open=true] { background: var(--ci-accent-soft) }
        .ci-check { display: flex; align-items: center; padding: 0 4px 0 14px; cursor: pointer }
        .ci-check input { width: 20px; height: 20px }
        .ci-open { flex: 1; min-width: 0; display: flex; gap: 12px; padding: 12px; text-align: left }
        .ci-open:hover { background: var(--ci-soft) }
        .ci-thumb { width: 44px; height: 56px; border-radius: 8px; object-fit: cover; background: var(--ci-soft); flex-shrink: 0 }
        .ci-thumb-wide { width: 72px; height: 41px }
        .ci-body { flex: 1; min-width: 0 }
        .ci-line { display: flex; justify-content: space-between; gap: 8px }
        .ci-name { font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap }
        .ci-muted { font-size: 12px; opacity: .68 }
        .ci-clamp { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow: hidden; overflow-wrap: anywhere }
        .ci-ellipsis { overflow: hidden; text-overflow: ellipsis; white-space: nowrap }
        .ci-empty { padding: 44px 20px; text-align: center }
        .ci-head { display: flex; align-items: center; gap: 12px; padding: 12px; border-bottom: 1px solid var(--ci-line) }
        .ci-talk { display: flex; flex-direction: column; gap: 14px; padding: 16px 14px; max-height: 38vh; overflow-y: auto }
        .ci-msg { display: flex; gap: 10px; max-width: 88% }
        .ci-msg-own { align-self: flex-end; flex-direction: row-reverse }
        .ci-avatar { width: 30px; height: 30px; border-radius: 99px; flex-shrink: 0; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 700; background: var(--ci-soft) }
        .ci-msg-own .ci-avatar { background: linear-gradient(135deg,#2563eb,#7c3aed); color: #fff }
        .ci-bubble { padding: 8px 12px; border-radius: 12px; background: var(--ci-soft); white-space: pre-line; overflow-wrap: anywhere }
        .ci-msg-own .ci-bubble { background: var(--ci-accent-soft) }
        .ci-write { border-top: 1px solid var(--ci-line); padding: 12px; display: grid; gap: 10px }
        .ci-write textarea { width: 100%; min-height: 96px; padding: 10px 12px; border-radius: 10px; border: 1px solid var(--ci-line); background: transparent; font-size: 16px; resize: vertical }
        .ci-ready { display: flex; gap: 6px; overflow-x: auto; padding-bottom: 2px }
        .ci-error { color: #dc2626; font-size: 13px }
        .dark .ci-error { color: #f87171 }
        .ci-link { color: var(--ci-accent); text-decoration: underline }
        .ci :is(button, input, textarea, a):focus-visible { outline: 2px solid var(--ci-accent); outline-offset: 1px }
        @media (max-width: 1023px) {
            .ci[data-reading=true] .ci-list, .ci[data-reading=true] .ci-filters { display: none }
            .ci[data-reading=false] .ci-reader { display: none }
            .ci-talk { max-height: none }
        }
        @media (min-width: 1024px) {
            .ci-panes { grid-template-columns: minmax(320px,5fr) minmax(0,7fr); align-items: start }
            .ci-list { max-height: calc(100vh - 210px); overflow-y: auto }
            .ci-reader { position: sticky; top: 84px }
            .ci-back { display: none }
            .ci-write textarea { font-size: 14px }
        }
    </style>

    <div class="ci" data-reading="{{ $thread ? 'true' : 'false' }}" wire:poll.60s>
        <div class="ci-filters">
            <div class="ci-tabs" role="group" aria-label="Rede social">
                @foreach (CommentPlatform::cases() as $option)
                    <button type="button" class="ci-tab" wire:click="showPlatform('{{ $option->value }}')" aria-pressed="{{ $platform === $option->value ? 'true' : 'false' }}">
                        {{ $option->getLabel() }}<span class="ci-count">{{ $this->pendingByPlatform[$option->value] ?? 0 }}</span>
                    </button>
                @endforeach
            </div>

            <div class="ci-row" role="group" aria-label="Situação">
                @foreach (CommentThreadStatus::cases() as $option)
                    <button type="button" class="ci-chip" wire:click="showStatus('{{ $option->value }}')" aria-pressed="{{ $status === $option->value ? 'true' : 'false' }}">
                        {{ $option->getLabel() }} ({{ $this->totalByStatus[$option->value] ?? 0 }})
                    </button>
                @endforeach
            </div>

            <div class="ci-row">
                @if ($isPending)
                    @foreach (['all' => 'Tudo', 'talk' => 'Dúvidas e outros', 'praise' => 'Elogios'] as $value => $label)
                        <button type="button" class="ci-chip" wire:click="showKind('{{ $value }}')" aria-pressed="{{ $kind === $value ? 'true' : 'false' }}">{{ $label }}</button>
                    @endforeach
                @endif

                <input type="search" class="ci-search" wire:model.live.debounce.400ms="search" placeholder="Buscar por texto, pessoa ou publicação" aria-label="Buscar">
            </div>
        </div>

        <div class="ci-panes">
            <div class="ci-pane ci-list">
                @if ($isPending && $visibleThreads->isNotEmpty())
                    <div class="ci-bulk ci-row">
                        @if ($selected === [])
                            <button type="button" class="ci-chip" wire:click="selectVisible">Marcar os {{ min($visibleThreads->count(), Comments::THANKS_PER_BATCH) }} primeiros</button>
                            <span class="ci-muted">Marque para agradecer ou encerrar vários.</span>
                        @else
                            {{ $this->thankSelectedAction }}
                            <button type="button" class="ci-chip" wire:click="closeSelected" wire:loading.attr="disabled">Encerrar</button>
                            <button type="button" class="ci-chip" wire:click="$set('selected', [])">Desmarcar</button>
                        @endif
                    </div>
                @endif

                @forelse ($visibleThreads as $item)
                    <div class="ci-item" wire:key="thread-{{ $item->id }}" data-open="{{ $threadId === $item->id ? 'true' : 'false' }}">
                        @if ($isPending)
                            <label class="ci-check">
                                <input type="checkbox" wire:model.live="selected" value="{{ $item->id }}" aria-label="Marcar comentário de {{ $item->last_message_author }}">
                            </label>
                        @endif

                        <button type="button" class="ci-open" wire:click="openThread({{ $item->id }})">
                            @if ($item->media->thumbnail_url)
                                <img src="{{ $item->media->thumbnail_url }}" alt="" loading="lazy" referrerpolicy="no-referrer" @class(['ci-thumb', 'ci-thumb-wide' => $item->platform === CommentPlatform::Youtube])>
                            @else
                                <span @class(['ci-thumb', 'ci-thumb-wide' => $item->platform === CommentPlatform::Youtube])></span>
                            @endif

                            <span class="ci-body">
                                <span class="ci-line">
                                    <span class="ci-name">{{ $item->last_message_is_own ? 'Você' : ($item->last_message_author ?: 'Sem nome') }}</span>
                                    <span class="ci-muted" style="white-space:nowrap">{{ $item->last_message_at?->diffForHumans(short: true) }}</span>
                                </span>
                                <span class="ci-clamp">{{ $item->last_message_text ?: 'Figurinha ou GIF' }}</span>
                                <span class="ci-muted ci-ellipsis" style="display:block">{{ $item->media->title ?: 'Publicação sem legenda' }}</span>
                            </span>
                        </button>
                    </div>
                @empty
                    <div class="ci-empty">
                        <p style="font-weight:600">{{ $search !== '' || ($isPending && $kind !== 'all') ? 'Nada com esse filtro' : ($isPending ? 'Tudo respondido por aqui 🎉' : 'Nenhuma conversa') }}</p>
                        @if ($this->totalByStatus === [])
                            <p class="ci-muted">Os comentários ainda não foram lidos. Clique em "Buscar novos".</p>
                        @endif
                    </div>
                @endforelse

                @if ($this->threads->count() > $limit)
                    <div style="padding:12px;text-align:center">
                        <button type="button" class="ci-chip" wire:click="loadMore">Mostrar mais</button>
                    </div>
                @endif
            </div>

            <div class="ci-pane ci-reader">
                @if ($thread)
                    <div class="ci-head">
                        <button type="button" class="ci-chip ci-back" wire:click="openThread(null)">← Lista</button>
                        <div class="ci-body">
                            <div class="ci-name">{{ $thread->media->title ?: 'Publicação sem legenda' }}</div>
                            @if ($thread->externalUrl())
                                <a class="ci-link ci-muted" href="{{ $thread->externalUrl() }}" target="_blank" rel="noopener">Abrir no {{ $thread->platform->getLabel() }}</a>
                            @endif
                        </div>
                    </div>

                    <div class="ci-talk" wire:key="talk-{{ $thread->id }}-{{ $thread->messages->count() }}" x-init="$el.scrollTop = $el.scrollHeight">
                        @foreach ($thread->messages as $message)
                            <div @class(['ci-msg', 'ci-msg-own' => $message->is_own])>
                                <span class="ci-avatar" aria-hidden="true">{{ $message->is_own ? 'RA' : $initial($message->author_name) }}</span>
                                <div style="min-width:0">
                                    <div class="ci-muted">{{ $message->is_own ? 'Você' : ($message->author_name ?: 'Sem nome') }} · <span title="{{ $message->published_at?->format('d/m/Y H:i') }}">{{ $message->published_at?->diffForHumans() }}</span></div>
                                    <div class="ci-bubble">{{ $message->text ?: 'Figurinha ou GIF' }}</div>
                                </div>
                            </div>
                        @endforeach

                        @if ($thread->status === CommentThreadStatus::Answered && ! $thread->last_message_is_own)
                            <p class="ci-muted">A automação já respondeu essa pessoa no Direct.</p>
                        @endif
                    </div>

                    <form class="ci-write" wire:submit="sendReply" wire:key="write-{{ $thread->id }}">
                        <div class="ci-ready" role="group" aria-label="Respostas prontas">
                            @forelse ($this->savedReplies as $savedReply)
                                <button type="button" class="ci-chip" wire:click="insertSavedReply({{ $savedReply->id }})" title="{{ $savedReply->text }}">{{ $savedReply->title }}</button>
                            @empty
                                <span class="ci-muted">Dúvida que se repete? Escreva a resposta e use "Guardar como pronta".</span>
                            @endforelse
                        </div>

                        <textarea wire:model="replyText" aria-label="Resposta" placeholder="Escreva a resposta" x-on:keydown.ctrl.enter.prevent="$wire.sendReply()"></textarea>

                        @error('replyText')
                            <p class="ci-error" role="alert">{{ $message }}</p>
                        @enderror

                        <div class="ci-row">
                            <x-filament::button type="submit" icon="heroicon-m-paper-airplane" wire:target="sendReply">Responder</x-filament::button>

                            @if ($thread->status !== CommentThreadStatus::Closed && ! $thread->last_message_is_own)
                                <x-filament::button type="button" color="gray" wire:click="closeThread" wire:target="closeThread">Encerrar sem responder</x-filament::button>
                            @endif

                            <span style="margin-left:auto">{{ $this->saveReplyAction }}</span>
                        </div>
                    </form>
                @else
                    <div class="ci-empty">
                        <p style="font-weight:600">Escolha uma conversa</p>
                        <p class="ci-muted">Depois de responder, a próxima abre sozinha.</p>
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-filament-panels::page>
