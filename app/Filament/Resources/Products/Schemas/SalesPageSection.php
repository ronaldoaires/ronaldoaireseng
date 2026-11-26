<?php

namespace App\Filament\Resources\Products\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;

/**
 * Admin fields of the long benefit-led sales page (products.sales_page JSON).
 * Tabs follow the order the sections appear on the product page.
 */
class SalesPageSection
{
    /**
     * Heroicon names offered for cards, with Portuguese labels.
     *
     * @var array<string, string>
     */
    private const ICONS = [
        'arrows-up-down' => 'Setas (posição)',
        'shield-check' => 'Escudo (proteção)',
        'bolt' => 'Raio (trinca, alerta)',
        'beaker' => 'Béquer (mistura, concreto)',
        'clock' => 'Relógio (tempo, prazo)',
        'document-text' => 'Documento (projeto, prancha)',
        'home-modern' => 'Casa',
        'building-office-2' => 'Prédio',
        'wrench-screwdriver' => 'Ferramentas',
        'academic-cap' => 'Capelo (estudante)',
        'briefcase' => 'Maleta (profissional)',
        'cube-transparent' => 'Cubo (estrutura)',
        'square-3-stack-3d' => 'Camadas (materiais)',
        'calculator' => 'Calculadora',
        'exclamation-triangle' => 'Atenção',
        'light-bulb' => 'Lâmpada (ideia)',
        'book-open' => 'Livro',
        'check-badge' => 'Selo',
        'question-mark-circle' => 'Interrogação',
        'scale' => 'Balança (norma)',
    ];

    public static function make(): Section
    {
        return Section::make('Página de vendas longa')
            ->description('Layout de venda com título de benefício, números, dúvidas, galeria 3D, erros, método, público, conteúdo e autor. Com ela ligada, o "Texto" e o "Por que adquirir" acima não aparecem na página.')
            ->collapsible()
            ->columnSpanFull()
            ->components([
                Toggle::make('sales_page.enabled')
                    ->label('Usar a página de vendas longa')
                    ->live()
                    ->inline(false),

                Tabs::make('sales_page_tabs')
                    ->visible(fn (Get $get): bool => (bool) $get('sales_page.enabled'))
                    ->tabs([
                        self::topTab(),
                        self::questionsTab(),
                        self::galleryTab(),
                        self::errorsTab(),
                        self::methodTab(),
                        self::audienceTab(),
                        self::partsTab(),
                        self::closingTab(),
                    ]),
            ]);
    }

    private static function topTab(): Tab
    {
        return Tab::make('Topo')
            ->columns(2)
            ->schema([
                TextInput::make('sales_page.headline')
                    ->label('Título (o benefício)')
                    ->helperText('O nome do produto fica na etiqueta acima do título.')
                    ->required(fn (Get $get): bool => (bool) $get('sales_page.enabled'))
                    ->maxLength(120)
                    ->columnSpanFull(),
                Textarea::make('sales_page.promise')
                    ->label('Promessa')
                    ->helperText('Frase abaixo do título. Repetida na oferta final.')
                    ->maxLength(300)
                    ->rows(3)
                    ->columnSpanFull(),
                TextInput::make('sales_page.cta')
                    ->label('Texto dos botões de compra')
                    ->placeholder('Quero o ebook')
                    ->maxLength(40),
                TextInput::make('sales_page.price_note')
                    ->label('Etiqueta do preço')
                    ->placeholder('Preço de lançamento')
                    ->maxLength(40),
                Repeater::make('sales_page.stats')
                    ->label('Números em destaque')
                    ->schema([
                        TextInput::make('value')->label('Número')->placeholder('167')->required()->maxLength(10),
                        TextInput::make('label')->label('Texto')->placeholder('páginas ilustradas')->required()->maxLength(40),
                    ])
                    ->columns(2)
                    ->maxItems(4)
                    ->reorderable()
                    ->defaultItems(0)
                    ->addActionLabel('Adicionar número')
                    ->columnSpanFull(),
            ]);
    }

    private static function questionsTab(): Tab
    {
        return Tab::make('Dúvidas')
            ->schema([
                ...self::heading('questions', 'Isso já aconteceu com você?', 'Dúvidas que aparecem em toda obra'),
                Repeater::make('sales_page.questions')
                    ->label('Dúvidas')
                    ->schema([
                        self::iconSelect(),
                        TextInput::make('text')->label('Dúvida')->required()->maxLength(160),
                    ])
                    ->columns(2)
                    ->reorderable()
                    ->defaultItems(0)
                    ->addActionLabel('Adicionar dúvida'),
                TextInput::make('sales_page.questions_answer')
                    ->label('Resposta abaixo das dúvidas')
                    ->placeholder('O livro responde cada uma delas...')
                    ->maxLength(200),
            ]);
    }

    private static function galleryTab(): Tab
    {
        return Tab::make('Galeria 3D')
            ->schema([
                ...self::heading('gallery', 'Desenhos em 3D', 'Você vê onde vai cada ferro'),
                Textarea::make('sales_page.gallery_text')->label('Texto')->maxLength(300)->rows(2),
                Repeater::make('sales_page.gallery')
                    ->label('Imagens do carrossel')
                    ->schema([
                        FileUpload::make('image')
                            ->label('Imagem')
                            ->image()
                            ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
                            ->maxSize(2048)
                            ->disk('public')
                            ->directory('products/sales')
                            ->visibility('public')
                            ->getUploadedFileUsing(function (FileUpload $component, string $file, string|array|null $storedFileNames): ?array {
                                $metadata = $component->getUploadedFile($file, $storedFileNames);

                                if ($metadata !== null) {
                                    $metadata['url'] = route('storage.serve', ['path' => $file], false);
                                }

                                return $metadata;
                            })
                            ->helperText('Proporção 5:3, ex. 800 × 480 px. Até 2 MB.')
                            ->required(),
                        TextInput::make('caption')->label('Legenda')->required()->maxLength(80),
                    ])
                    ->columns(2)
                    ->reorderable()
                    ->collapsible()
                    ->itemLabel(fn (array $state): ?string => $state['caption'] ?? null)
                    ->defaultItems(0)
                    ->addActionLabel('Adicionar imagem'),
            ]);
    }

