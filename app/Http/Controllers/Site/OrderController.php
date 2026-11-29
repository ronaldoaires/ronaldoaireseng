<?php

namespace App\Http\Controllers\Site;

use App\Enums\ProductType;
use App\Http\Controllers\Controller;
use App\Models\ProductFile;
use App\Models\Purchase;
use App\Models\User;
use App\Rules\NotDisposableEmail;
use App\Services\CheckoutPaymentService;
use App\Services\LicensedPdfService;
use App\Services\MercadoPagoService;
use App\Services\PurchaseSyncService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Order page of the checkout (/pedido/{uuid}): Pix QR Code, payment status
 * and, once paid, the downloads. It works without an account, so a buyer
 * who lost the connection or closed the tab comes back to the same order.
 *
 * The link is the buyer's key, like a download link sent by e-mail: the code
 * is unguessable and only the buyer gets it. It delivers the files for
 * Purchase::LINK_DAYS days and Purchase::LINK_DOWNLOADS downloads. Sharing it
 * gains little: every ebook PDF carries the buyer's name. For lasting access
 * the buyer gives an e-mail and the purchase goes to a library (claim()).
 */
class OrderController extends Controller
{
    private const COOKIE = 'orders';

    private const COOKIE_DAYS = 30;

    private const MAX_REMEMBERED = 10;

    /** Seconds between two status checks on Mercado Pago for the same order. */
    private const SYNC_INTERVAL = 10;

    /**
     * Lets this browser open the order's downloads.
     */
    public static function remember(Request $request, Purchase $purchase): void
    {
        $uuids = array_values(array_unique([$purchase->uuid, ...self::rememberedUuids($request)]));

        Cookie::queue(
            self::COOKIE,
            json_encode(array_slice($uuids, 0, self::MAX_REMEMBERED)),
            self::COOKIE_DAYS * 24 * 60,
        );
    }

    /**
     * Order codes placed from this browser.
     *
     * @return array<int, string>
     */
    public static function rememberedUuids(Request $request): array
    {
        $uuids = json_decode((string) $request->cookie(self::COOKIE), true);

        return is_array($uuids) ? array_values(array_filter($uuids, 'is_string')) : [];
    }

    /**
     * Same e-mail rules as the sign-up: a typo in the domain is caught before
     * the access link goes to an address nobody reads.
     *
     * @return array<int, mixed>
     */
    public static function emailRules(): array
    {
        return [
            'required',
            'string',
            'max:255',
            Rule::email()->rfcCompliant(strict: true)->validateMxRecord()->preventSpoofing(),
            'regex:/^[a-z0-9._%+\-]+@/',
            new NotDisposableEmail,
        ];
    }

    private static function isOwner(Request $request, Purchase $purchase): bool
    {
        return $purchase->user_id !== null && $request->user()?->id === $purchase->user_id;
    }

