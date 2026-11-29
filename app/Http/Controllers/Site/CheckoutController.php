<?php

namespace App\Http\Controllers\Site;

use App\Enums\ProductType;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\User;
use App\Rules\Cpf;
use App\Rules\PersonName;
use App\Services\CheckoutPaymentService;
use App\Support\BotTrap;
use App\Support\Phone;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * One-page checkout, with or without an account.
 *
 * A guest types only name, CPF and phone: many buyers have no e-mail or do
 * not use it. The purchase is saved without an account and its order page
 * (/pedido/{uuid}) delivers the files. After paying, the buyer may give an
 * e-mail to also get it in a library (see OrderController::claim).
 */
class CheckoutController extends Controller
{
    public function show(Request $request, Product $product): View|RedirectResponse
    {
        abort_unless($product->isPublished(), 404);

        $user = $request->user();

        if ($user && $redirect = $this->blocker($user, $product)) {
            return $redirect;
        }

        // An open Pix (or a card payment being confirmed) is resumed, never charged twice.
        if (! $this->isFree($product) && $purchase = $this->openPurchase($request, $product)) {
            return redirect()->route('orders.show', ['purchase' => $purchase->uuid]);
        }

        // "Já tenho conta": after the login the buyer comes back to this page.
        if (! $user) {
            redirect()->setIntendedUrl($request->url());
        }

        return view('site.checkout.show', [
            'product' => $product,
            'isFree' => $this->isFree($product),
            'isGuest' => ! $user,
            'isEbook' => $product->type === ProductType::Ebook,
            'name' => $user?->name,
            'cpf' => $user ? Cpf::format($user->cpf) : null,
            'phone' => $user?->phone,
            'needsTerms' => ! $user || $user->terms_version !== config('legal.version'),
        ]);
    }

    public function store(Request $request, Product $product, CheckoutPaymentService $payments): RedirectResponse
    {
        abort_unless($product->isPublished(), 404);

        $user = $request->user();

        if ($user && $redirect = $this->blocker($user, $product)) {
            return $redirect;
        }

        // Honeypot filled (bot): back to the product, nothing created.
        if (! $user && ! BotTrap::verify($request)) {
            return redirect()->to($product->url);
        }

        // Sent twice (double tap, back button): the open Pix is resumed.
        if (! $user && ! $this->isFree($product) && $purchase = $this->openPurchase($request, $product)) {
            return redirect()->route('orders.show', ['purchase' => $purchase->uuid]);
        }

        $data = $this->validated($request, $product, $user);

        try {
            return DB::transaction(fn (): RedirectResponse => $this->placeOrder($request, $product, $user, $data, $payments));
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->withErrors([
                'payment' => 'Não foi possível iniciar o pagamento agora. Tente novamente em instantes.',
            ]);
        }
    }

