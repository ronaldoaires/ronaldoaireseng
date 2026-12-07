<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Enums\ProductType;
use App\Filament\Support\ContentEditor;
use App\Models\Product;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([

            Section::make('Informações')
                ->columns(2)
                ->components([
                    Select::make('type')
                        ->label('Tipo')
                        ->options(ProductType::class)
                        ->default(ProductType::Ebook)
                        ->required()
                        ->native(false)
                        ->live(),

                    TextInput::make('title')
                        ->label('Título')
                        ->placeholder('Ex: Concreto Armado na Prática')
                        ->helperText('O endereço da página (/ebooks/concreto-armado-na-pratica) é criado a partir do título e não muda depois.')
                        ->required()
                        ->maxLength(150),

                    TextInput::make('subtitle')
                        ->label('Subtítulo')
                        ->placeholder('Ex: Do lançamento das cargas ao detalhamento, com exemplos resolvidos')
                        ->maxLength(255)
                        ->columnSpanFull(),

                    Textarea::make('summary')
                        ->label('Resumo')
                        ->helperText('Aparece nos cards, no checkout e no Google quando o campo de SEO estiver vazio. Até 300 caracteres.')
                        ->required()
                        ->maxLength(300)
                        ->rows(3)
                        ->columnSpanFull(),
                ]),

            Section::make('Preço')
                ->columns(2)
                ->components([
                    TextInput::make('price')
                        ->label('Preço')
                        ->prefix('R$')
                        ->numeric()
                        ->minValue(0)
                        ->step(0.01)
                        ->required()
                        ->helperText('Use 0 para um material gratuito (a pessoa só precisa criar a conta).'),

                    TextInput::make('compare_at_price')
                        ->label('Preço "de"')
                        ->prefix('R$')
                        ->numeric()
                        ->minValue(0)
                        ->step(0.01)
                        ->gt('price')
                        ->helperText('Opcional. Mostra "de R$ X por R$ Y" quando for maior que o preço.'),
                ]),

            Section::make('Capa')
                ->components([
                    // Raw upload (storeFiles(false)): the Create/Edit pages run it
                    // through ImageService (webp + thumbnail).
                    FileUpload::make('cover_path')
                        ->label('Capa')
                        ->image()
                        ->imageEditor()
                        ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
                        ->maxSize(5120)
                        ->disk('public')
                        ->visibility('public')
                        ->storeFiles(false)
                        ->getUploadedFileUsing(self::sameOriginFile(...))
                        ->helperText('PNG, JPG ou WebP, até 5 MB. Use a proporção de capa de livro (3:4), ex. 1200 × 1600 px.'),
                ]),

            // Spreadsheets: the trial serves the same workbook as the paid download (tab Arquivos).
            Section::make('Teste grátis')
                ->description('Qualquer pessoa baixa a planilha completa sem cadastro e testa por '.config('licenses.trial_days').' dias. O arquivo é o mesmo da aba Arquivos: troque lá e o teste já usa a versão nova.')
                ->collapsible()
                ->visible(fn (?Product $record) => $record?->type === ProductType::Spreadsheet)
                ->components([
                    TextEntry::make('trial_share_link')
                        ->label('Link para divulgar')
                        ->state(fn (?Product $record) => $record?->hasTrial() ? $record->trial_url : 'Envie a planilha (.xlsm) na aba Arquivos para liberar o teste grátis.')
                        ->url(fn (?Product $record) => $record?->hasTrial() ? $record->trial_url : null, shouldOpenInNewTab: true)
                        ->copyable(fn (?Product $record) => (bool) $record?->hasTrial())
                        ->copyMessage('Link copiado')
                        ->helperText(fn (?Product $record) => 'Downloads até agora: '.($record?->trial_downloads ?? 0).'. Quem está testando aparece em Loja › Testes grátis.'),
                ]),

            Section::make('Amostra grátis')
                ->description('PDF que qualquer pessoa baixa sem cadastro, pela página de vendas ou pelo link de divulgação. Troque o arquivo aqui sempre que a amostra mudar.')
                ->collapsible()
                ->components([
                    TextEntry::make('sample_share_link')
                        ->label('Link para divulgar')
                        ->state(fn (?Product $record) => $record?->sample_url)
                        ->url(fn (?Product $record) => $record?->sample_url, shouldOpenInNewTab: true)
                        ->copyable()
                        ->copyMessage('Link copiado')
                        ->helperText(fn (?Product $record) => 'Página com a capa e o botão de download, boa para Instagram, WhatsApp e YouTube. Downloads até agora: '.($record?->sample_downloads ?? 0).'.')
                        ->visible(fn (?Product $record) => (bool) $record?->hasSample()),

                    FileUpload::make('preview_pdf_path')
                        ->label('PDF da amostra')
                        ->acceptedFileTypes(['application/pdf'])
                        ->maxSize(30720)
                        ->disk('public')
                        ->directory('products/previews')
                        ->visibility('public')
                        ->getUploadedFileNameForStorageUsing(fn (Get $get) => (Str::slug((string) $get('title')) ?: 'produto').'-amostra-'.now()->format('YmdHis').'.pdf')
                        ->getUploadedFileUsing(self::sameOriginFile(...))
                        ->downloadable()
                        ->helperText('PDF até 30 MB. Ao salvar com um arquivo novo, o anterior é apagado e o link continua o mesmo.'),

                    Textarea::make('sample_text')
                        ->label('Texto da página de divulgação')
                        ->placeholder('Ex: Baixe grátis 30 páginas do livro e veja como as normas viram respostas simples para a obra.')
                        ->maxLength(400)
                        ->rows(2)
                        ->helperText('Opcional. Aparece abaixo do título e na prévia do link nas redes sociais.'),

                    Repeater::make('preview_images')
                        ->label('Páginas em imagem')
                        ->helperText('Aparecem no carrossel da página de vendas; as 6 primeiras também na página de divulgação. Use JPG das páginas, em pé (ex.: 1061 × 1500 px).')
                        ->schema([
                            FileUpload::make('path')
                                ->label('Imagem')
                                ->image()
                                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                                ->maxSize(2048)
                                ->disk('public')
                                ->directory('products/previews')
                                ->visibility('public')
                                ->getUploadedFileUsing(self::sameOriginFile(...))
                                ->required(),

                            TextInput::make('alt')
                                ->label('Descrição da página')
                                ->placeholder('Ex: Página do ebook: cobrimento da armadura')
                                ->helperText('Para quem usa leitor de tela e para o Google.')
                                ->required()
                                ->maxLength(150),
                        ])
                        ->columns(2)
                        ->itemLabel(fn (array $state) => $state['alt'] ?? null)
                        ->addActionLabel('Adicionar página')
                        ->reorderable()
                        ->collapsible()
                        ->collapsed()
                        ->defaultItems(0),
                ]),

            Section::make('Página de vendas')
                ->components([
                    TextInput::make('sales_video_url')
                        ->label('Vídeo de vendas (opcional)')
                        ->url()
                        ->maxLength(2048)
                        ->helperText('URL HTTPS do YouTube ou Vimeo. O vídeo aparece na página quando estiver disponível.'),
                    ContentEditor::make('body', 'products/content')
                        ->label('Texto')
                        ->helperText('Para quem é, qual problema resolve, o que tem dentro e por que confiar em você.'),
                    Repeater::make('sales_reasons')
                        ->label('Por que adquirir')
                        ->schema([
                            TextInput::make('title')
                                ->label('Benefício')
                                ->required()
                                ->maxLength(100),
                            Textarea::make('description')
                                ->label('Como o material ajuda')
                                ->required()
                                ->maxLength(300)
                                ->rows(2),
                        ])
                        ->addActionLabel('Adicionar benefício')
                        ->reorderable()
                        ->defaultItems(0),
                ]),

            SalesPageSection::make(),

            Section::make('O que você recebe')
                ->description('Lista com marcadores logo abaixo do título.')
                ->components([
                    Repeater::make('highlights')
                        ->label('Itens')
                        ->simple(
                            TextInput::make('item')
                                ->placeholder('Ex: 12 exemplos resolvidos passo a passo')
                                ->required()
                                ->maxLength(150),
                        )
                        ->addActionLabel('Adicionar item')
                        ->reorderable()
                        ->defaultItems(0),
                ]),

            Section::make('Ficha técnica')
                ->description('Ex: Páginas · 180 / Formato · PDF + leitura online / Compatível · Excel 2016+ (Windows). Uma linha com o item "Norma" (ex.: NBR 6118:2023) aparece como etiqueta no card da loja.')
                ->collapsible()
                ->components([
                    Repeater::make('specs')
                        ->label('Linhas')
                        ->schema([
                            TextInput::make('label')
                                ->label('Item')
                                ->required()
                                ->maxLength(60),

                            TextInput::make('value')
                                ->label('Valor')
                                ->required()
                                ->maxLength(150),
                        ])
                        ->columns(2)
                        ->addActionLabel('Adicionar linha')
                        ->reorderable()
                        ->defaultItems(0),
                ]),

            Section::make('Perguntas frequentes')
                ->description('Também viram resultado rico no Google (FAQ).')
                ->collapsible()
                ->collapsed()
                ->components([
                    Repeater::make('faq')
                        ->label('Perguntas')
                        ->schema([
                            TextInput::make('question')
                                ->label('Pergunta')
                                ->required()
                                ->maxLength(200),

                            Textarea::make('answer')
                                ->label('Resposta')
                                ->required()
                                ->maxLength(1000)
                                ->rows(3),
                        ])
                        ->itemLabel(fn (array $state) => $state['question'] ?? null)
                        ->addActionLabel('Adicionar pergunta')
                        ->collapsible()
                        ->reorderable()
                        ->defaultItems(0),
                ]),

            Section::make('SEO')
                ->description('Opcional. Em branco, usa o título e o resumo.')
                ->collapsible()
                ->collapsed()
                ->columns(2)
                ->components([
                    TextInput::make('seo_title')
                        ->label('Título no Google')
                        ->maxLength(70)
                        ->helperText('Até 70 caracteres.'),

                    Textarea::make('seo_description')
                        ->label('Descrição no Google')
                        ->maxLength(160)
                        ->rows(2)
                        ->helperText('Até 160 caracteres.'),
                ]),

            Section::make('Publicação')
                ->columns(2)
                ->components([
                    Toggle::make('is_published')
                        ->label('Publicado no site')
                        ->helperText('Só publique depois de enviar os arquivos.')
                        ->inline(false),

                    Toggle::make('is_featured')
                        ->label('Destaque na home')
                        ->inline(false),

                    Toggle::make('has_reader')
                        ->label('Versão digital (leitura online)')
                        ->helperText('Quem compra lê os capítulos no site, além de baixar o PDF. Cadastre os capítulos na aba abaixo.')
                        ->visible(fn (Get $get) => in_array($get('type'), [ProductType::Ebook, ProductType::Ebook->value], true))
                        ->inline(false),

                    TextInput::make('version')
                        ->label('Versão')
                        ->placeholder('Ex: 1.0 ou 2ª edição')
                        ->maxLength(30),

                    TextInput::make('sort_order')
                        ->label('Posição')
                        ->numeric()
                        ->minValue(0)
                        ->default(0)
                        ->helperText('Menor aparece primeiro.'),
                ]),
        ]);
    }

    /**
     * Existing file preview loaded through /media, so it works whatever APP_URL is.
     *
     * @param  string|array<int, string>|null  $storedFileNames
     * @return array<string, mixed>|null
     */
    private static function sameOriginFile(FileUpload $component, string $file, string|array|null $storedFileNames): ?array
    {
        $metadata = $component->getUploadedFile($file, $storedFileNames);

        if ($metadata === null) {
            return null;
        }

        $metadata['url'] = route('storage.serve', ['path' => $file], false);

        return $metadata;
    }
}
