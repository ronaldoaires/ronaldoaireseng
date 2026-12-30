<?php

namespace App\Filament\Pages;

use App\Enums\CommentPlatform;
use App\Enums\CommentThreadStatus;
use App\Enums\SavedReplyKind;
use App\Models\CommentThread;
use App\Models\SavedReply;
use App\Services\CommentInboxService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Throwable;
use UnitEnum;

/**
 * Inbox of Instagram and YouTube comments: shows the conversations waiting
 * for an answer and publishes it without leaving the admin.
 */
class Comments extends Page
{
    /** Thank-yous sent per click: a burst of public replies looks like spam. */
    public const THANKS_PER_BATCH = 10;

    /** Instagram posts read by the button, which must finish within a web request. */
    private const POSTS_PER_MANUAL_SYNC = 8;

    private const PAGE_SIZE = 30;

    private const REPLY_MAX_LENGTH = 2000;

    protected static ?string $slug = 'comentarios';

    protected static ?string $title = 'Comentários';

    protected static ?string $navigationLabel = 'Conversas';

    protected static string|UnitEnum|null $navigationGroup = 'Comentários';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.comments.inbox';

    #[Url(as: 'rede')]
    public string $platform = 'instagram';

    #[Url(as: 'situacao')]
    public string $status = 'pending';

    /** "all", "praise" or "talk" (everything that is not praise). */
    #[Url(as: 'tipo')]
    public string $kind = 'all';

    #[Url(as: 'busca')]
    public string $search = '';

    public ?int $threadId = null;

    public string $replyText = '';

    /** @var array<int, string> ids ticked for the bulk thank-you */
    public array $selected = [];

    public int $limit = self::PAGE_SIZE;

    public static function canAccess(): bool
    {
        // Answers go out as the owner of the accounts.
        return auth()->user()?->isSuperAdmin() ?? false;
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = CommentThread::query()->where('status', CommentThreadStatus::Pending)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Conversas para responder';
    }

