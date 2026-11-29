<?php

namespace App\Filament\Resources\YoutubeAutomations\Pages;

use App\Filament\Resources\YoutubeAutomations\Schemas\YoutubeAutomationForm;
use App\Filament\Resources\YoutubeAutomations\YoutubeAutomationResource;
use Filament\Resources\Pages\CreateRecord;

class CreateYoutubeAutomation extends CreateRecord
{
    protected static string $resource = YoutubeAutomationResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return YoutubeAutomationForm::withVideoSnapshot($data);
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
