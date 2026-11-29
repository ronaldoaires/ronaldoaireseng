<?php

namespace App\Filament\Resources\InstagramAutomations\Pages;

use App\Filament\Resources\InstagramAutomations\InstagramAutomationResource;
use App\Filament\Resources\InstagramAutomations\Schemas\InstagramAutomationForm;
use Filament\Resources\Pages\CreateRecord;

class CreateInstagramAutomation extends CreateRecord
{
    protected static string $resource = InstagramAutomationResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return InstagramAutomationForm::withMediaSnapshot($data);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Automação '.$this->record->name.' criada';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
