<?php

namespace App\Filament\Resources\YoutubeAutomations\Tables;

use App\Models\YoutubeAutomation;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Size;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class YoutubeAutomationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('video_thumbnail_url')
                    ->label('')
                    ->imageWidth(64)
                    ->imageHeight(36)
                    ->extraImgAttributes(['referrerpolicy' => 'no-referrer', 'style' => 'object-fit:cover;border-radius:6px']),

                TextColumn::make('name')
                    ->label('Nome')
                    ->description(fn (YoutubeAutomation $record) => Str::limit(Str::squish((string) $record->video_title), 40) ?: 'Vídeo sem título')
                    ->tooltip(fn (YoutubeAutomation $record) => $record->video_title)
                    ->url(fn (YoutubeAutomation $record) => 'https://www.youtube.com/watch?v='.$record->video_id, shouldOpenInNewTab: true)
                    ->searchable()
                    ->sortable(),

                TextColumn::make('keywords')
                    ->label('Palavras-chave')
                    ->badge()
                    ->limitList(3),

                TextColumn::make('match_type')
                    ->label('Comparação')
                    ->visibleFrom('lg'),

                TextColumn::make('sent_runs_count')
                    ->label('Respostas')
                    ->counts('sentRuns')
                    ->numeric()
                    ->sortable(),

                TextColumn::make('click_count')
                    ->label('Cliques')
                    ->numeric()
                    ->sortable(),

                ToggleColumn::make('is_active')
                    ->label('Ativa')
                    ->sortable()
                    // The toggle writes straight to the record, so the policy must be checked by hand.
                    ->disabled(fn (YoutubeAutomation $record) => ! auth()->user()->can('update', $record))
                    ->afterStateUpdated(fn (YoutubeAutomation $record, bool $state) => Notification::make()
                        ->title('Automação '.$record->name.($state ? ' ativada' : ' desativada'))
                        ->body($state ? 'Só os comentários feitos a partir de agora serão respondidos.' : null)
                        ->success()
                        ->send())
                    ->tooltip(fn (YoutubeAutomation $record) => 'Clique para '.($record->is_active ? 'desativar' : 'ativar').' a automação'),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Ativa'),
            ])
            ->recordActions([
                EditAction::make()
                    ->iconButton()
                    ->size(Size::Large)
                    ->tooltip(fn (YoutubeAutomation $record) => 'Editar '.$record->name),

                DeleteAction::make()
                    ->iconButton()
                    ->size(Size::Large)
                    ->tooltip(fn (YoutubeAutomation $record) => 'Excluir '.$record->name)
                    ->modalDescription('O histórico de respostas desta automação também será apagado. As respostas já publicadas no YouTube continuam lá.')
                    ->successNotificationTitle(fn (YoutubeAutomation $record) => 'Automação '.$record->name.' excluída'),
            ])
            ->emptyStateHeading('Nenhuma automação ainda')
            ->emptyStateDescription('Crie uma para responder com o link quem comentar uma palavra-chave no seu vídeo.')
            ->defaultSort('created_at', 'desc');
    }
}
