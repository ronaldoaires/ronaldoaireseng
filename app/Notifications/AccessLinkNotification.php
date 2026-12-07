<?php

namespace App\Notifications;

use App\Http\Controllers\Site\AccessLinkController;
use App\Models\Product;
use App\Models\Purchase;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sign-in link to the library, sent when a purchase is approved and when the
 * buyer asks for it again. Buyers from the guest checkout have no password:
 * this link is how they get in, and opening it confirms the e-mail.
 */
class AccessLinkNotification extends Notification
{
    public function __construct(private readonly ?Product $product = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->greeting('Olá!');

        if ($this->product) {
            $message->subject('Seu acesso: '.$this->product->title)
                ->line('Seu pagamento foi confirmado. '.$this->product->title.' já está na sua biblioteca.');
        } else {
            $message->subject('Seu link de acesso')
                ->line('Recebemos um pedido de acesso às suas compras.');
        }

        // Spreadsheets: the key and the macro unblock step, so the buyer can start from the e-mail alone.
        $licenseKey = $this->licenseKeyFor($notifiable);

        if ($licenseKey) {
            $message->line('**Sua chave de ativação: '.$licenseKey.'**')
                ->line('Na primeira vez que abrir a planilha, escolha "Já comprei" e cole a chave. Ela vale para '.config('licenses.max_activations').' computadores.')
                ->line('Antes de abrir, libere as macros: clique com o botão direito no arquivo baixado, Propriedades, marque Desbloquear e clique em OK.');
        }

        return $message
            ->action('Abrir minha biblioteca', AccessLinkController::linkFor($notifiable))
            ->line('O botão entra na sua conta sem senha e vale por '.AccessLinkController::VALID_DAYS.' dias. Depois disso, peça um novo link no site.')
            ->line('Não compartilhe este e-mail: quem tiver o link entra na sua conta.');
    }

    private function licenseKeyFor(object $notifiable): ?string
    {
        if (! $this->product || ! isset($notifiable->id)) {
            return null;
        }

        return Purchase::query()
            ->paid()
            ->where('user_id', $notifiable->id)
            ->where('product_id', $this->product->id)
            ->value('license_key');
    }
}
