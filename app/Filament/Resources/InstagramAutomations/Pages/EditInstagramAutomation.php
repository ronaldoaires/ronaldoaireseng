<?php

namespace App\Filament\Resources\InstagramAutomations\Pages;

use App\Filament\Resources\InstagramAutomations\InstagramAutomationResource;
use App\Filament\Resources\InstagramAutomations\Schemas\InstagramAutomationForm;
use App\Models\InstagramAutomation;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

/**
 * @property InstagramAutomation $record
 */
class EditInstagramAutomation extends EditRecord
{
    protected static string $resource = InstagramAutomationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Webhooks never reach a local machine, so the keyword rule can be tried here.
            Action::make('testComment')
                ->label('Testar comentário')
                ->icon('heroicon-o-beaker')
                ->color('gray')
                ->modalHeading('Testar um comentário')
                ->modalDescription('Confere se o comentário dispararia esta automação, com as regras já salvas. Nada é enviado.')
                ->modalSubmitActionLabel('Testar')
                ->schema([
                    TextInput::make('comment')
                        ->label('Comentário')
                        ->placeholder('Ex: Me manda o LINK!')
                        ->required()
                        ->maxLength(500),
                ])
                ->action(function (array $data) {
                    if ($this->record->matchesComment($data['comment'])) {
                        Notification::make()
                            ->title('Dispararia o Direct')
                            ->body($this->record->is_active ? null : 'A automação está desligada. Ative para valer de verdade.')
                            ->success()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title('Não dispararia')
                        ->body('Nenhuma palavra-chave bateu com o comentário.')
                        ->warning()
                        ->send();
                }),

            DeleteAction::make()
                ->successNotificationTitle(fn (InstagramAutomation $record) => 'Automação '.$record->name.' excluída'),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return InstagramAutomationForm::withMediaSnapshot($data);
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Automação '.$this->record->name.' salva';
    }
}