    private static function errorsTab(): Tab
    {
        return Tab::make('Erros')
            ->schema([
                ...self::heading('errors', 'Um capítulo inteiro sobre isso', 'Os 42 erros que mais estragam estruturas'),
                Textarea::make('sales_page.errors_text')->label('Texto')->maxLength(300)->rows(2),
                Repeater::make('sales_page.errors')
                    ->label('Erros de exemplo')
                    ->schema([
                        TextInput::make('number')->label('Nº')->required()->maxLength(4),
                        TextInput::make('title')->label('Erro')->required()->maxLength(80)->columnSpan(3),
                        Textarea::make('problem')->label('Problema')->required()->maxLength(200)->rows(2)->columnSpan(2),
                        Textarea::make('fix')->label('Faça assim')->required()->maxLength(200)->rows(2)->columnSpan(2),
                    ])
                    ->columns(4)
                    ->reorderable()
                    ->collapsible()
                    ->itemLabel(fn (array $state): ?string => filled($state['title'] ?? null) ? ($state['number'] ?? '').'. '.$state['title'] : null)
                    ->defaultItems(0)
                    ->addActionLabel('Adicionar erro'),
                TextInput::make('sales_page.phases_heading')
                    ->label('Texto antes das fases')
                    ->placeholder('E mais 38 erros, separados pelas 7 fases da obra:')
                    ->maxLength(120),
                Repeater::make('sales_page.phases')
                    ->label('Fases')
                    ->simple(TextInput::make('phase')->required()->maxLength(40))
                    ->reorderable()
                    ->defaultItems(0)
                    ->addActionLabel('Adicionar fase'),
            ]);
    }

    private static function methodTab(): Tab
    {
        return Tab::make('Como aprende')
            ->schema([
                ...self::heading('method', 'Como você aprende', 'Todo capítulo começa pela resposta'),
                Textarea::make('sales_page.method_text')->label('Texto')->maxLength(300)->rows(2),
                Repeater::make('sales_page.method')
                    ->label('Passos')
                    ->schema([
                        TextInput::make('title')->label('Passo')->required()->maxLength(40),
                        TextInput::make('text')->label('Explicação')->required()->maxLength(80),
                    ])
                    ->columns(2)
                    ->reorderable()
                    ->defaultItems(0)
                    ->addActionLabel('Adicionar passo'),
            ]);
    }

    private static function audienceTab(): Tab
    {
        return Tab::make('Para quem')
            ->schema([
                ...self::heading('audience', 'Para quem é', 'Feito para quem vive a obra'),
                Textarea::make('sales_page.audience_text')->label('Texto')->maxLength(300)->rows(2),
                self::iconCards('sales_page.audience', 'Perfis', 'Adicionar perfil'),
            ]);
    }

    private static function partsTab(): Tab
    {
        return Tab::make('Conteúdo')
            ->schema([
                ...self::heading('parts', 'O que tem no livro', 'Do caminho das cargas à desforma'),
                self::iconCards('sales_page.parts', 'Partes do livro', 'Adicionar parte'),
            ]);
    }

    private static function closingTab(): Tab
    {
        return Tab::make('Autor e oferta')
            ->schema([
                Textarea::make('sales_page.author_text')
                    ->label('Texto do autor')
                    ->helperText('Aparece ao lado da sua foto, em primeira pessoa.')
                    ->maxLength(400)
                    ->rows(3),
                Repeater::make('sales_page.author_credentials')
                    ->label('Formações e registro')
                    ->simple(TextInput::make('credential')->required()->maxLength(60))
                    ->reorderable()
                    ->defaultItems(0)
                    ->addActionLabel('Adicionar formação'),
                TextInput::make('sales_page.final_heading')
                    ->label('Título da oferta final')
                    ->placeholder('Comece hoje a entender a sua obra')
                    ->maxLength(100),
                Textarea::make('sales_page.guarantee')
                    ->label('Texto da garantia')
                    ->helperText('Deixe em branco para esconder o quadro de garantia.')
                    ->maxLength(250)
                    ->rows(2),
            ]);
    }

    /**
     * Small label and title shown above a section.
     *
     * @return array<int, TextInput>
     */
    private static function heading(string $key, string $eyebrow, string $title): array
    {
        return [
            TextInput::make("sales_page.{$key}_eyebrow")->label('Chamada pequena')->placeholder($eyebrow)->maxLength(60),
            TextInput::make("sales_page.{$key}_heading")->label('Título da seção')->placeholder($title)->maxLength(100),
        ];
    }

    private static function iconSelect(): Select
    {
        return Select::make('icon')
            ->label('Ícone')
            ->options(self::ICONS)
            ->default('check-badge')
            ->required()
            ->native(false);
    }

    private static function iconCards(string $name, string $label, string $addLabel): Repeater
    {
        return Repeater::make($name)
            ->label($label)
            ->schema([
                self::iconSelect(),
                TextInput::make('title')->label('Título')->required()->maxLength(60),
                Textarea::make('text')->label('Texto')->required()->maxLength(200)->rows(2)->columnSpanFull(),
            ])
            ->columns(2)
            ->reorderable()
            ->collapsible()
            ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
            ->defaultItems(0)
            ->addActionLabel($addLabel);
    }
}
