<?php

namespace App\Filament\Resources\InstagramAutomations;

use App\Filament\Resources\InstagramAutomations\Pages\CreateInstagramAutomation;
use App\Filament\Resources\InstagramAutomations\Pages\EditInstagramAutomation;
use App\Filament\Resources\InstagramAutomations\Pages\ListInstagramAutomations;
use App\Filament\Resources\InstagramAutomations\Schemas\InstagramAutomationForm;
use App\Filament\Resources\InstagramAutomations\Tables\InstagramAutomationsTable;
use App\Models\InstagramAutomation;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

class InstagramAutomationResource extends Resource
{
    protected static ?string $model = InstagramAutomation::class;

    protected static ?string $slug = 'instagram/automacoes';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?string $navigationLabel = 'Automações';

    protected static string|UnitEnum|null $navigationGroup = 'Instagram';

    protected static ?string $modelLabel = 'Automação';

    protected static ?string $pluralModelLabel = 'Automações';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return InstagramAutomationForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return InstagramAutomationsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInstagramAutomations::route('/'),
            'create' => CreateInstagramAutomation::route('/create'),
            'edit' => EditInstagramAutomation::route('/{record}/edit'),
        ];
    }
}
