<?php

namespace App\Services;

use App\Models\Purchase;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use UnexpectedValueException;

/**
 * Thin wrapper over the Mercado Pago REST API (no SDK).
 * Every call throws Illuminate\Http\Client\RequestException on a 4xx/5xx answer.
 */
class MercadoPagoService
{
    private function client(): PendingRequest
    {
        return Http::baseUrl('https://api.mercadopago.com')
            ->withToken((string) config('services.mercadopago.access_token'))
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(15);
    }

    /** Minutes a Pix QR Code can be paid before a new one is needed. */
    public const PIX_MINUTES = 30;

    /**
     * Creates a Checkout Pro preference for a one-off product purchase (card).
     * The answer carries the init_point where the customer pays.
     */
    public function createPreference(Purchase $purchase, ?string $email): array
    {
        $this->keepTwoDecimals();

        $product = $purchase->product;
        $returnUrl = route('orders.show', ['purchase' => $purchase->uuid]);

        return $this->client()->post('/checkout/preferences', array_filter([
            'items' => [[
                'id' => (string) $product->id,
                'title' => $product->title,
                'description' => $product->type->getLabel().' digital',
                'category_id' => 'learnings',
                'quantity' => 1,
                'currency_id' => 'BRL',
                'unit_price' => round((float) $purchase->amount, 2),
            ]],
            'payer' => $email ? ['email' => $email] : null,
            // The prefix identifies our purchases in the webhook.
            'external_reference' => 'purchase-'.$purchase->id,
            'back_urls' => [
                'success' => $returnUrl,
                'pending' => $returnUrl,
                'failure' => $returnUrl,
            ],
            'auto_return' => 'approved',
            'notification_url' => route('webhooks.mercadopago'),
        ], fn ($value) => $value !== null))->throw()->json();
    }

    /**
     * Creates a Pix payment, paid with the QR Code shown on our own order page.
     *
     * @return array{id: string, qr_code: string, qr_image: ?string, expires_at: Carbon}
     */
    public function createPixPayment(Purchase $purchase, string $email, string $name, ?string $cpf): array
    {
        $this->keepTwoDecimals();

        $expiresAt = now()->addMinutes(self::PIX_MINUTES);
        [$firstName, $lastName] = array_pad(explode(' ', trim($name), 2), 2, '');

        $payer = array_filter([
            'email' => $email,
            'first_name' => $firstName,
            'last_name' => $lastName,
        ]);

        if (filled($cpf)) {
            $payer['identification'] = ['type' => 'CPF', 'number' => $cpf];
        }

        $payment = $this->client()
            // A retried request must not create a second charge.
            ->withHeaders(['X-Idempotency-Key' => 'purchase-'.$purchase->id.'-'.Str::uuid()])
            ->post('/v1/payments', [
                'transaction_amount' => round((float) $purchase->amount, 2),
                'description' => $purchase->product->title,
                'payment_method_id' => 'pix',
                'external_reference' => 'purchase-'.$purchase->id,
                'notification_url' => route('webhooks.mercadopago'),
                'date_of_expiration' => $expiresAt->format('Y-m-d\TH:i:s.vP'),
                'payer' => $payer,
            ])->throw()->json();

        $data = $payment['point_of_interaction']['transaction_data'] ?? [];

        if (! isset($payment['id']) || blank($data['qr_code'] ?? null)) {
            throw new UnexpectedValueException('Mercado Pago did not return a Pix QR Code.');
        }

        return [
            'id' => (string) $payment['id'],
            'qr_code' => (string) $data['qr_code'],
            'qr_image' => $data['qr_code_base64'] ?? null,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Some hosts set serialize_precision=17, which turns 49.9 into 49.899999999999999
     * in the JSON body. Mercado Pago rejects anything beyond two decimals.
     */
    private function keepTwoDecimals(): void
    {
        ini_set('serialize_precision', '-1');
    }

    public function getPayment(string|int $id): array
    {
        return $this->client()->get("/v1/payments/{$id}")->throw()->json();
    }

    /**
     * Id of the resource a webhook is about. PHP turns the dot of "data.id" into
     * an underscore in query strings, so both spellings are checked.
     */
    public function notificationId(Request $request): ?string
    {
        $id = $request->query->get('data_id')
            ?? $request->query->get('data.id')
            ?? $request->input('data.id');

        return filled($id) ? (string) $id : null;
    }

    /**
     * Validates the x-signature header: HMAC-SHA256 of "id:{data.id};request-id:{x-request-id};ts:{ts};".
     */
    public function hasValidSignature(Request $request): bool
    {
        $secret = (string) config('services.mercadopago.webhook_secret');
        $header = (string) $request->header('x-signature');
        $requestId = (string) $request->header('x-request-id');

        if ($secret === '' || $header === '') {
            return false;
        }

        $parts = [];

        foreach (explode(',', $header) as $chunk) {
            $pair = explode('=', trim($chunk), 2);

            if (count($pair) === 2) {
                $parts[$pair[0]] = $pair[1];
            }
        }

        if (! isset($parts['ts'], $parts['v1'])) {
            return false;
        }

        $dataId = $this->notificationId($request);
        $manifest = ($dataId !== null ? 'id:'.strtolower($dataId).';' : '')
            .($requestId !== '' ? 'request-id:'.$requestId.';' : '')
            .'ts:'.$parts['ts'].';';

        return hash_equals(hash_hmac('sha256', $manifest, $secret), $parts['v1']);
    }
}
