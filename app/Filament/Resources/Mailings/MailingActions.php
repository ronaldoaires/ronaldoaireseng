<?php

namespace App\Filament\Resources\Mailings;

use App\Mail\MailingMail;
use App\Models\Mailing;
use App\Services\Mailing\MailingAudience;
use App\Services\Mailing\MailingDispatcher;
use App\Services\Mailing\MailingSender;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Hidden;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

use function Illuminate\Support\defer;

/**
 * Actions shared by the table and by the edit page.
 */
class MailingActions
{
    /**
     * Shows who receives it and how it looks, then confirms. The hidden
     * fingerprint ties the confirmation to what was on the screen.
     */
    public static function send(): Action
    {
        return Action::make('send')
            ->label('Revisar e enviar')
            ->icon('heroicon-o-paper-airplane')
            ->authorize('update')
            ->modalHeading('Revisar e enviar')
            ->modalWidth(Width::ThreeExtraLarge)
            ->modalSubmitActionLabel('Enviar agora')
            ->modalContent(function (Mailing $record): View {
                return view('filament.mailings.review', [
                    'mailing' => $record,
                    'audience' => MailingAudience::for($record),
                    'html' => (new MailingMail($record))->render(),
                    'simulated' => self::isSimulated(),
                    'isLocal' => app()->isLocal(),
                ]);
            })
            ->fillForm(fn (Mailing $record) => ['fingerprint' => self::fingerprint($record)])
            ->schema([
                Hidden::make('fingerprint'),

                // Sending to everyone is the easy mistake: an empty field. It asks for one more click.
                Checkbox::make('everyone')
                    ->label('Confirmo: este aviso vai para todos os clientes, não só para quem comprou um produto.')
                    ->visible(fn (Mailing $record) => $record->products()->doesntExist())
                    ->accepted()
                    ->validationMessages(['accepted' => 'Marque para confirmar, ou cancele e escolha os produtos.']),
            ])
            ->action(function (Mailing $record, array $data, Action $action) {
                try {
                    app(MailingDispatcher::class)->confirm($record, (string) $data['fingerprint']);
                } catch (ValidationException $exception) {
                    Notification::make()->title($exception->getMessage())->warning()->persistent()->send();
                    $action->cancel();
                }

                // First batch right after the response; the scheduler takes it from there.
                defer(fn () => app(MailingSender::class)->run());

                Notification::make()
                    ->title('Envio confirmado')
                    ->body('Os e-mails saem aos poucos. Acompanhe por aqui.')
                    ->success()
                    ->send();

                $action->redirect(MailingResource::getUrl('deliveries', ['record' => $record]));
            });
    }

    public static function test(): Action
    {
        return Action::make('test')
            ->label('Enviar teste para mim')
            ->icon('heroicon-o-beaker')
            ->color('gray')
            ->authorize('view')
            ->requiresConfirmation()
            ->modalHeading('Enviar um teste?')
            ->modalDescription(fn () => 'Vai só para '.auth()->user()->email.', com a versão salva do aviso.')
            ->modalSubmitActionLabel('Enviar teste')
            ->action(function (Mailing $record) {
                try {
                    Mail::to(auth()->user()->email)->send(new MailingMail($record));
                } catch (TransportExceptionInterface $exception) {
                    report($exception);
                    Notification::make()
                        ->title('O servidor de e-mail não aceitou o teste')
                        ->body('Confira os dados MAIL_ do .env e tente de novo.')
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title(self::isSimulated() ? 'Teste gravado no log (envio desligado neste ambiente)' : 'Teste enviado para '.auth()->user()->email)
                    ->success()
                    ->send();
            });
    }

    public static function fingerprint(Mailing $mailing): string
    {
        return app(MailingDispatcher::class)->fingerprint($mailing, MailingAudience::for($mailing));
    }

    private static function isSimulated(): bool
    {
        return in_array(config('mail.mailers.'.config('mail.default').'.transport'), ['log', 'array'], true);
    }
}
