<?php

namespace App\Services;

use App\Models\Purchase;
use UnexpectedValueException;

/**
 * Starts the payment of a saved purchase: Pix on our own order page, or
 * card on Mercado Pago's Checkout Pro.
 */
class CheckoutPaymentService
{
    public function __construct(private readonly MercadoPagoService $mercadoPago) {}

    /**
     * Creates a new Pix QR Code for the purchase and keeps it on the order.
     */
    public function startPix(Purchase $purchase): void
    {
        $buyer = $purchase->user;

        $pix = $this->mercadoPago->createPixPayment(
            $purchase,
            // Mercado Pago requires a payer e-mail; a guest may not have given one.
            $buyer?->email ?? (string) config('services.mercadopago.payer_email'),
            $purchase->licensed_name ?: (string) $buyer?->name,
            $purchase->payer_cpf ?? $buyer?->cpf,
        );

        $purchase->update([
            'status' => 'pending',
            'payment_id' => $pix['id'],
            'payment_url' => null,
            'payment_method' => 'pix',
            'pix_qr_code' => $pix['qr_code'],
            'pix_qr_image' => $pix['qr_image'],
            'pix_expires_at' => $pix['expires_at'],
        ]);
    }

    /**
     * Creates the card checkout and returns the URL where the buyer pays.
     */
    public function startCard(Purchase $purchase): string
    {
        // Without an account, Mercado Pago asks for the e-mail on its own page.
        $preference = $this->mercadoPago->createPreference($purchase, $purchase->user?->email);
        $paymentUrl = $preference['init_point'] ?? null;

        if (! is_string($paymentUrl) || ! str_starts_with($paymentUrl, 'https://')) {
            throw new UnexpectedValueException('Mercado Pago did not return a secure checkout URL.');
        }

        $purchase->update(['payment_url' => $paymentUrl] + Purchase::withoutPix());

        return $paymentUrl;
    }
}
