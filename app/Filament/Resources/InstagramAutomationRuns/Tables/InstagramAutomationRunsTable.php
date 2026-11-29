<?php

namespace App\Filament\Resources\InstagramAutomationRuns\Tables;

use App\Enums\InstagramRunStatus;
use App\Models\InstagramAutomationRun;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class InstagramAutomationRunsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('automation'))
            ->columns([
                TextColumn::make('created_at')
                    ->label('Quando')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),

                TextColumn::make('commenter_username')
                    ->label('Pessoa')
                    ->formatStateUsing(fn (?string $state) => $state ? '@'.$state : 'Sem usuário')
                    ->url(fn (InstagramAutomationRun $record) => $record->commenterProfileUrl(), shouldOpenInNewTab: true)
                    ->searchable(),

                TextColumn::make('comment_text')
                    ->label('Comentário')
                    ->limit(60)
                    ->tooltip(fn (InstagramAutomationRun $record) => $record->comment_text)
                    ->searchable()
                    ->wrap(),

                TextColumn::make('automation.name')
                    ->label('Automação')
                    ->visibleFrom('md'),

                TextColumn::make('status')
                    ->label('Direct')
                    ->badge()
                    ->tooltip(fn (InstagramAutomationRun $record) => $record->error),

                IconColumn::make('public_reply_sent_at')
                    ->label('Resposta pública')
                    ->boolean()
                    ->state(fn (InstagramAutomationRun $record) => $record->public_reply_sent_at !== null)
                    ->visibleFrom('lg'),

                IconColumn::make('clicked_at')
                    ->label('Clicou')
                    ->boolean()
                    ->state(fn (InstagramAutomationRun $record) => $record->clicked_at !== null)
                    ->tooltip(fn (InstagramAutomationRun $record) => $record->clicked_at?->format('d/m/Y H:i')),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Direct')
                    ->options(InstagramRunStatus::class),

                SelectFilter::make('instagram_automation_id')
                    ->label('Automação')
                    ->relationship('automation', 'name'),

                TernaryFilter::make('clicked_at')
                    ->label('Clicou no link')
                    ->nullable(),
            ])
            ->emptyStateHeading('Nenhum envio ainda')
            ->emptyStateDescription('Cada comentário que disparar uma automação aparece aqui.')
            ->defaultSort('created_at', 'desc');
    }
}
