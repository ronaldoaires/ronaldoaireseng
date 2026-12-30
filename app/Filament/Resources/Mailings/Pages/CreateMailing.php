<?php

namespace App\Filament\Resources\Mailings\Pages;

use App\Filament\Resources\Mailings\MailingResource;
use App\Models\Product;
use Filament\Resources\Pages\CreateRecord;

class CreateMailing extends CreateRecord
{
    protected static string $resource = MailingResource::class;

    protected static bool $canCreateAnother = false;

    /**
     * "Avisar compradores" on the product page opens this one with the product chosen.
     */
    protected function afterFill(): void
    {
        $product = Product::withTrashed()->find(request()->integer('produto'));

        if ($product) {
            $this->data['products'] = [$product->id];
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Rascunho salvo. Nada foi enviado ainda.';
    }

    protected function getRedirectUrl(): string
    {
        return MailingResource::getUrl('edit', ['record' => $this->record]);
    }
}
