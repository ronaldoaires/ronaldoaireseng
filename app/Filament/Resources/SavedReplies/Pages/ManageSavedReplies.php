<?php

namespace App\Filament\Resources\SavedReplies\Pages;

use App\Filament\Resources\SavedReplies\SavedReplyResource;
use App\Models\SavedReply;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSavedReplies extends ManageRecords
{
    protected static string $resource = SavedReplyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->mutateDataUsing(fn (array $data) => [
                    ...$data,
                    'sort_order' => (int) SavedReply::query()->max('sort_order') + 1,
                ])
                ->successNotificationTitle('Resposta pronta criada'),
        ];
    }
}
