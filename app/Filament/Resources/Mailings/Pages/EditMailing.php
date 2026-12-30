<?php

namespace App\Filament\Resources\Mailings\Pages;

use App\Filament\Resources\Mailings\MailingActions;
use App\Filament\Resources\Mailings\MailingResource;
use App\Models\Mailing;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

/**
 * @property Mailing $record
 */
class EditMailing extends EditRecord
{
    protected static string $resource = MailingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // The review shows the saved version, so what is on the screen is saved first.
            MailingActions::send()->mountUsing(function (Schema $schema, Mailing $record) {
                $this->save(shouldRedirect: false, shouldSendSavedNotification: false);

                $schema->fill([
                    'fingerprint' => MailingActions::fingerprint($record->refresh()),
                ]);
            }),

            MailingActions::test()->mountUsing(fn () => $this->save(shouldRedirect: false, shouldSendSavedNotification: false)),

            DeleteAction::make()
                ->successNotificationTitle('Rascunho excluído'),
        ];
    }

    /**
     * The form may stay open in another tab while the mailing is confirmed.
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        abort_unless(Mailing::query()->lockForUpdate()->findOrFail($record->getKey())->isDraft(), 403);

        return parent::handleRecordUpdate($record, $data);
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Rascunho salvo';
    }
}
