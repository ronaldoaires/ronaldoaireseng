<?php

namespace App\Filament\Resources\InstagramAutomations\Tables;

use App\Filament\Resources\InstagramAutomations\Schemas\InstagramAutomationForm;
use App\Models\InstagramAutomation;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Size;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class InstagramAutomationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('media_thumbnail_url')
                    ->label('')
                    ->square()
                    ->extraImgAttributes(['referrerpolicy' => 'no-referrer']),

                TextColumn::make('name')
                    ->label('Nome')
                    ->description(fn (InstagramAutomation $record) => $record->media_id === null
                        ? 'Qualquer publicação'
                        : (Str::limit(Str::squish((string) $record->media_caption), 40) ?: 'Publicação sem legenda'))
                    ->tooltip(fn (InstagramAutomation $record) => filled($record->media_caption)
                        ? Str::limit(Str::squish($record->media_caption), 300)
                        : null)
                    ->url(fn (InstagramAutomation $record) => $record->media_permalink, shouldOpenInNewTab: true)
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
                    ->label('Directs')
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
                    ->disabled(fn (InstagramAutomation $record) => ! auth()->user()->can('update', $record))
                    ->afterStateUpdated(fn (InstagramAutomation $record, bool $state) => Notification::make()
                        ->title('Automação '.$record->name.($state ? ' ativada' : ' desativada'))
                        ->success()
                        ->send())
                    ->tooltip(fn (InstagramAutomation $record) => 'Clique para '.($record->is_active ? 'desativar' : 'ativar').' a automação'),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Ativa'),
            ])
            ->recordActions([
                EditAction::make()
                    ->iconButton()
                    ->size(Size::Large)
                    ->tooltip(fn (InstagramAutomation $record) => 'Editar '.$record->name),

                // Copies everything but the post, which is the only thing left to choose.
                ReplicateAction::make()
                    ->label('Duplicar')
                    ->iconButton()
                    ->size(Size::Large)
                    ->tooltip(fn (InstagramAutomation $record) => 'Duplicar '.$record->name)
                    ->authorize('create')
                    ->modalHeading(fn (InstagramAutomation $record) => 'Duplicar '.$record->name)
                    ->modalDescription('Escolha o novo post. Palavras-chave, mensagem, link e respostas são copiados, e a automação já começa ativa.')
                    ->modalSubmitActionLabel('Duplicar')
                    // The counter column is loaded with the record but is not a table column.
                    ->excludeAttributes(['media_id', 'media_caption', 'media_thumbnail_url', 'media_permalink', 'click_count', 'sent_runs_count'])
                    ->mutateRecordDataUsing(fn (array $data, InstagramAutomation $record) => [
                        ...$data,
                        'name' => Str::limit('Cópia de '.$record->name, 120, ''),
                    ])
                    ->schema([
                        InstagramAutomationForm::mediaSelect()
                            ->label('Novo post ou reels')
                            ->required()
                            ->helperText('Acabou de postar e não aparece? Use "Atualizar publicações" no topo da lista.'),

                        TextInput::make('name')
                            ->label('Nome')
                            ->required()
                            ->maxLength(120),
                    ])
                    ->beforeReplicaSaved(fn (InstagramAutomation $replica) => $replica->fill([
                        ...InstagramAutomationForm::withMediaSnapshot($replica->attributesToArray()),
                        'is_active' => true,
                    ]))
                    ->successNotificationTitle(fn (InstagramAutomation $replica) => 'Automação '.$replica->name.' criada e ativa'),

                DeleteAction::make()
                    ->iconButton()
                    ->size(Size::Large)
                    ->tooltip(fn (InstagramAutomation $record) => 'Excluir '.$record->name)
                    ->modalDescription('O histórico de envios desta automação também será apagado.')
                    ->successNotificationTitle(fn (InstagramAutomation $record) => 'Automação '.$record->name.' excluída'),
            ])
            ->emptyStateHeading('Nenhuma automação ainda')
            ->emptyStateDescription('Crie uma para mandar um Direct a quem comentar uma palavra-chave no seu post.')
            ->defaultSort('created_at', 'desc');
    }
}
