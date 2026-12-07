<?php

namespace App\Filament\Resources\Purchases\Tables;

use App\Filament\Resources\Products\ProductResource;
use App\Models\LicenseActivation;
use App\Models\Purchase;
use App\Services\LicenseService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Size;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Query\Builder;

class PurchasesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query
                ->with(['user', 'product'])
                ->withCount(['licenseActivations as active_activations_count' => fn ($query) => $query->active()]))
            ->columns([
                TextColumn::make('paid_at')
                    ->label('Data')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('Não pago')
                    ->description(fn (Purchase $record) => 'Registrado em '.$record->created_at?->format('d/m/Y'))
                    ->sortable(),

                // Guest orders have no account: the name and phone typed at checkout identify them.
                TextColumn::make('buyer')
                    ->label('Comprador')
                    ->state(fn (Purchase $record) => $record->user?->name ?? $record->licensed_name)
                    ->description(fn (Purchase $record) => $record->user?->email ?? trim(($record->payer_phone ?? '').' · sem e-mail', ' ·'))
                    ->searchable(query: fn ($query, string $search) => $query->where(fn ($query) => $query
                        ->where('licensed_name', 'like', "%{$search}%")
                        ->orWhere('payer_phone', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($query) => $query
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")))),

                TextColumn::make('product.title')
                    ->label('Produto')
                    ->searchable()
                    ->sortable()
                    ->visibleFrom('md'),

                TextColumn::make('amount')
                    ->label('Valor')
                    ->money('BRL')
                    ->sortable()
                    // Footer total counts only paid purchases and follows the active filters.
                    ->summarize(
                        Sum::make()
                            ->label('Total pago')
                            ->money('BRL')
                            ->query(fn (Builder $query) => $query->where('status', 'paid'))
                    ),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => Purchase::statusOptions()[$state] ?? $state)
                    ->color(fn (?string $state) => match ($state) {
                        'paid' => 'success',
                        'pending' => 'warning',
                        'refunded' => 'info',
                        'failed' => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),

                TextColumn::make('payment_method')
                    ->label('Forma')
                    ->state(fn (Purchase $record) => $record->paymentMethodLabel())
                    ->description(fn (Purchase $record) => $record->notes)
                    ->visibleFrom('md'),

                // Spreadsheets only: the key the buyer types in the workbook.
                TextColumn::make('license_key')
                    ->label('Chave da planilha')
                    ->fontFamily('mono')
                    ->copyable()
                    ->placeholder('—')
                    ->description(fn (Purchase $record) => $record->license_key
                        ? $record->active_activations_count.' de '.config('licenses.max_activations').' computadores'
                        : null)
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('payment_id')
                    ->label('ID no Mercado Pago')
                    ->searchable()
                    ->copyable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(Purchase::statusOptions()),

                SelectFilter::make('source')
                    ->label('Origem')
                    ->options([
                        Purchase::SOURCE_CHECKOUT => 'Site',
                        Purchase::SOURCE_MANUAL => 'Liberado no painel',
                    ]),

                SelectFilter::make('product_id')
                    ->label('Produto')
                    ->relationship('product', 'title')
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                // Support: send this link to a buyer who lost it (it is how guests download).
                Action::make('order')
                    ->icon('heroicon-o-link')
                    ->iconButton()
                    ->size(Size::Large)
                    ->tooltip('Abrir a página do pedido')
                    ->visible(fn (Purchase $record) => $record->uuid !== null)
                    ->url(fn (Purchase $record) => route('orders.show', ['purchase' => $record->uuid]))
                    ->openUrlInNewTab(),

                Action::make('product')
                    ->icon('heroicon-o-book-open')
                    ->iconButton()
                    ->size(Size::Large)
                    ->tooltip(fn (Purchase $record) => 'Abrir '.$record->product?->title)
                    ->visible(fn (Purchase $record) => $record->product !== null)
                    ->url(fn (Purchase $record) => ProductResource::getUrl('edit', ['record' => $record->product])),

                // Support: a buyer who lost the computer and cannot open "Minha conta".
                Action::make('releaseComputers')
                    ->icon('heroicon-o-computer-desktop')
                    ->iconButton()
                    ->size(Size::Large)
                    ->tooltip('Liberar os computadores desta chave')
                    ->visible(fn (Purchase $record) => $record->active_activations_count > 0)
                    ->authorize('update')
                    ->requiresConfirmation()
                    ->modalHeading('Liberar os computadores desta chave?')
                    ->modalDescription(fn (Purchase $record) => 'Ativa em: '.$record->licenseActivations()->active()->get()
                        ->map(fn (LicenseActivation $activation) => $activation->displayName().' (usado em '.$activation->last_seen_at->format('d/m/Y').')')
                        ->join(', ').'. A planilha nesses computadores volta a pedir a chave.')
                    ->action(function (Purchase $record) {
                        $licenses = app(LicenseService::class);
                        $record->licenseActivations()->active()->get()->each(fn (LicenseActivation $activation) => $licenses->release($activation));

                        Notification::make()->title('Computadores liberados')->success()->send();
                    }),

                // Only access granted in the panel can be taken back here; paid
                // purchases follow Mercado Pago (refunds arrive by webhook).
                Action::make('revoke')
                    ->icon('heroicon-o-no-symbol')
                    ->iconButton()
                    ->size(Size::Large)
                    ->color('danger')
                    ->tooltip('Revogar acesso')
                    ->visible(fn (Purchase $record) => $record->isManual() && $record->isPaid())
                    ->authorize('update')
                    ->requiresConfirmation()
                    ->modalHeading(fn (Purchase $record) => 'Revogar o acesso de '.($record->user?->name ?? $record->licensed_name).'?')
                    ->action(function (Purchase $record) {
                        $record->update(['status' => 'cancelled']);

                        Notification::make()->title('Acesso revogado')->success()->send();
                    }),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
