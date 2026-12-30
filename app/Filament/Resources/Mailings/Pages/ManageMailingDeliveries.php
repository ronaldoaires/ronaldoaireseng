<?php

namespace App\Filament\Resources\Mailings\Pages;

use App\Enums\MailingDeliveryStatus;
use App\Enums\MailingOrigin;
use App\Filament\Resources\Mailings\MailingResource;
use App\Models\Mailing;
use App\Models\MailingDelivery;
use App\Services\Mailing\MailingDispatcher;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRelatedRecords;
use Filament\Support\Enums\Size;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Who received a confirmed mailing, with pause and retry.
 */
class ManageMailingDeliveries extends ManageRelatedRecords
{
    protected static string $resource = MailingResource::class;

    protected static string $relationship = 'deliveries';

    public function getTitle(): string|Htmlable
    {
        return $this->getRecord()->subject;
    }

    public function getBreadcrumb(): string
    {
        return 'Envios';
    }

    public function getSubheading(): string|Htmlable|null
    {
        /** @var Mailing $mailing */
        $mailing = $this->getRecord()->refresh();
        $counts = $mailing->deliveries()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $summary = collect(MailingDeliveryStatus::cases())
            ->filter(fn (MailingDeliveryStatus $status) => $counts->has($status->value))
            ->map(fn (MailingDeliveryStatus $status) => $status->getLabel().': '.$counts[$status->value])
            ->join(' · ');

        return collect([$mailing->statusLabel(), $summary, $mailing->last_error])->filter()->join('. ');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pause')
                ->label('Pausar')
                ->icon('heroicon-o-pause')
                ->color('warning')
                ->authorize(fn () => auth()->user()->can('control', $this->getRecord()))
                ->visible(fn () => $this->getRecord()->completed_at === null && ! $this->getRecord()->isPaused())
                ->action(function (MailingDispatcher $dispatcher) {
                    $dispatcher->pause($this->getRecord());
                    Notification::make()->title('Envio pausado')->body('Quem está na fila espera até você retomar.')->success()->send();
                }),

            Action::make('resume')
                ->label('Retomar')
                ->icon('heroicon-o-play')
                ->authorize(fn () => auth()->user()->can('control', $this->getRecord()))
                ->visible(fn () => $this->getRecord()->isPaused())
                ->action(function (MailingDispatcher $dispatcher) {
                    $dispatcher->resume($this->getRecord());
                    Notification::make()->title('Envio retomado')->success()->send();
                }),

            Action::make('retryFailed')
                ->label('Tentar de novo as falhas')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->authorize(fn () => auth()->user()->can('control', $this->getRecord()))
                ->visible(fn () => $this->getRecord()->deliveries()->where('status', MailingDeliveryStatus::Failed)->exists())
                ->action(function (MailingDispatcher $dispatcher) {
                    $count = $dispatcher->retryFailed($this->getRecord());
                    Notification::make()->title($count === 1 ? '1 e-mail voltou para a fila' : $count.' e-mails voltaram para a fila')->success()->send();
                }),

            Action::make('back')
                ->label('Voltar')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->url(MailingResource::getUrl('index')),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel('envio')
            ->pluralModelLabel('envios')
            ->poll(fn () => $this->getRecord()->completed_at === null ? '10s' : null)
            ->columns([
                TextColumn::make('email')
                    ->label('Pessoa')
                    ->description(fn (MailingDelivery $record) => $record->name)
                    ->placeholder('Conta encerrada')
                    ->searchable(['email', 'name']),

                TextColumn::make('origin')
                    ->label('Por quê')
                    ->visibleFrom('md'),

                TextColumn::make('status')
                    ->label('Situação')
                    ->badge(),

                TextColumn::make('attempted_at')
                    ->label('Última tentativa')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—')
                    ->visibleFrom('md'),

                TextColumn::make('detail')
                    ->label('Observação')
                    ->placeholder('—')
                    ->wrap(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Situação')->options(MailingDeliveryStatus::class),
                SelectFilter::make('origin')->label('Por quê')->options(MailingOrigin::class),
            ])
            ->recordActions([
                Action::make('retry')
                    ->icon('heroicon-o-arrow-path')
                    ->iconButton()
                    ->size(Size::Large)
                    ->tooltip('Enviar de novo')
                    ->authorize(fn () => auth()->user()->can('control', $this->getRecord()))
                    ->visible(fn (MailingDelivery $record) => $record->email !== null
                        && in_array($record->status, [MailingDeliveryStatus::Failed, MailingDeliveryStatus::Unknown], true))
                    ->requiresConfirmation()
                    ->modalHeading(fn (MailingDelivery $record) => 'Enviar de novo para '.$record->email.'?')
                    ->modalDescription(fn (MailingDelivery $record) => $record->status === MailingDeliveryStatus::Unknown
                        ? 'Não dá para saber se o primeiro chegou. A pessoa pode receber duas vezes.'
                        : null)
                    ->action(function (MailingDelivery $record, MailingDispatcher $dispatcher) {
                        $dispatcher->retry($record);
                        Notification::make()->title('Voltou para a fila')->success()->send();
                    }),
            ])
            ->defaultSort('id');
    }
}
