<?php

namespace App\Filament\Resources\InstagramAutomations\Schemas;

use App\Enums\InstagramMatchType;
use App\Models\InstagramAutomation;
use App\Services\InstagramService;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

class InstagramAutomationForm
{
    /** Instagram caps the text of a message with a button at 640 characters. */
    private const DM_MAX_LENGTH = 640;

    /**
     * Starting set of public replies: varied wording (less spam-like), they
     * point to the Direct, warn about message requests and invite a reply,
     * which also opens the 24h conversation window.
     */
    public const DEFAULT_PUBLIC_REPLIES = [
        '{usuario}, acabei de te mandar no Direct! 📩',
        'Pronto, {usuario}! O link já está no seu Direct. Depois me conta o que achou 😉',
        'Enviado, {usuario}! Se não aparecer, confere em "Solicitações de mensagem".',
        '{usuario}, te mandei por mensagem! Qualquer dúvida, me responde por lá 👷',
        'Já está no seu Direct, {usuario}! Aproveita e salva o post para consultar na obra 🔖',
    ];

    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(['default' => 1, 'lg' => 3])
                ->columnSpanFull()
                ->components([
                    Group::make()
                        ->columnSpan(['lg' => 2])
                        ->components(self::mainSections()),

                    Group::make()
                        ->columnSpan(['lg' => 1])
                        ->components([
                            Section::make('Prévia no Direct')
                                ->description('Como a pessoa recebe a mensagem.')
                                ->components([
                                    View::make('filament.instagram.direct-preview')
                                        ->viewData(fn (Get $get) => self::previewData($get)),
                                ]),
                        ]),
                ]),
        ]);
    }

    /**
     * @return array<int, Section>
     */
    private static function mainSections(): array
    {
        return [
            Section::make('Automação')
                ->columns(2)
                ->components([
                    TextInput::make('name')
                        ->label('Nome')
                        ->placeholder('Ex: Ebook no reels da sapata')
                        ->helperText('Só para você identificar no painel.')
                        ->required()
                        ->maxLength(120),

                    Toggle::make('is_active')
                        ->label('Ativa')
                        ->helperText('Desligada, os comentários são ignorados.')
                        ->default(true)
                        ->inline(false),
                ]),

            Section::make('Publicação acompanhada')
                ->components([
                    self::mediaSelect()
                        ->placeholder('Qualquer publicação')
                        ->helperText(fn () => app(InstagramService::class)->isConfigured()
                            ? 'Mostra suas 50 publicações mais recentes. Em branco, vale para todas as publicações.'
                            : 'Preencha as chaves do Instagram no .env para listar suas publicações.'),
                ]),

            Section::make('Gatilho')
                ->components([
                    TagsInput::make('keywords')
                        ->label('Palavras-chave')
                        ->placeholder('Digite e aperte Enter')
                        ->helperText('Maiúsculas, acentos e pontuação são ignorados: "Link!" vale como "link".')
                        ->splitKeys(['Tab', ','])
                        ->required(),

                    Radio::make('match_type')
                        ->label('Como comparar')
                        ->options(InstagramMatchType::class)
                        ->default(InstagramMatchType::Contains)
                        ->required(),
                ]),

            Section::make('Mensagem no Direct')
                ->components([
                    Textarea::make('dm_message')
                        ->label('Mensagem')
                        ->placeholder('Oi {usuario}! Aqui está o link do ebook que você pediu:')
                        ->helperText('Use {usuario} para colocar o @ da pessoa. O link vai numa linha separada no fim.')
                        ->required()
                        ->maxLength(self::DM_MAX_LENGTH)
                        ->rows(5)
                        ->live(onBlur: true),

                    TextInput::make('link_url')
                        ->label('Link de destino')
                        ->placeholder('https://ronaldoaires.eng.br/ebooks/...')
                        ->helperText('Opcional. Vai num botão abaixo da mensagem, que passa pelo seu site para contar o clique.')
                        ->url()
                        ->maxLength(1000)
                        ->live(onBlur: true),

                    TextInput::make('link_button_label')
                        ->label('Texto do botão')
                        ->placeholder(InstagramAutomation::DEFAULT_LINK_BUTTON_LABEL)
                        ->helperText('Até 20 caracteres. Ex: Baixar o ebook, Ver a planilha.')
                        ->maxLength(20)
                        ->visible(fn (Get $get) => filled($get('link_url')))
                        ->live(onBlur: true),
                ]),

            Section::make('Resposta pública')
                ->description('Resposta no próprio comentário, visível para todos.')
                ->components([
                    Toggle::make('reply_publicly')
                        ->label('Responder também ao comentário público')
                        ->live()
                        // Turning it on with no texts yet fills in the suggested replies.
                        ->afterStateUpdated(function (bool $state, Get $get, Set $set) {
                            if ($state && self::repeaterTexts($get('public_replies')) === []) {
                                // A simple repeater keeps each item internally as [uuid => ['reply' => text]].
                                $set('public_replies', collect(self::DEFAULT_PUBLIC_REPLIES)
                                    ->mapWithKeys(fn (string $reply) => [(string) Str::uuid() => ['reply' => $reply]])
                                    ->all());
                            }
                        }),

                    Repeater::make('public_replies')
                        ->label('Versões da resposta')
                        ->helperText('Uma é sorteada a cada vez, para o Instagram não tratar como spam. As 5 sugestões podem ser editadas. {usuario} também funciona aqui.')
                        ->simple(
                            TextInput::make('reply')
                                ->placeholder('Ex: Te mandei no Direct, {usuario}!')
                                ->required()
                                ->maxLength(300),
                        )
                        ->addActionLabel('Adicionar versão')
                        ->minItems(1)
                        ->visible(fn (Get $get) => (bool) $get('reply_publicly'))
                        ->required(fn (Get $get) => (bool) $get('reply_publicly'))
                        ->live(onBlur: true),
                ]),
        ];
    }

    /**
     * Post picker shared by the form and the "Duplicar" action of the list.
     */
    public static function mediaSelect(): Select
    {
        return Select::make('media_id')
            ->label('Post ou reels')
            ->options(fn (?InstagramAutomation $record) => self::mediaOptions($record))
            ->allowHtml()
            ->searchable()
            ->native(false);
    }

    /**
     * Post options with thumbnail, date and the start of the caption. The
     * post saved on the record is kept even when it is no longer recent.
     *
     * @return array<string, string>
     */
    private static function mediaOptions(?InstagramAutomation $record): array
    {
        $instagram = app(InstagramService::class);
        $options = [];

        if ($instagram->isConfigured()) {
            try {
                foreach ($instagram->recentMedia() as $media) {
                    $options[$media['id']] = self::mediaLabel(
                        $media['thumbnail_url'],
                        $media['caption'],
                        $media['media_product_type'] === 'REELS' ? 'Reels' : 'Post',
                        $media['timestamp'],
                    );
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        if (filled($record?->media_id) && ! isset($options[$record->media_id])) {
            $options[$record->media_id] = self::mediaLabel($record->media_thumbnail_url, $record->media_caption, 'Publicação', null);
        }

        return $options;
    }

    private static function mediaLabel(?string $thumbnailUrl, ?string $caption, string $type, ?string $timestamp): string
    {
        $date = $timestamp ? Carbon::parse($timestamp)->timezone(config('app.timezone'))->format('d/m/Y') : null;
        $text = Str::limit(Str::squish((string) $caption), 70) ?: 'Sem legenda';

        $image = $thumbnailUrl
            ? '<img src="'.e($thumbnailUrl).'" alt="" style="width:40px;height:40px;object-fit:cover;border-radius:6px;flex-shrink:0" referrerpolicy="no-referrer">'
            : '<span style="width:40px;height:40px;border-radius:6px;background:#e5e7eb;flex-shrink:0"></span>';

        return '<span style="display:flex;align-items:center;gap:10px">'.$image
            .'<span><strong>'.e($type).($date ? ' · '.e($date) : '').'</strong><br>'
            .'<span style="opacity:.75">'.e($text).'</span></span></span>';
    }

    /**
     * @return array{directMessage: string, buttonLabel: ?string, buttonUrl: ?string, publicReply: ?string}
     */
    private static function previewData(Get $get): array
    {
        $draft = new InstagramAutomation([
            'dm_message' => (string) $get('dm_message'),
            'link_url' => $get('link_url'),
            'link_button_label' => $get('link_button_label'),
            'reply_publicly' => (bool) $get('reply_publicly'),
            'public_replies' => self::repeaterTexts($get('public_replies')),
        ]);

        $exampleUsername = 'seguidor.exemplo';

        return [
            'directMessage' => $draft->directMessageBody($exampleUsername),
            'buttonLabel' => $draft->hasLink() ? $draft->linkButtonLabel() : null,
            // An example token, so the preview shows the real short link format.
            'buttonUrl' => $draft->trackedLinkUrl('Ab3dE5gH7j'),
            'publicReply' => $draft->randomPublicReply($exampleUsername),
        ];
    }

    /**
     * While the form is being filled, a simple repeater item can arrive as
     * an array (["reply" => "..."]) instead of a plain string.
     *
     * @return array<int, string>
     */
    private static function repeaterTexts(mixed $items): array
    {
        return collect(is_array($items) ? $items : [])
            ->map(fn ($item) => is_array($item) ? ($item['reply'] ?? reset($item)) : $item)
            ->filter(fn ($text) => is_string($text) && filled($text))
            ->values()
            ->all();
    }

    /**
     * Copies caption, thumbnail and link of the chosen post onto the record,
     * so the admin list still shows them after the post leaves the API list.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function withMediaSnapshot(array $data): array
    {
        $data['keywords'] = array_values(array_unique(array_filter(array_map('trim', $data['keywords'] ?? []))));

        if (! ($data['reply_publicly'] ?? false)) {
            $data['public_replies'] = null;
        }

        if (blank($data['media_id'] ?? null)) {
            return array_merge($data, ['media_id' => null, 'media_caption' => null, 'media_thumbnail_url' => null, 'media_permalink' => null]);
        }

        try {
            $media = app(InstagramService::class)->findRecentMedia((string) $data['media_id']);
        } catch (Throwable $exception) {
            report($exception);
            $media = null;
        }

        if ($media !== null) {
            $data['media_caption'] = Str::limit((string) $media['caption'], 490);
            $data['media_thumbnail_url'] = $media['thumbnail_url'];
            $data['media_permalink'] = $media['permalink'];
        }

        return $data;
    }
}
