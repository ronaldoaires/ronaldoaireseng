<?php

namespace App\Filament\Resources\InstagramAutomationRuns;

use App\Filament\Resources\InstagramAutomationRuns\Pages\ManageInstagramAutomationRuns;
use App\Filament\Resources\InstagramAutomationRuns\Tables\InstagramAutomationRunsTable;
use App\Models\InstagramAutomationRun;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use UnitEnum;

class InstagramAutomationRunResource extends Resource
{
    protected static ?string $model = InstagramAutomationRun::class;

    protected static ?string $slug = 'instagram/historico';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected static ?string $navigationLabel = 'Histórico de envios';

    protected static string|UnitEnum|null $navigationGroup = 'Instagram';

    protected static ?string $modelLabel = 'Envio';

    protected static ?string $pluralModelLabel = 'Histórico de envios';

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return InstagramAutomationRunsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageInstagramAutomationRuns::route('/'),
        ];
    }
}
