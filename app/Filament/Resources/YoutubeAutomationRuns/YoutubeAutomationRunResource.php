<?php

namespace App\Filament\Resources\YoutubeAutomationRuns;

use App\Filament\Resources\YoutubeAutomationRuns\Pages\ManageYoutubeAutomationRuns;
use App\Filament\Resources\YoutubeAutomationRuns\Tables\YoutubeAutomationRunsTable;
use App\Models\YoutubeAutomationRun;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use UnitEnum;

class YoutubeAutomationRunResource extends Resource
{
    protected static ?string $model = YoutubeAutomationRun::class;

    protected static ?string $slug = 'youtube/historico';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected static ?string $navigationLabel = 'Histórico de respostas';

    protected static string|UnitEnum|null $navigationGroup = 'YouTube';

    protected static ?string $modelLabel = 'Resposta';

    protected static ?string $pluralModelLabel = 'Histórico de respostas';

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return YoutubeAutomationRunsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageYoutubeAutomationRuns::route('/'),
        ];
    }
}
