<?php

namespace App\Filament\Resources\YoutubeAutomations\Schemas;

use App\Enums\YoutubeMatchType;
use App\Models\YoutubeAutomation;
use App\Services\YoutubeService;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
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

class YoutubeAutomationForm
{
    /** YouTube allows up to 10,000 characters; short replies look less like spam. */
    private const REPLY_MAX_LENGTH = 500;

    /**
     * Starting set of replies: ten different wordings, so YouTube does not
     * see the same text over and over and hold the replies for review.
     */
    public const DEFAULT_REPLIES = [
        '{usuario}, aqui está o link que você pediu: {link}',
        'Opa, {usuario}! Segue o link 👇 {link}',
        'Pronto, {usuario}! É só acessar: {link}',
        '{usuario}, tá na mão! {link} Depois me conta o que achou 😉',
        'Valeu pelo comentário, {usuario}! O link é este: {link}',
        'Aqui está, {usuario}: {link} Qualquer dúvida, comenta aqui 👷',
        '{usuario}, segue o material: {link}',
        'Fala, {usuario}! Link liberado: {link}',
        'Obrigado por assistir, {usuario}! Acesse aqui: {link}',
        '{usuario}, deixei o link aqui pra você: {link} Boa obra! 🏗️',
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
                            Section::make('Prévia no YouTube')
                                ->description('Como a resposta aparece embaixo do comentário.')
                                ->components([
                                    View::make('filament.youtube.reply-preview')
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
                        ->placeholder('Ex: Ebook no short da sapata')
                        ->helperText('Só para você identificar no painel.')
                        ->required()
                        ->maxLength(120),

                    Toggle::make('is_active')
                        ->label('Ativa')
                        ->helperText('Só responde comentários feitos depois de ativar.')
                        ->default(true)
                        ->inline(false),
                ]),

            Section::make('Vídeo acompanhado')
                ->components([
                    self::videoSelect()
                        ->helperText(fn () => app(YoutubeService::class)->isConfigured()
                            ? 'Mostra seus 50 vídeos mais recentes.'
                            : 'Preencha as chaves do YouTube no .env para listar seus vídeos.'),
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
                        ->options(YoutubeMatchType::class)
                        ->default(YoutubeMatchType::Contains)
                        ->required(),
                ]),

            Section::make('Resposta no comentário')
                ->description('O YouTube não tem Direct: a resposta é pública, embaixo do comentário da pessoa.')
                ->components([
                    TextInput::make('link_url')
                        ->label('Link de destino')
                        ->placeholder('https://ronaldoaires.eng.br/ebooks/...')
                        ->helperText('Opcional. Vai na resposta como um link curto do seu site, que conta o clique.')
                        ->url()
                        ->maxLength(1000)
                        ->live(onBlur: true),

                    Grid::make(['default' => 1, 'md' => 2])
                        ->visible(fn (Get $get) => filled($get('link_url')))
                        ->components([
                            self::linkSlugInput()
                                ->placeholder('sapata')
                                ->helperText('Nos Shorts o YouTube não deixa clicar em links. Com um apelido, a resposta leva um link fácil de digitar. Em branco, vai o link com código, que é clicável em vídeos longos.'),

                            TextInput::make('link_hint')
                                ->label('Aviso depois do link curto')
                                ->placeholder(YoutubeAutomation::DEFAULT_LINK_HINT)
                                ->helperText('Em branco, usa o texto do exemplo.')
                                ->maxLength(150)
                                ->visible(fn (Get $get) => filled($get('link_slug')))
                                ->live(onBlur: true),
                        ]),

                    Repeater::make('replies')
                        ->label('Versões da resposta')
                        ->helperText('Uma é sorteada a cada vez, para o YouTube não tratar como spam. Use {usuario} para o nome da pessoa e {link} para o link (sem {link}, ele vai no fim).')
                        ->simple(
                            TextInput::make('reply')
                                ->placeholder('Ex: {usuario}, aqui está o link: {link}')
                                ->required()
                                ->maxLength(self::REPLY_MAX_LENGTH),
                        )
                        ->default(fn () => self::DEFAULT_REPLIES)
                        ->addActionLabel('Adicionar versão')
                        ->minItems(1)
                        ->required()
                        ->live(onBlur: true),
                ]),
        ];
    }

    /**
     * Video picker shared by the form and the "Duplicar" action of the list.
     */
    public static function videoSelect(): Select
    {
        return Select::make('video_id')
            ->label('Vídeo ou Short')
            ->options(fn (?YoutubeAutomation $record) => self::videoOptions($record))
            ->allowHtml()
            ->searchable()
            ->native(false)
            ->required();
    }

    /**
     * Short link field shared by the form and the "Duplicar" action of the list.
     */
    public static function linkSlugInput(): TextInput
    {
        return TextInput::make('link_slug')
            ->label('Link curto (para Shorts)')
            ->prefix(fn () => preg_replace('#^https?://(www\.)?#', '', rtrim(url('/y'), '/')).'/')
            ->maxLength(YoutubeAutomation::LINK_SLUG_MAX_LENGTH)
            ->regex('/^[A-Za-z0-9-]+$/')
            ->validationMessages(['regex' => 'Use só letras, números e hífen.'])
            ->unique(ignoreRecord: true)
            // "Sapata Ebook" becomes "sapata-ebook" as soon as the field loses focus.
            ->afterStateUpdated(fn (?string $state, Set $set) => $set('link_slug', YoutubeAutomation::normalizeSlug($state)))
            ->live(onBlur: true);
    }

    /**
     * Video options with thumbnail, date and title. The video saved on the
     * record is kept even when it is no longer among the recent ones.
     *
     * @return array<string, string>
     */
    private static function videoOptions(?YoutubeAutomation $record): array
    {
        $youtube = app(YoutubeService::class);
        $options = [];

        if ($youtube->isConfigured()) {
            try {
                foreach ($youtube->recentVideos() as $video) {
                    $options[$video['id']] = self::videoLabel($video['thumbnail_url'], $video['title'], $video['published_at']);
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        if (filled($record?->video_id) && ! isset($options[$record->video_id])) {
            $options[$record->video_id] = self::videoLabel($record->video_thumbnail_url, $record->video_title, null);
        }

        return $options;
    }

    private static function videoLabel(?string $thumbnailUrl, ?string $title, ?string $publishedAt): string
    {
        $date = $publishedAt ? Carbon::parse($publishedAt)->timezone(config('app.timezone'))->format('d/m/Y') : null;
        $text = Str::limit(Str::squish((string) $title), 70) ?: 'Sem título';

        $image = $thumbnailUrl
            ? '<img src="'.e($thumbnailUrl).'" alt="" style="width:64px;height:36px;object-fit:cover;border-radius:6px;flex-shrink:0" referrerpolicy="no-referrer">'
            : '<span style="width:64px;height:36px;border-radius:6px;background:#e5e7eb;flex-shrink:0"></span>';

        return '<span style="display:flex;align-items:center;gap:10px">'.$image
            .'<span>'.($date ? '<strong>'.e($date).'</strong><br>' : '')
            .'<span style="opacity:.8">'.e($text).'</span></span></span>';
    }

    /**
     * @return array{reply: ?string, linkUrl: ?string}
     */
    private static function previewData(Get $get): array
    {
        $draft = new YoutubeAutomation([
            'link_url' => $get('link_url'),
            'link_slug' => YoutubeAutomation::normalizeSlug($get('link_slug')),
            'link_hint' => $get('link_hint'),
            'replies' => self::repeaterTexts($get('replies')),
        ]);

        // An example token, so the preview shows the real short link format.
        return [
            'reply' => $draft->randomReply('@seguidor.exemplo', 'Ab3dE5gH7j'),
            'linkUrl' => $draft->trackedLinkUrl('Ab3dE5gH7j'),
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
     * Copies title and thumbnail of the chosen video onto the record, so the
     * admin list still shows them after the video leaves the recent list.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function withVideoSnapshot(array $data): array
    {
        $data['keywords'] = array_values(array_unique(array_filter(array_map('trim', $data['keywords'] ?? []))));
        $data['replies'] = self::repeaterTexts($data['replies'] ?? []);

        // Hidden fields are not sent, so a removed link must also clear its short link.
        if (blank($data['link_url'] ?? null)) {
            $data['link_slug'] = null;
            $data['link_hint'] = null;
        }

        try {
            $video = app(YoutubeService::class)->findRecentVideo((string) $data['video_id']);
        } catch (Throwable $exception) {
            report($exception);
            $video = null;
        }

        if ($video !== null) {
            $data['video_title'] = Str::limit($video['title'], 250);
            $data['video_thumbnail_url'] = $video['thumbnail_url'];
        }

        return $data;
    }
}
