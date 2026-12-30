<?php

namespace App\Filament\Resources\Mailings;

use App\Filament\Resources\Mailings\Pages\CreateMailing;
use App\Filament\Resources\Mailings\Pages\EditMailing;
use App\Filament\Resources\Mailings\Pages\ListMailings;
use App\Filament\Resources\Mailings\Pages\ManageMailingDeliveries;
use App\Filament\Resources\Mailings\Schemas\MailingForm;
use App\Filament\Resources\Mailings\Tables\MailingsTable;
use App\Models\Mailing;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

/**
 * E-mail notices to customers, by product or to everyone.
 */
class MailingResource extends Resource
{
    protected static ?string $model = Mailing::class;

    protected static ?string $slug = 'avisos';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static ?string $navigationLabel = 'Avisos por e-mail';

    protected static string|UnitEnum|null $navigationGroup = 'Loja';

    protected static ?string $modelLabel = 'Aviso';

    protected static ?string $pluralModelLabel = 'Avisos por e-mail';

    protected static ?string $recordTitleAttribute = 'subject';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return MailingForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MailingsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMailings::route('/'),
            'create' => CreateMailing::route('/create'),
            'edit' => EditMailing::route('/{record}/edit'),
            'deliveries' => ManageMailingDeliveries::route('/{record}/envios'),
        ];
    }
}
