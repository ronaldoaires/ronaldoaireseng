<?php

namespace App\Filament\Resources\YoutubeAutomations;

use App\Filament\Resources\YoutubeAutomations\Pages\CreateYoutubeAutomation;
use App\Filament\Resources\YoutubeAutomations\Pages\EditYoutubeAutomation;
use App\Filament\Resources\YoutubeAutomations\Pages\ListYoutubeAutomations;
use App\Filament\Resources\YoutubeAutomations\Schemas\YoutubeAutomationForm;
use App\Filament\Resources\YoutubeAutomations\Tables\YoutubeAutomationsTable;
use App\Models\YoutubeAutomation;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

class YoutubeAutomationResource extends Resource
{
    protected static ?string $model = YoutubeAutomation::class;

    protected static ?string $slug = 'youtube/automacoes';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-play-circle';

    protected static ?string $navigationLabel = 'Automações';

    protected static string|UnitEnum|null $navigationGroup = 'YouTube';

    protected static ?string $modelLabel = 'Automação do YouTube';

    protected static ?string $pluralModelLabel = 'Automações do YouTube';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return YoutubeAutomationForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return YoutubeAutomationsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListYoutubeAutomations::route('/'),
            'create' => CreateYoutubeAutomation::route('/create'),
            'edit' => EditYoutubeAutomation::route('/{record}/edit'),
        ];
    }
}