    /**
     * Old Checkout Pro preferences return here. The order page does the rest.
     */
    public function finish(Request $request, Purchase $purchase): RedirectResponse
    {
        abort_unless($purchase->user_id === $request->user()->id, 404);

        return redirect()->route('orders.show', array_filter([
            'purchase' => $purchase->uuid,
            'payment_id' => $request->query('payment_id'),
        ]));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function placeOrder(Request $request, Product $product, ?User $user, array $data, CheckoutPaymentService $payments): RedirectResponse
    {
        $isFree = $this->isFree($product);
        $buyerName = $data['licensed_name'] ?? $data['name'] ?? $user?->name;

        $purchase = null;

        if ($user) {
            $this->updateProfile($user, $data, $buyerName, $product);

            // The user row also serializes the first attempt, before a purchase row exists.
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            $purchase = Purchase::query()
                ->where('user_id', $user->id)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->first();

            if ($purchase?->isPaid()) {
                return redirect()->route('account.library.show', ['product' => $product->slug]);
            }

            if (! $isFree && $purchase && $redirect = $this->resumePayment($request, $purchase, $data['payment_method'])) {
                return $redirect;
            }
        }

        // A guest order has no account until the buyer gives an e-mail.
        $purchase ??= new Purchase([
            'user_id' => $user?->id,
            'product_id' => $product->id,
        ]);

        $purchase->fill([
            'amount' => $isFree ? 0 : $product->price,
            'licensed_name' => $buyerName,
            'payer_cpf' => $data['cpf'] ?? null,
            'payer_phone' => isset($data['phone']) ? Phone::format($data['phone']) : null,
            'status' => $isFree ? 'paid' : 'pending',
            'source' => Purchase::SOURCE_CHECKOUT,
            'payment_id' => null,
            'payment_url' => null,
            'payment_method' => $isFree ? 'free' : null,
            'paid_at' => $isFree ? now() : null,
            ...Purchase::withoutPix(),
        ])->save();

        OrderController::remember($request, $purchase);

        if ($isFree) {
            if ($user) {
                return redirect()->route('account.library.show', ['product' => $product->slug])
                    ->with('status', 'Pronto! '.$product->title.' já está na sua biblioteca.');
            }

            return redirect()->route('orders.show', ['purchase' => $purchase->uuid]);
        }

        if ($data['payment_method'] === 'card') {
            return redirect()->away($payments->startCard($purchase));
        }

        $payments->startPix($purchase);

        return redirect()->route('orders.show', ['purchase' => $purchase->uuid]);
    }

    /**
     * What is still payable is reused instead of starting another charge.
     */
    private function resumePayment(Request $request, Purchase $purchase, string $method): ?RedirectResponse
    {
        $toOrder = function () use ($request, $purchase): RedirectResponse {
            OrderController::remember($request, $purchase);

            return redirect()->route('orders.show', ['purchase' => $purchase->uuid]);
        };

        if ($purchase->hasActivePix()) {
            return $toOrder();
        }

        // Card payment created and still being confirmed by Mercado Pago.
        if ($purchase->status === 'pending' && filled($purchase->payment_id) && blank($purchase->pix_qr_code)) {
            return $toOrder();
        }

        // The same Checkout Pro link accepts another card attempt.
        if ($method === 'card' && $purchase->payment_url && in_array($purchase->status, ['pending', 'failed', 'cancelled'], true)) {
            return redirect()->away($purchase->payment_url);
        }

        return null;
    }

    /**
     * Pending Pix or card payment of this product, from the logged-in user
     * or from an order placed in this browser.
     */
    private function openPurchase(Request $request, Product $product): ?Purchase
    {
        $query = Purchase::query()->where('product_id', $product->id)->where('status', 'pending');

        $query = $request->user()
            ? $query->where('user_id', $request->user()->id)
            : $query->whereIn('uuid', OrderController::rememberedUuids($request));

        $purchase = $query->latest('id')->first();

        $isOpen = $purchase && ($purchase->hasActivePix() || (filled($purchase->payment_id) && blank($purchase->pix_qr_code)));

        return $isOpen ? $purchase : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, Product $product, ?User $user): array
    {
        $isFree = $this->isFree($product);
        $rules = [];

        if ($product->type === ProductType::Ebook) {
            $request->merge(['licensed_name' => PersonName::normalize($request->input('licensed_name'))]);
            $rules['licensed_name'] = ['required', 'string', 'min:2', 'max:100', new PersonName];
        } elseif (! $user) {
            $request->merge(['name' => PersonName::normalize($request->input('name'))]);
            $rules['name'] = ['required', 'string', 'min:2', 'max:100', new PersonName];
        }

        // Paid products need the data Mercado Pago and the invoice ask for.
        if (! $isFree) {
            // Validate digits only; the mask characters are added back on save.
            $request->merge([
                'cpf' => preg_replace('/\D/', '', (string) $request->input('cpf')),
                'phone' => preg_replace('/\D/', '', (string) $request->input('phone')),
                'payment_method' => $request->input('payment_method', 'pix'),
            ]);

            $rules['cpf'] = ['required', new Cpf];
            $rules['phone'] = ['required', 'digits_between:10,11'];
            $rules['payment_method'] = ['required', Rule::in(['pix', 'card'])];
        }

        if (! $user || $user->terms_version !== config('legal.version')) {
            $rules['terms'] = ['accepted'];
        }

        return $request->validate($rules, [
            'licensed_name.required' => 'Confirme o nome que aparecerá no ebook.',
            'name.required' => 'Informe seu nome.',
            'cpf.required' => 'Informe seu CPF.',
            'phone.required' => 'Informe seu telefone.',
            'phone.digits_between' => 'Informe um telefone com DDD (10 ou 11 dígitos).',
            'payment_method.in' => 'Escolha Pix ou cartão.',
            'terms.accepted' => 'Para continuar, aceite os Termos de Uso, a Licença de Uso e a Política de Privacidade.',
        ]);
    }

    /**
     * Logged-in buyer: the checkout also completes the profile.
     *
     * @param  array<string, mixed>  $data
     */
    private function updateProfile(User $user, array $data, ?string $buyerName, Product $product): void
    {
        $attributes = [];

        if ($product->type === ProductType::Ebook && $buyerName) {
            $attributes['name'] = $buyerName;
        }

        if (isset($data['cpf']) && self::cpfIsFree($data['cpf'], $user)) {
            $attributes['cpf'] = $data['cpf'];
        }

        if (isset($data['phone'])) {
            $attributes['phone'] = Phone::format($data['phone']);
        }

        // Proof of acceptance: when, and which version of the documents.
        if (isset($data['terms'])) {
            $attributes['terms_accepted_at'] = now();
            $attributes['terms_version'] = config('legal.version');
        }

        if ($attributes) {
            $user->forceFill($attributes)->save();
        }
    }

    /**
     * The CPF is unique per account. When another account already has it, it
     * stays only on the purchase instead of blocking the payment.
     */
    public static function cpfIsFree(string $cpf, ?User $except = null): bool
    {
        return ! User::where('cpf_hash', User::hashCpf($cpf))
            ->when($except, fn ($query) => $query->whereKeyNot($except->id))
            ->exists();
    }

    private function isFree(Product $product): bool
    {
        return (float) $product->price <= 0;
    }

    /**
     * Where this logged-in user must go instead of the checkout, or null when they can proceed.
     */
    private function blocker(User $user, Product $product): ?RedirectResponse
    {
        if ($user->delete_requested_at) {
            return redirect()->route('account.danger')
                ->with('status', 'Você pediu o encerramento da conta. Cancele o pedido para poder comprar.');
        }

        if ($user->owns($product)) {
            return redirect()->route('account.library.show', ['product' => $product->slug])
                ->with('status', 'Você já tem '.$product->title.'. Está tudo na sua biblioteca.');
        }

        return null;
    }
}
