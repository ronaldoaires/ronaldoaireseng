<?php

namespace App\Mail;

use App\Enums\MailingOrigin;
use App\Models\Mailing;
use App\Models\MailingDelivery;
use App\Support\RichContent;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Str;

/**
 * The e-mail of a mailing. Without a delivery it is the preview or the test
 * sent to the admin, so it has no unsubscribe link.
 */
class MailingMail extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly Mailing $mailing,
        public readonly ?MailingDelivery $delivery = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->mailing->subject,
            replyTo: [new Address((string) config('legal.email'), (string) config('legal.owner'))],
        );
    }

    /**
     * Gmail and Outlook show their own "unsubscribe" button with these headers,
     * which people use instead of reporting spam.
     */
    public function headers(): Headers
    {
        if (! $this->delivery) {
            return new Headers;
        }

        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->unsubscribeUrl().'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function content(): Content
    {
        $html = (string) RichContent::render($this->mailing->body);

        return new Content(
            view: 'mail.mailing',
            text: 'mail.mailing-text',
            with: [
                'body' => $html,
                'plainBody' => self::toPlainText($html),
                'greetingName' => $this->firstName(),
                'productTitles' => $this->mailing->products->pluck('title')->join(', ', ' e '),
                // Preview and test: shows the sentence most people will read.
                'origin' => $this->delivery->origin ?? ($this->mailing->products->isEmpty() ? MailingOrigin::Account : MailingOrigin::Buyer),
                'unsubscribeUrl' => $this->delivery ? $this->unsubscribeUrl() : null,
            ],
        );
    }

    private function unsubscribeUrl(): string
    {
        return route('mailings.unsubscribe', ['token' => $this->delivery->token]);
    }

    private function firstName(): ?string
    {
        return filled($this->delivery?->name) ? Str::before(trim($this->delivery->name), ' ') : null;
    }

    /**
     * Plain-text version: e-mails without one score worse in spam filters.
     */
    private static function toPlainText(string $html): string
    {
        $text = preg_replace('~<a\b[^>]*href="([^"]+)"[^>]*>(.*?)</a>~is', '$2 ($1)', $html);
        $text = preg_replace('~<li\b[^>]*>\s*(?:<p\b[^>]*>)?~i', '- ', $text);
        $text = preg_replace('~<br\s*/?>~i', "\n", $text);
        $text = preg_replace('~</(p|h2|h3|ul|ol|li|blockquote)>~i', "\n\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("~\n{3,}~", "\n\n", $text);

        return trim($text);
    }
}