    public function mount(): void
    {
        // The address bar can carry anything.
        $this->platform = (CommentPlatform::tryFrom($this->platform) ?? CommentPlatform::Instagram)->value;
        $this->status = (CommentThreadStatus::tryFrom($this->status) ?? CommentThreadStatus::Pending)->value;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sync')
                ->label('Buscar novos')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->tooltip('O site já faz isso sozinho a cada 10 minutos')
                ->action(function (CommentInboxService $inbox) {
                    $summary = $inbox->sync(CommentPlatform::from($this->platform), self::POSTS_PER_MANUAL_SYNC);
                    $this->refreshLists();

                    Notification::make()
                        ->title(match (true) {
                            $summary['errors'] !== [] => 'Nem tudo foi lido',
                            $summary['updated'] === 0 => 'Nada novo por aqui',
                            $summary['updated'] === 1 => '1 conversa atualizada',
                            default => $summary['updated'].' conversas atualizadas',
                        })
                        ->body(collect([
                            $summary['waiting'] > 0 ? 'Ainda faltam '.$summary['waiting'].' publicação(ões). Clique de novo ou espere a próxima busca automática.' : null,
                            ...array_map('e', array_unique($summary['errors'])),
                        ])->filter()->implode('<br>') ?: null)
                        ->color($summary['errors'] === [] ? 'success' : 'warning')
                        ->send();
                }),
        ];
    }

    // ─── Lists ──────────────────────────────────────────────────────

    private function platformThreads(): Builder
    {
        return CommentThread::query()->where('platform', $this->platform);
    }

    private function filteredThreads(): Builder
    {
        $search = trim($this->search);
        // The praise filter is only offered while there is something to answer.
        $kind = $this->status === CommentThreadStatus::Pending->value ? $this->kind : 'all';

        return $this->platformThreads()
            ->where('status', $this->status)
            ->when($kind === 'praise', fn (Builder $query) => $query->where('is_praise', true))
            ->when($kind === 'talk', fn (Builder $query) => $query->where('is_praise', false))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereHas('messages', fn (Builder $query) => $query->whereLike('text', "%{$search}%")->orWhereLike('author_name', "%{$search}%"))
                ->orWhereHas('media', fn (Builder $query) => $query->whereLike('title', "%{$search}%"))))
            ->orderByDesc('last_message_at')
            ->orderByDesc('id');
    }

    /**
     * One extra row tells whether there is more to load.
     *
     * @return Collection<int, CommentThread>
     */
    #[Computed]
    public function threads(): Collection
    {
        return $this->filteredThreads()->with('media')->limit($this->limit + 1)->get();
    }

    #[Computed]
    public function thread(): ?CommentThread
    {
        return $this->threadId === null
            ? null
            : $this->platformThreads()->with(['media', 'messages'])->find($this->threadId);
    }

    /**
     * @return array<string, int> pending conversations by platform
     */
    #[Computed]
    public function pendingByPlatform(): array
    {
        return CommentThread::query()
            ->where('status', CommentThreadStatus::Pending)
            ->toBase()
            ->selectRaw('platform, count(*) as total')
            ->groupBy('platform')
            ->pluck('total', 'platform')
            ->all();
    }

    /**
     * @return array<string, int> conversations of this platform by status
     */
    #[Computed]
    public function totalByStatus(): array
    {
        return $this->platformThreads()
            ->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();
    }

    /**
     * @return Collection<int, SavedReply>
     */
    #[Computed]
    public function savedReplies(): Collection
    {
        return SavedReply::query()->ofKind(SavedReplyKind::Answer)->get();
    }

    private function refreshLists(): void
    {
        unset($this->threads, $this->thread, $this->pendingByPlatform, $this->totalByStatus);
    }

    // ─── Navigation ─────────────────────────────────────────────────

    public function showPlatform(string $platform): void
    {
        $this->platform = (CommentPlatform::tryFrom($platform) ?? CommentPlatform::Instagram)->value;
        $this->backToStart();
    }

    public function showStatus(string $status): void
    {
        $this->status = (CommentThreadStatus::tryFrom($status) ?? CommentThreadStatus::Pending)->value;
        $this->backToStart();
    }

    public function showKind(string $kind): void
    {
        $this->kind = $kind;
        $this->backToStart();
    }

    public function updatedSearch(): void
    {
        $this->backToStart();
    }

    private function backToStart(): void
    {
        $this->reset('threadId', 'replyText', 'selected', 'limit');
        $this->refreshLists();
    }

    public function loadMore(): void
    {
        $this->limit += self::PAGE_SIZE;
    }

    public function openThread(?int $threadId): void
    {
        $this->threadId = $threadId;
        unset($this->thread);
        $this->replyText = $this->startingText();
        $this->resetErrorBag();
    }

    /**
     * Answers land at the end of the conversation, so the person must be
     * mentioned to be notified. On YouTube this only matters after the first reply.
     */
    private function startingText(): string
    {
        $needsMention = $this->thread !== null
            && ($this->thread->platform === CommentPlatform::Instagram || $this->thread->messages->count() > 1);

        return $needsMention && $this->thread->mention() !== '' ? $this->thread->mention().' ' : '';
    }

    /**
     * The conversation right below the given one, or the first one left.
     */
    private function nextThreadId(int $threadId): ?int
    {
        $ids = $this->threads->modelKeys();
        $position = array_search($threadId, $ids, true);

        return $position === false ? null : ($ids[$position + 1] ?? $ids[$position - 1] ?? null);
    }

    // ─── Answering ──────────────────────────────────────────────────

    public function sendReply(CommentInboxService $inbox): void
    {
        $this->validate(
            ['replyText' => ['required', 'string', 'max:'.self::REPLY_MAX_LENGTH]],
            [
                'replyText.required' => 'Escreva a resposta.',
                'replyText.max' => 'A resposta pode ter até :max caracteres.',
            ],
        );

        $thread = $this->thread;

        if ($thread === null) {
            return;
        }

        $text = trim($this->replyText);

        // Only the pre-filled handle, nothing written yet.
        if ($text === $thread->mention()) {
            $this->addError('replyText', 'Escreva a resposta.');

            return;
        }

        $nextThreadId = $this->nextThreadId($thread->id);

        try {
            $inbox->reply($thread, $text);
        } catch (Throwable $exception) {
            report($exception);

            Notification::make()
                ->title('A resposta não foi publicada')
                ->body(e($inbox->describe($exception)))
                ->danger()
                ->persistent()
                ->send();

            return;
        }

        Notification::make()->title('Resposta publicada')->success()->send();

        $this->leaveThread($thread, $nextThreadId);
    }

    public function closeThread(): void
    {
        if ($this->thread === null) {
            return;
        }

        $thread = $this->thread;
        $nextThreadId = $this->nextThreadId($thread->id);
        $thread->close();

        Notification::make()
            ->title('Conversa encerrada')
            ->body('Ela volta sozinha se a pessoa escrever de novo.')
            ->success()
            ->send();

        $this->leaveThread($thread, $nextThreadId);
    }

    /**
     * Moves on to the next conversation when this one has left the current list.
     */
    private function leaveThread(CommentThread $thread, ?int $nextThreadId): void
    {
        $this->selected = array_values(array_diff($this->selected, [(string) $thread->id]));
        $this->refreshLists();
        $this->openThread($thread->status->value === $this->status ? $thread->id : $nextThreadId);
    }

    public function insertSavedReply(int $savedReplyId): void
    {
        $savedReply = SavedReply::query()->ofKind(SavedReplyKind::Answer)->find($savedReplyId);

        if ($savedReply === null || $this->thread === null) {
            return;
        }

        $mention = $this->thread->mention();
        $written = trim($this->replyText);
        $text = $savedReply->render($mention);

        // Nothing written yet: the ready answer takes over, without naming the person twice.
        $this->replyText = match (true) {
            $written !== '' && $written !== $mention => $written."\n".$text,
            $savedReply->mentionsUser() => $text,
            default => trim($this->startingText().$text),
        };
    }

    public function saveReplyAction(): Action
    {
        return Action::make('saveReply')
            ->label('Guardar como pronta')
            ->icon(Heroicon::OutlinedBookmark)
            ->link()
            ->color('gray')
            ->modalHeading('Guardar como resposta pronta')
            ->modalDescription('O texto que você escreveu fica disponível para usar em outras conversas.')
            ->modalSubmitActionLabel('Guardar')
            ->schema([
                TextInput::make('title')
                    ->label('Nome')
                    ->placeholder('Ex: Traço do concreto magro')
                    ->required()
                    ->maxLength(80),
            ])
            ->action(function (array $data) {
                $mention = $this->thread?->mention() ?? '';
                $text = trim($this->replyText);

                // Keeps the text reusable: the handle becomes the placeholder.
                if ($mention !== '') {
                    $text = str_replace($mention, SavedReply::USERNAME_PLACEHOLDER, $text);
                }

                if (in_array($text, ['', SavedReply::USERNAME_PLACEHOLDER], true)) {
                    Notification::make()->title('Escreva a resposta antes de guardar')->warning()->send();

                    return;
                }

                SavedReply::create([
                    'kind' => SavedReplyKind::Answer,
                    'title' => $data['title'],
                    'text' => $text,
                    'sort_order' => (int) SavedReply::query()->max('sort_order') + 1,
                ]);

                unset($this->savedReplies);

                Notification::make()->title('Resposta pronta guardada')->success()->send();
            });
    }

    // ─── Bulk actions ───────────────────────────────────────────────

    /**
     * @return Collection<int, CommentThread>
     */
    private function selectedThreads(): Collection
    {
        return $this->platformThreads()
            ->where('status', CommentThreadStatus::Pending)
            ->whereKey($this->selected)
            ->orderBy('last_message_at')
            ->get();
    }

    public function selectVisible(): void
    {
        $this->selected = $this->threads
            ->take(min($this->limit, self::THANKS_PER_BATCH))
            ->map(fn (CommentThread $thread) => (string) $thread->id)
            ->all();
    }

    public function thankSelectedAction(): Action
    {
        return Action::make('thankSelected')
            ->label(fn () => 'Agradecer ('.count($this->selected).')')
            ->icon(Heroicon::OutlinedHeart)
            ->disabled(fn () => $this->selected === [])
            ->requiresConfirmation()
            ->modalHeading('Agradecer os comentários marcados?')
            ->modalDescription('Cada pessoa recebe um dos seus textos de agradecimento, sorteado. As respostas são públicas. Vão até '.self::THANKS_PER_BATCH.' por vez, para a rede não tratar como spam.')
            ->modalSubmitActionLabel('Publicar agradecimentos')
            ->action(function (CommentInboxService $inbox) {
                $variations = SavedReply::query()->ofKind(SavedReplyKind::Thanks)->get();

                if ($variations->isEmpty()) {
                    Notification::make()
                        ->title('Nenhum texto de agradecimento cadastrado')
                        ->body('Cadastre em Respostas prontas.')
                        ->warning()
                        ->send();

                    return;
                }

                $threads = $this->selectedThreads()->take(self::THANKS_PER_BATCH);
                $result = $inbox->thank($threads, $variations);

                $done = $threads->take($result['sent'])->map(fn (CommentThread $thread) => (string) $thread->id)->all();
                $this->selected = array_values(array_diff($this->selected, $done));
                $this->refreshLists();
                $this->openThread(null);

                Notification::make()
                    ->title($result['sent'] === 1 ? '1 agradecimento publicado' : $result['sent'].' agradecimentos publicados')
                    ->body($result['error'] !== null ? 'Parou aqui: '.e($result['error']) : null)
                    ->color($result['error'] === null ? 'success' : 'warning')
                    ->send();
            });
    }

    public function closeSelected(): void
    {
        $threads = $this->selectedThreads();
        $threads->each->close();

        $this->selected = [];
        $this->refreshLists();
        $this->openThread(null);

        Notification::make()
            ->title($threads->count() === 1 ? '1 conversa encerrada' : $threads->count().' conversas encerradas')
            ->success()
            ->send();
    }
}
