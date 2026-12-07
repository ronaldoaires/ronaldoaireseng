<?php

namespace App\Filament\Resources\LicenseTrials;

use App\Filament\Resources\LicenseTrials\Pages\ManageLicenseTrials;
use App\Filament\Resources\LicenseTrials\Tables\LicenseTrialsTable;
use App\Models\LicenseTrial;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Free trials started from the spreadsheets: who is testing, until when,
 * and whether they bought. Read-only.
 */
class LicenseTrialResource extends Resource
{
    protected static ?string $model = LicenseTrial::class;

    protected static ?string $slug = 'testes-de-planilhas';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-beaker';

    protected static ?string $navigationLabel = 'Testes grátis';

    protected static string|UnitEnum|null $navigationGroup = 'Loja';

    protected static ?string $modelLabel = 'Teste grátis';

    protected static ?string $pluralModelLabel = 'Testes grátis';

    protected static ?int $navigationSort = 3;

    public static function getNavigationBadge(): ?string
    {
        $running = LicenseTrial::query()->running()->count();

        return $running > 0 ? (string) $running : null;
    }

    public static function table(Table $table): Table
    {
        return LicenseTrialsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageLicenseTrials::route('/'),
        ];
    }
}
