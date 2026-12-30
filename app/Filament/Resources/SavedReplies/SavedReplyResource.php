<?php

namespace App\Filament\Resources\SavedReplies;

use App\Enums\SavedReplyKind;
use App\Filament\Resources\SavedReplies\Pages\ManageSavedReplies;
use App\Models\SavedReply;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class SavedReplyResource extends Resource
{
    protected static ?string $model = SavedReply::class;

    protected static ?string $slug = 'comentarios/respostas-prontas';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bookmark';

    protected static ?string $navigationLabel = 'Respostas prontas';

    protected static string|UnitEnum|null $navigationGroup = 'Comentários';

    protected static ?string $modelLabel = 'Resposta pronta';

    protected static ?string $pluralModelLabel = 'Respostas prontas';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Radio::make('kind')
                    ->label('Tipo')
                    ->options(SavedReplyKind::class)
                    ->descriptions([
                        SavedReplyKind::Answer->value => 'Você insere na conversa com um clique e pode ajustar antes de enviar.',
                        SavedReplyKind::Thanks->value => 'Sorteado quando você agradece vários comentários de uma vez.',
                    ])
                    ->default(SavedReplyKind::Answer)
                    ->required()
                    ->live(),

                TextInput::make('title')
                    ->label('Nome')
                    ->placeholder('Ex: Traço do concreto magro')
                    ->required()
                    ->maxLength(80)
                    ->visible(fn (Get $get) => self::isAnswer($get('kind'))),

                Textarea::make('text')
                    ->label('Texto')
                    ->placeholder('Ex: {usuario}, o ebook está no link do meu perfil!')
                    ->helperText('Use {usuario} para colocar o @ da pessoa.')
                    ->required()
                    ->maxLength(1800)
                    ->rows(5),
            ]);
    }

    private static function isAnswer(SavedReplyKind|string|null $kind): bool
    {
        return $kind === SavedReplyKind::Answer || $kind === SavedReplyKind::Answer->value;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('text')
                    ->label('Texto')
                    ->description(fn (SavedReply $record) => $record->title, position: 'above')
                    ->wrap()
                    ->lineClamp(3)
                    ->searchable(['text', 'title']),

                TextColumn::make('kind')
                    ->label('Tipo')
                    ->badge(),
            ])
            ->filters([
                SelectFilter::make('kind')->label('Tipo')->options(SavedReplyKind::class),
            ])
            ->recordActions([
                EditAction::make()
                    ->iconButton()
                    ->size(Size::Large)
                    ->tooltip('Editar')
                    ->successNotificationTitle('Resposta pronta salva'),

                DeleteAction::make()
                    ->iconButton()
                    ->size(Size::Large)
                    ->tooltip('Excluir')
                    ->successNotificationTitle('Resposta pronta excluída'),
            ])
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->emptyStateHeading('Nenhuma resposta pronta ainda')
            ->emptyStateDescription('Cadastre as respostas das dúvidas que mais se repetem.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSavedReplies::route('/'),
        ];
    }
}
