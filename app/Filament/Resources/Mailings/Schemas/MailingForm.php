<?php

namespace App\Filament\Resources\Mailings\Schemas;

use App\Models\Product;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class MailingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Para quem')
                ->schema([
                    Select::make('products')
                        ->label('Quem comprou')
                        ->relationship('products', 'title', fn (Builder $query) => $query->withTrashed()->orderBy('title'))
                        ->getOptionLabelFromRecordUsing(fn (Product $record) => $record->title.($record->trashed() ? ' (fora da loja)' : ''))
                        ->multiple()
                        ->preload()
                        ->live()
                        ->placeholder('Todos os clientes')
                        ->helperText('Escolha um ou mais produtos para avisar só quem comprou. Se deixar vazio, vai para todos os clientes com e-mail confirmado.'),

                    // Both only make sense for a product; without one they are saved as off.
                    Toggle::make('is_essential')
                        ->label('É um aviso importante sobre o produto')
                        ->helperText('Ex: correção de cálculo. Vai também para o comprador que saiu da lista de novidades. Não use para promoção.')
                        ->visible(fn (Get $get) => filled($get('products')))
                        ->dehydratedWhenHidden()
                        ->dehydrateStateUsing(fn (?bool $state, Get $get) => filled($get('products')) && $state),

                    Toggle::make('include_trials')
                        ->label('Avisar também quem fez o teste grátis')
                        ->helperText('Usa o e-mail informado na planilha ao começar o teste.')
                        ->visible(fn (Get $get) => filled($get('products')))
                        ->dehydratedWhenHidden()
                        ->dehydrateStateUsing(fn (?bool $state, Get $get) => filled($get('products')) && $state),
                ]),

            Section::make('Mensagem')
                ->description('O "Olá, nome!" do começo, o motivo do e-mail e o link para sair da lista entram sozinhos.')
                ->schema([
                    TextInput::make('subject')
                        ->label('Assunto')
                        ->placeholder('Ex: Armei Vigas 0.6.3: baixe a versão corrigida')
                        ->required()
                        ->maxLength(150),

                    RichEditor::make('body')
                        ->label('Texto')
                        ->toolbarButtons([
                            ['bold', 'italic', 'underline', 'link'],
                            ['h2', 'h3'],
                            ['bulletList', 'orderedList'],
                            ['undo', 'redo'],
                        ])
                        ->required(),

                    TextInput::make('button_label')
                        ->label('Texto do botão')
                        ->placeholder('Ex: Abrir minha biblioteca')
                        ->helperText('Opcional.')
                        ->requiredWith('button_url')
                        ->maxLength(60),

                    TextInput::make('button_url')
                        ->label('Link do botão')
                        ->placeholder(fn () => route('account.library'))
                        ->url()
                        ->requiredWith('button_label')
                        ->maxLength(500),
                ]),
        ]);
    }
}
