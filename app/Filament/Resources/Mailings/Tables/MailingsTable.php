<?php

namespace App\Filament\Resources\Mailings\Tables;

use App\Enums\MailingDeliveryStatus;
use App\Filament\Resources\Mailings\MailingActions;
use App\Filament\Resources\Mailings\MailingResource;
use App\Models\Mailing;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Support\Enums\Size;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class MailingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with('products')
                ->withCount([
                    'deliveries',
                    'deliveries as sent_count' => fn (Builder $query) => $query->whereIn('status', [MailingDeliveryStatus::Sent, MailingDeliveryStatus::Simulated]),
                ]))
            ->columns([
                TextColumn::make('subject')
                    ->label('Assunto')
                    ->searchable()
                    ->wrap(),

                TextColumn::make('audience')
                    ->label('Para quem')
                    ->state(fn (Mailing $record) => $record->products->isEmpty() ? 'Todos os clientes' : $record->products->pluck('title')->all())
                    ->badge()
                    ->color(fn (Mailing $record) => $record->products->isEmpty() ? 'warning' : 'gray')
                    ->visibleFrom('md'),

                TextColumn::make('situation')
                    ->label('Situação')
                    ->state(fn (Mailing $record) => $record->statusLabel())
                    ->badge()
                    ->color(fn (Mailing $record) => $record->statusColor()),

                TextColumn::make('sent_count')
                    ->label('Enviados')
                    ->state(fn (Mailing $record) => $record->isDraft() ? null : $record->sent_count.' de '.$record->deliveries_count)
                    ->placeholder('—'),

                TextColumn::make('dispatched_at')
                    ->label('Confirmado em')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—')
                    ->sortable()
                    ->visibleFrom('md'),
            ])
            ->filters([
                SelectFilter::make('products')
                    ->label('Produto')
                    ->relationship('products', 'title'),
            ])
            ->recordUrl(fn (Mailing $record) => MailingResource::getUrl($record->isDraft() ? 'edit' : 'deliveries', ['record' => $record]))
            ->recordActions([
                MailingActions::send()
                    ->iconButton()
                    ->size(Size::Large)
                    ->tooltip('Revisar e enviar'),

                EditAction::make()
                    ->iconButton()
                    ->size(Size::Large)
                    ->tooltip('Editar'),

                Action::make('deliveries')
                    ->icon('heroicon-o-queue-list')
                    ->iconButton()
                    ->size(Size::Large)
                    ->tooltip('Acompanhar o envio')
                    ->visible(fn (Mailing $record) => ! $record->isDraft())
                    ->url(fn (Mailing $record) => MailingResource::getUrl('deliveries', ['record' => $record])),

                ReplicateAction::make()
                    ->label('Duplicar')
                    ->iconButton()
                    ->size(Size::Large)
                    ->tooltip('Duplicar como rascunho')
                    ->authorize('create')
                    ->excludeAttributes(['dispatched_at', 'paused_at', 'completed_at', 'last_error', 'deliveries_count', 'sent_count'])
                    ->beforeReplicaSaved(fn (Mailing $replica) => $replica->subject = Str::limit('Cópia de '.$replica->subject, 150, ''))
                    ->after(fn (Mailing $replica, Mailing $record) => $replica->products()->sync($record->products->modelKeys()))
                    ->successNotificationTitle('Rascunho criado'),

                DeleteAction::make()
                    ->iconButton()
                    ->size(Size::Large)
                    ->tooltip('Excluir rascunho')
                    ->successNotificationTitle('Rascunho excluído'),
            ])
            ->emptyStateHeading('Nenhum aviso ainda')
            ->emptyStateDescription('Avise quem comprou quando sair uma versão nova, ou mande uma novidade para todos.')
            ->defaultSort('created_at', 'desc');
    }
}
