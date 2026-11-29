<?php

namespace App\Filament\Resources\YoutubeAutomations\Pages;

use App\Filament\Resources\YoutubeAutomations\YoutubeAutomationResource;
use App\Services\YoutubeAutomationService;
use App\Services\YoutubeService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Http\Client\RequestException;
use Throwable;

class ListYoutubeAutomations extends ListRecords
{
    protected static string $resource = YoutubeAutomationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                // Confirms the keys in the .env reach the right channel.
                Action::make('testConnection')
                    ->label('Testar conexão')
                    ->icon('heroicon-o-signal')
                    ->action(function () {
                        $youtube = app(YoutubeService::class);

                        if (! $youtube->isConfigured()) {
                            Notification::make()
                                ->title('Chaves do YouTube não encontradas')
                                ->body('Preencha YOUTUBE_CLIENT_ID, YOUTUBE_CLIENT_SECRET e YOUTUBE_REFRESH_TOKEN no .env.')
                                ->danger()
                                ->send();

                            return;
                        }

                        $youtube->forgetConnection();

                        try {
                            $channel = $youtube->channel();
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title('Não foi possível conectar')
                                ->body($exception instanceof RequestException ? YoutubeService::errorMessage($exception) : $exception->getMessage())
                                ->danger()
                                ->persistent()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title('Conectado ao canal '.$channel['title'])
                            ->success()
                            ->send();
                    }),

                // The scheduler already runs every 5 minutes; this is for trying it out right away.
                Action::make('checkNow')
                    ->label('Verificar comentários agora')
                    ->icon('heroicon-o-chat-bubble-bottom-center-text')
                    ->action(function () {
                        $summary = app(YoutubeAutomationService::class)->checkComments();

                        Notification::make()
                            ->title($summary['replied'] === 1 ? '1 comentário respondido' : $summary['replied'].' comentários respondidos')
                            ->body(collect([
                                $summary['videos'].' vídeo(s) e '.$summary['comments'].' comentário(s) novo(s) conferidos.',
                                $summary['failed'] > 0 ? $summary['failed'].' resposta(s) falharam: veja o histórico.' : null,
                                ...$summary['errors'],
                            ])->filter()->implode(' '))
                            ->color($summary['errors'] === [] && $summary['failed'] === 0 ? 'success' : 'warning')
                            ->send();
                    }),

                // The video list is cached for 10 minutes; a Short posted just now needs a refresh.
                Action::make('refreshVideos')
                    ->label('Atualizar vídeos')
                    ->icon('heroicon-o-arrow-path')
                    ->action(function () {
                        app(YoutubeService::class)->forgetRecentVideos();

                        Notification::make()
                            ->title('Lista de vídeos atualizada')
                            ->body('Os vídeos novos já aparecem no cadastro da automação.')
                            ->success()
                            ->send();
                    }),
            ])
                ->label('YouTube')
                ->icon('heroicon-o-ellipsis-vertical')
                ->color('gray')
                ->button(),

            CreateAction::make(),
        ];
    }
}
