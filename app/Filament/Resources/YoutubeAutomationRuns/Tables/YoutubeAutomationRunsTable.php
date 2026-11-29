<?php

namespace App\Filament\Resources\YoutubeAutomationRuns\Tables;

use App\Enums\YoutubeRunStatus;
use App\Models\YoutubeAutomationRun;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class YoutubeAutomationRunsTable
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

                TextColumn::make('author_name')
                    ->label('Pessoa')
                    ->placeholder('Sem nome')
                    ->url(fn (YoutubeAutomationRun $record) => $record->authorChannelUrl(), shouldOpenInNewTab: true)
                    ->searchable(),

                TextColumn::make('comment_text')
                    ->label('Comentário')
                    ->limit(60)
                    ->tooltip(fn (YoutubeAutomationRun $record) => $record->comment_text)
                    ->url(fn (YoutubeAutomationRun $record) => $record->commentUrl(), shouldOpenInNewTab: true)
                    ->searchable()
                    ->wrap(),

                TextColumn::make('reply_text')
                    ->label('Resposta enviada')
                    ->limit(50)
                    ->tooltip(fn (YoutubeAutomationRun $record) => $record->reply_text)
                    ->wrap()
                    ->visibleFrom('lg'),

                TextColumn::make('automation.name')
                    ->label('Automação')
                    ->visibleFrom('md'),

                TextColumn::make('status')
                    ->label('Resposta')
                    ->badge()
                    ->tooltip(fn (YoutubeAutomationRun $record) => $record->error),

                IconColumn::make('clicked_at')
                    ->label('Clicou')
                    ->boolean()
                    ->state(fn (YoutubeAutomationRun $record) => $record->clicked_at !== null)
                    ->tooltip(fn (YoutubeAutomationRun $record) => $record->clicked_at?->format('d/m/Y H:i')),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Resposta')
                    ->options(YoutubeRunStatus::class),

                SelectFilter::make('youtube_automation_id')
                    ->label('Automação')
                    ->relationship('automation', 'name'),

                TernaryFilter::make('clicked_at')
                    ->label('Clicou no link')
                    ->nullable(),
            ])
            ->emptyStateHeading('Nenhuma resposta ainda')
            ->emptyStateDescription('Cada comentário que disparar uma automação aparece aqui.')
            ->defaultSort('created_at', 'desc');
    }
}
