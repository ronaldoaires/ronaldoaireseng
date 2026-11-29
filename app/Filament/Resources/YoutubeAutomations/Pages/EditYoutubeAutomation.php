<?php

namespace App\Filament\Resources\YoutubeAutomations\Pages;

use App\Filament\Resources\YoutubeAutomations\Schemas\YoutubeAutomationForm;
use App\Filament\Resources\YoutubeAutomations\YoutubeAutomationResource;
use App\Models\YoutubeAutomation;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

/**
 * @property YoutubeAutomation $record
 */
class EditYoutubeAutomation extends EditRecord
{
    protected static string $resource = YoutubeAutomationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('testComment')
                ->label('Testar comentário')
                ->icon('heroicon-o-beaker')
                ->color('gray')
                ->modalHeading('Testar um comentário')
                ->modalDescription('Confere se o comentário dispararia esta automação, com as regras já salvas. Nada é publicado.')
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
                            ->title('Dispararia a resposta')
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
                ->successNotificationTitle(fn (YoutubeAutomation $record) => 'Automação '.$record->name.' excluída'),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return YoutubeAutomationForm::withVideoSnapshot($data);
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Automação '.$this->record->name.' salva';
    }
}
