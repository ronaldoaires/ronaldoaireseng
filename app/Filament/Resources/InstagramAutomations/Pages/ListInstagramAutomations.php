<?php

namespace App\Filament\Resources\InstagramAutomations\Pages;

use App\Filament\Resources\InstagramAutomations\InstagramAutomationResource;
use App\Services\InstagramService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListInstagramAutomations extends ListRecords
{
    protected static string $resource = InstagramAutomationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // The post list is cached for 10 minutes; a reels posted just now needs a refresh.
            Action::make('refreshMedia')
                ->label('Atualizar publicações')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->action(function () {
                    app(InstagramService::class)->forgetRecentMedia();

                    Notification::make()
                        ->title('Lista de publicações atualizada')
                        ->body('Os posts novos já aparecem no cadastro da automação.')
                        ->success()
                        ->send();
                }),

            CreateAction::make(),
        ];
    }
}
