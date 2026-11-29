<?php

namespace App\Notifications;

use App\Http\Controllers\Site\AccessLinkController;
use App\Models\Product;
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

        return $message
            ->action('Abrir minha biblioteca', AccessLinkController::linkFor($notifiable))
            ->line('O botão entra na sua conta sem senha e vale por '.AccessLinkController::VALID_DAYS.' dias. Depois disso, peça um novo link no site.')
            ->line('Não compartilhe este e-mail: quem tiver o link entra na sua conta.');
    }
}
