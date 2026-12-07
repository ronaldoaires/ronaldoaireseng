<?php

namespace App\Filament\Resources\LicenseTrials\Tables;

use App\Models\LicenseTrial;
use Filament\Actions\DeleteAction;
use Filament\Support\Enums\Size;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class LicenseTrialsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('product'))
            ->columns([
                TextColumn::make('started_at')
                    ->label('Início')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),

                TextColumn::make('email')
                    ->label('E-mail')
                    ->searchable()
                    ->copyable()
                    ->description(fn (LicenseTrial $record) => $record->machine_name),

                TextColumn::make('product.title')
                    ->label('Planilha')
                    ->visibleFrom('md'),

                TextColumn::make('expires_at')
                    ->label('Termina')
                    ->dateTime('d/m/Y')
                    ->badge()
                    ->color(fn (LicenseTrial $record) => $record->isRunning() ? 'success' : 'gray')
                    ->sortable(),

                TextColumn::make('last_seen_at')
                    ->label('Último uso')
                    ->since()
                    ->dateTimeTooltip('d/m/Y H:i')
                    ->sortable()
                    ->visibleFrom('md'),

                IconColumn::make('converted')
                    ->label('Comprou')
                    ->state(fn (LicenseTrial $record) => $record->hasConverted())
                    ->boolean(),

                TextColumn::make('terms_accepted_at')
                    ->label('Aceitou a licença')
                    ->dateTime('d/m/Y H:i')
                    ->description(fn (LicenseTrial $record) => $record->terms_version ? 'versão '.$record->terms_version : null)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('app_version')
                    ->label('Versão')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('running')
                    ->label('Situação')
                    ->trueLabel('Em andamento')
                    ->falseLabel('Terminados')
                    ->queries(
                        true: fn (Builder $query) => $query->running(),
                        false: fn (Builder $query) => $query->where('expires_at', '<=', now()),
                    ),

                SelectFilter::make('product_id')
                    ->label('Planilha')
                    ->relationship('product', 'title'),
            ])
            ->recordActions([
                DeleteAction::make()
                    ->iconButton()
                    ->size(Size::Large)
                    ->tooltip('Apagar (pedido de exclusão de dados)'),
            ])
            ->defaultSort('started_at', 'desc');
    }
}