    public function show(Request $request, Purchase $purchase, MercadoPagoService $mercadoPago, PurchaseSyncService $sync): View
    {
        // Back from the card checkout: payment_id comes in the query string, so it is
        // only a hint. The payment is read from Mercado Pago and must belong to this order.
        $paymentId = (string) $request->query('payment_id');

        if (ctype_digit($paymentId) && ! $purchase->isPaid()) {
            try {
                $payment = $mercadoPago->getPayment($paymentId);

                if (($payment['external_reference'] ?? null) === 'purchase-'.$purchase->id) {
                    $sync->syncPayment($payment);
                    $purchase->refresh();
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        // Keeps the order in this browser too, for a buyer who opens the link elsewhere.
        self::remember($request, $purchase);

        $purchase->load(['product.files', 'user']);
        $isOwner = self::isOwner($request, $purchase);

        return view('site.orders.show', [
            'purchase' => $purchase,
            'product' => $purchase->product,
            'isOwner' => $isOwner,
            'files' => $purchase->isPaid() && ($isOwner || $purchase->linkIsUsable()) ? $purchase->product->files : collect(),
            'maskedEmail' => $purchase->user ? self::maskEmail($purchase->user->email) : null,
        ]);
    }

    /**
     * Polled by the order page while the Pix is open. Mercado Pago is asked
     * directly from time to time, in case its webhook is late.
     */
    public function status(Purchase $purchase, MercadoPagoService $mercadoPago, PurchaseSyncService $sync): JsonResponse
    {
        $shouldSync = $purchase->status === 'pending'
            && filled($purchase->payment_id)
            && Cache::add('order-sync:'.$purchase->id, true, self::SYNC_INTERVAL);

        if ($shouldSync) {
            try {
                $sync->syncPayment($mercadoPago->getPayment($purchase->payment_id));
                $purchase->refresh();
            } catch (Throwable $e) {
                report($e);
            }
        }

        return response()->json([
            'paid' => $purchase->isPaid(),
            'status' => $purchase->status,
        ]);
    }

    /**
     * New QR Code after the previous one expired or was cancelled.
     */
    public function renewPix(Purchase $purchase, CheckoutPaymentService $payments): RedirectResponse
    {
        $back = redirect()->route('orders.show', ['purchase' => $purchase->uuid]);

        if ($purchase->isPaid() || $purchase->hasActivePix() || $purchase->status === 'refunded') {
            return $back;
        }

        try {
            $payments->startPix($purchase);
        } catch (Throwable $e) {
            report($e);

            return $back->withErrors(['payment' => 'Não foi possível gerar o Pix agora. Tente novamente em instantes.']);
        }

        return $back;
    }

    /**
     * Same delivery as the library download. Through the link it spends one of
     * the downloads; the logged-in owner downloads freely, as in the library.
     */
    public function download(Request $request, Purchase $purchase, int $file, LicensedPdfService $licensedPdf): StreamedResponse|RedirectResponse
    {
        $file = ProductFile::with('product')->findOrFail($file);

        abort_unless($purchase->isPaid() && $file->product_id === $purchase->product_id, 404);

        $disk = Storage::disk($file->disk);

        abort_unless($disk->exists($file->path), 404);

        $isOwner = self::isOwner($request, $purchase);

        if (! $isOwner && ! $purchase->linkIsUsable()) {
            return redirect()->route('orders.show', ['purchase' => $purchase->uuid]);
        }

        $path = $file->product->type === ProductType::Ebook && $file->extension() === 'pdf'
            ? $licensedPdf->path($file, $purchase)
            : $file->path;

        // Spent only once the file is ready: a failure must not cost the buyer a download.
        if (! $isOwner && ! $purchase->consumeLinkDownload()) {
            return redirect()->route('orders.show', ['purchase' => $purchase->uuid]);
        }

        $file->downloads()->create([
            'user_id' => $purchase->user_id,
            'purchase_id' => $purchase->id,
            'ip_address' => $request->ip(),
            'downloaded_at' => now(),
        ]);

        return $disk->download($path, $file->original_name, [
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Optional step after paying: an e-mail (and, if wanted, a password) puts
     * the purchase in a library and sends the access link. An account that
     * already exists is never changed here: it only receives the purchase.
     */
    public function claim(Request $request, Purchase $purchase): RedirectResponse
    {
        abort_unless($purchase->isPaid(), 404);

        $back = redirect()->route('orders.show', ['purchase' => $purchase->uuid]);

        if ($purchase->user_id !== null) {
            return $back;
        }

        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            'email' => self::emailRules(),
            'password' => ['nullable', 'confirmed', Password::defaults()],
        ], [
            'email.required' => 'Informe seu e-mail.',
            'email.regex' => 'Use um e-mail válido, sem caracteres especiais antes do @.',
            'password.confirmed' => 'As duas senhas não são iguais.',
        ]);

        $buyer = DB::transaction(function () use ($purchase, $data): User {
            $buyer = User::where('email', $data['email'])->lockForUpdate()->first()
                ?? $this->createAccount($purchase, $data);

            $existing = $buyer->purchases()->where('product_id', $purchase->product_id)->lockForUpdate()->first();

            // One row per account and product. An unpaid attempt of the same product
            // is set apart (it keeps its payment history); a paid one already gives access.
            if ($existing && ! $existing->isPaid()) {
                $existing->update(['user_id' => null]);
                $existing = null;
            }

            if (! $existing) {
                $purchase->update(['user_id' => $buyer->id]);
            }

            return $buyer;
        });

        AccessLinkController::send($buyer, $purchase->product);

        return $back->with('status', filled($data['password'] ?? null)
            ? 'Pronto! Enviamos um link para o seu e-mail. Abra uma vez para confirmar e depois entre com sua senha.'
            : 'Pronto! Enviamos o link de acesso para o seu e-mail.');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createAccount(Purchase $purchase, array $data): User
    {
        $user = new User([
            'name' => $purchase->licensed_name,
            'email' => $data['email'],
            'phone' => $purchase->payer_phone,
            'role' => User::ROLE_USER,
            'is_active' => true,
        ]);

        if (filled($data['password'] ?? null)) {
            $user->password = $data['password'];
        }

        if ($purchase->payer_cpf && CheckoutController::cpfIsFree($purchase->payer_cpf)) {
            $user->cpf = $purchase->payer_cpf;
        }

        // The terms were accepted at the checkout of this order.
        $user->forceFill([
            'terms_accepted_at' => $purchase->created_at,
            'terms_version' => config('legal.version'),
        ])->save();

        return $user;
    }

    /**
     * "an***@gmail.com": enough for the buyer to recognize the address.
     */
    private static function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 2).'***@'.$domain;
    }
}
