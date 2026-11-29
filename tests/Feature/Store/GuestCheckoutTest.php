<?php

use App\Http\Controllers\Site\AccessLinkController;
use App\Models\Purchase;
use App\Models\User;
use App\Notifications\AccessLinkNotification;
use App\Services\LicensedPdfService;
use App\Services\PurchaseSyncService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;

/**
 * Pix payment as Mercado Pago answers it, with the QR Code of the order page.
 */
function fakePixPayment(int $id = 900): array
{
    return [
        'id' => $id,
        'status' => 'pending',
        'point_of_interaction' => ['transaction_data' => [
            'qr_code' => "00020126-pix-code-{$id}",
            'qr_code_base64' => base64_encode("png-{$id}"),
        ]],
    ];
}

/**
 * Guest checkout form, filled as a person would. No e-mail: it is optional and asked after paying.
 */
function guestCheckout(array $overrides = []): array
{
    return array_merge([
        'form_token' => formToken(),
        'licensed_name' => 'Ana Maria Souza',
        'cpf' => '529.982.247-25',
        'phone' => '(66) 99999-8888',
        'payment_method' => 'pix',
        'terms' => '1',
    ], $overrides);
}

/**
 * Value of the cookie that lets this browser resume its open orders.
 */
function ordersCookie(TestResponse $response): string
{
    return $response->getCookie('orders')->getValue();
}

/**
 * Guest order already paid, as the webhook leaves it.
 */
function paidGuestOrder(array $overrides = []): Purchase
{
    $product = $overrides['product'] ?? makeProduct(['price' => 79.90]);
    unset($overrides['product']);

    return Purchase::create(array_merge([
        'user_id' => null,
        'product_id' => $product->id,
        'amount' => $product->price,
        'licensed_name' => 'Ana Maria Souza',
        'payer_cpf' => '52998224725',
        'payer_phone' => '(66) 99999-8888',
        'status' => 'paid',
        'paid_at' => now(),
    ], $overrides));
}

it('lets a guest pay with Pix without an e-mail, an account or a login', function () {
    Http::preventStrayRequests();
    Http::fake(['api.mercadopago.com/v1/payments' => Http::response(fakePixPayment())]);
    config(['services.mercadopago.payer_email' => 'contato@ronaldoaires.eng.br']);

    makeProduct(['slug' => 'concreto-armado', 'price' => 79.90]);

    $response = $this->post('/comprar/concreto-armado', guestCheckout());

    $purchase = Purchase::sole();

    $response->assertRedirect(route('orders.show', ['purchase' => $purchase->uuid]));
    $this->assertGuest();

    expect(User::count())->toBe(0)
        ->and($purchase->user_id)->toBeNull()
        ->and($purchase->licensed_name)->toBe('Ana Maria Souza')
        ->and($purchase->payer_cpf)->toBe('52998224725')
        ->and($purchase->payer_phone)->toBe('(66) 99999-8888')
        ->and($purchase->payment_id)->toBe('900')
        ->and($purchase->hasActivePix())->toBeTrue();

    Http::assertSent(fn ($request) => $request['payment_method_id'] === 'pix'
        && $request['transaction_amount'] === 79.9
        && $request['external_reference'] === 'purchase-'.$purchase->id
        && $request['payer']['email'] === 'contato@ronaldoaires.eng.br'
        && $request['payer']['first_name'] === 'Ana'
        && $request['payer']['identification']['number'] === '52998224725'
        && $request->hasHeader('X-Idempotency-Key'));

    $this->get(route('orders.show', ['purchase' => $purchase->uuid]))
        ->assertOk()
        ->assertSee('Pague com Pix')
        ->assertSee('00020126-pix-code-900')
        ->assertSee('Guardar o link deste pedido no WhatsApp');
});

it('asks the guest for name, a valid CPF, the phone and the terms, but no e-mail', function () {
    makeProduct(['slug' => 'concreto-armado']);

    $this->get('/comprar/concreto-armado')->assertOk()->assertDontSee('name="email"', false);

    $this->post('/comprar/concreto-armado', guestCheckout([
        'licensed_name' => '',
        'cpf' => '111.111.111-11',
        'phone' => '9999',
        'terms' => null,
    ]))->assertSessionHasErrors(['licensed_name', 'cpf', 'phone', 'terms'])
        ->assertSessionDoesntHaveErrors('email');

    expect(Purchase::count())->toBe(0);
});

it('creates nothing for a bot that fills the honeypot', function () {
    Http::preventStrayRequests();
    $product = makeProduct(['slug' => 'concreto-armado']);

    $this->post('/comprar/concreto-armado', guestCheckout(['hp_extra_info' => 'spam']))
        ->assertRedirect($product->url);

    expect(Purchase::count())->toBe(0);
});

it('sends the guest back to the same open Pix instead of charging again', function () {
    Http::preventStrayRequests();
    Http::fake(['api.mercadopago.com/v1/payments' => Http::response(fakePixPayment())]);

    makeProduct(['slug' => 'concreto-armado']);

    $first = $this->post('/comprar/concreto-armado', guestCheckout());
    $orderUrl = route('orders.show', ['purchase' => Purchase::sole()->uuid]);

    // Same browser, coming back after the connection dropped or tapping twice.
    $this->withCookie('orders', ordersCookie($first))->get('/comprar/concreto-armado')->assertRedirect($orderUrl);
    $this->withCookie('orders', ordersCookie($first))->post('/comprar/concreto-armado', guestCheckout())->assertRedirect($orderUrl);

    expect(Purchase::count())->toBe(1);
    Http::assertSentCount(1);
});

it('delivers the files through the order link, up to the download limit and only while it lasts', function () {
    Storage::fake('local');

    $product = makeProduct(['slug' => 'concreto-armado']);
    $file = attachPdf($product);
    $purchase = paidGuestOrder(['product' => $product]);

    $orderUrl = route('orders.show', ['purchase' => $purchase->uuid]);
    $downloadUrl = route('orders.download', ['purchase' => $purchase->uuid, 'file' => $file->id]);

    // Any browser with the link: it is the buyer's key, like a download link by e-mail.
    $this->get($orderUrl)
        ->assertOk()
        ->assertSee('Pagamento confirmado!')
        ->assertSee($downloadUrl, false)
        ->assertSee('Enviar este link para meu WhatsApp')
        ->assertSee('Quer guardar no seu e-mail?');

    $this->get($downloadUrl)->assertOk();

    $download = $file->downloads()->sole();

    expect($download->purchase_id)->toBe($purchase->id)
        ->and($download->user_id)->toBeNull()
        ->and($purchase->fresh()->download_count)->toBe(1);

    $purchase->update(['download_count' => Purchase::LINK_DOWNLOADS]);

    $this->get($downloadUrl)->assertRedirect($orderUrl);
    $this->get($orderUrl)->assertDontSee($downloadUrl, false)->assertSee('O link de download deste pedido terminou');

    $purchase->update(['download_count' => 0]);
    $this->travel(Purchase::LINK_DAYS + 1)->days();

    $this->get($downloadUrl)->assertRedirect($orderUrl);
    expect($file->downloads()->count())->toBe(1);
});

it('never delivers the files of an unpaid order or of another product', function () {
    Storage::fake('local');

    $product = makeProduct();
    $file = attachPdf($product);
    $pending = paidGuestOrder(['product' => $product, 'status' => 'pending', 'paid_at' => null]);
    $otherOrder = paidGuestOrder(['product' => makeProduct()]);

    $this->get(route('orders.download', ['purchase' => $pending->uuid, 'file' => $file->id]))->assertNotFound();
    $this->get(route('orders.download', ['purchase' => $otherOrder->uuid, 'file' => $file->id]))->assertNotFound();
});

it('asks Mercado Pago for the status while the order page waits for the Pix', function () {
    $purchaseId = null;
    Http::fake([
        'api.mercadopago.com/v1/payments' => Http::response(fakePixPayment()),
        'api.mercadopago.com/v1/payments/900' => function () use (&$purchaseId) {
            return Http::response([
                'id' => 900,
                'status' => 'approved',
                'external_reference' => 'purchase-'.$purchaseId,
                'payment_method_id' => 'pix',
                'transaction_amount' => 49.9,
                'currency_id' => 'BRL',
            ]);
        },
    ]);

    makeProduct(['slug' => 'concreto-armado']);
    $this->post('/comprar/concreto-armado', guestCheckout());
    $purchase = Purchase::sole();
    $purchaseId = $purchase->id;

    $this->getJson(route('orders.status', ['purchase' => $purchase->uuid]))
        ->assertOk()
        ->assertExactJson(['paid' => true, 'status' => 'paid']);

    expect($purchase->fresh()->isPaid())->toBeTrue()
        ->and($purchase->fresh()->pix_qr_code)->toBeNull();
});

it('creates a new Pix after the old one expired and ignores the old one being cancelled later', function () {
    $nextId = 900;
    Http::fake(['api.mercadopago.com/v1/payments' => function () use (&$nextId) {
        return Http::response(fakePixPayment($nextId++));
    }]);

    makeProduct(['slug' => 'concreto-armado']);
    $this->post('/comprar/concreto-armado', guestCheckout());
    $purchase = Purchase::sole();

    $this->travel(31)->minutes();

    $this->get(route('orders.show', ['purchase' => $purchase->uuid]))->assertSee('Gerar novo Pix');

    $this->post(route('orders.pix', ['purchase' => $purchase->uuid]))
        ->assertRedirect(route('orders.show', ['purchase' => $purchase->uuid]));

    expect($purchase->fresh()->payment_id)->toBe('901')
        ->and($purchase->fresh()->hasActivePix())->toBeTrue();

    app(PurchaseSyncService::class)->syncPayment([
        'id' => 900,
        'status' => 'cancelled',
        'external_reference' => 'purchase-'.$purchase->id,
    ]);

    expect($purchase->fresh()->status)->toBe('pending')
        ->and($purchase->fresh()->payment_id)->toBe('901');
});

it('e-mails the access on approval only when the order has an account', function () {
    Notification::fake();

    $guestOrder = paidGuestOrder(['status' => 'pending', 'paid_at' => null, 'payment_id' => '900']);
    $buyer = makeBuyer();
    $accountOrder = grantPurchase($buyer, makeProduct(), 'pending');

    foreach ([$guestOrder, $accountOrder] as $purchase) {
        $approved = [
            'id' => 900 + $purchase->id,
            'status' => 'approved',
            'external_reference' => 'purchase-'.$purchase->id,
            'transaction_amount' => (float) $purchase->amount,
            'currency_id' => 'BRL',
        ];

        // Webhook retried: the e-mail goes only once.
        app(PurchaseSyncService::class)->syncPayment($approved);
        app(PurchaseSyncService::class)->syncPayment($approved);
    }

    expect($guestOrder->fresh()->isPaid())->toBeTrue();
    Notification::assertSentToTimes($buyer, AccessLinkNotification::class, 1);
    Notification::assertCount(1);
});

it('puts a paid guest order in a new account when the buyer gives an e-mail and a password', function () {
    Notification::fake();

    $purchase = paidGuestOrder();

    $this->post(route('orders.claim', ['purchase' => $purchase->uuid]), [
        'email' => ' Ana.Souza@Gmail.com ',
        'password' => 'Senha-forte-123',
        'password_confirmation' => 'Senha-forte-123',
    ])->assertRedirect(route('orders.show', ['purchase' => $purchase->uuid]))
        ->assertSessionHas('status');

    $buyer = User::sole();

    expect($purchase->fresh()->user_id)->toBe($buyer->id)
        ->and($buyer->email)->toBe('ana.souza@gmail.com')
        ->and($buyer->name)->toBe('Ana Maria Souza')
        ->and($buyer->cpf)->toBe('52998224725')
        ->and($buyer->phone)->toBe('(66) 99999-8888')
        ->and(Hash::check('Senha-forte-123', $buyer->password))->toBeTrue()
        ->and($buyer->hasVerifiedEmail())->toBeFalse()
        ->and($buyer->owns($purchase->product_id))->toBeTrue();

    $this->assertGuest();
    Notification::assertSentTo($buyer, AccessLinkNotification::class);

    // Already linked: the form is gone and a second e-mail changes nothing.
    $this->get(route('orders.show', ['purchase' => $purchase->uuid]))->assertDontSee('Quer guardar no seu e-mail?');
    $this->post(route('orders.claim', ['purchase' => $purchase->uuid]), ['email' => 'outra@gmail.com']);

    expect(User::count())->toBe(1);
});

it('adds the order to an existing account without changing that account', function () {
    Notification::fake();

    $owner = makeBuyer(['name' => 'Ana Original', 'email' => 'ana.souza@gmail.com', 'password' => 'senha-antiga-123']);
    $product = makeProduct();
    $oldAttempt = grantPurchase($owner, $product, 'failed');
    $purchase = paidGuestOrder(['product' => $product, 'licensed_name' => 'Outro Nome']);

    $this->post(route('orders.claim', ['purchase' => $purchase->uuid]), [
        'email' => 'ana.souza@gmail.com',
        'password' => 'Tentativa-123',
        'password_confirmation' => 'Tentativa-123',
    ])->assertRedirect();

    expect($purchase->fresh()->user_id)->toBe($owner->id)
        ->and($oldAttempt->fresh()->user_id)->toBeNull()
        ->and($owner->fresh()->name)->toBe('Ana Original')
        ->and(Hash::check('senha-antiga-123', $owner->fresh()->password))->toBeTrue();

    Notification::assertSentTo($owner, AccessLinkNotification::class);
});

it('only links paid orders to an e-mail', function () {
    $purchase = paidGuestOrder(['status' => 'pending', 'paid_at' => null]);

    $this->post(route('orders.claim', ['purchase' => $purchase->uuid]), ['email' => 'ana.souza@gmail.com'])->assertNotFound();

    expect(User::count())->toBe(0);
});

it('signs the buyer in through the e-mailed link and confirms the e-mail', function () {
    $buyer = makeBuyer(['email_verified_at' => null, 'password' => null]);

    $this->get(AccessLinkController::linkFor($buyer))->assertRedirect(route('account.library'));

    $this->assertAuthenticatedAs($buyer);
    expect($buyer->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('refuses access links that are tampered, expired, from an old e-mail or for admins', function () {
    $buyer = makeBuyer();
    $admin = makeBuyer(['role' => User::ROLE_ADMIN]);

    $this->get(AccessLinkController::linkFor($buyer).'x')->assertForbidden();
    $this->get(AccessLinkController::linkFor($admin))->assertForbidden();

    $oldLink = AccessLinkController::linkFor($buyer);
    $buyer->forceFill(['email' => 'novo@gmail.com'])->save();
    $this->get($oldLink)->assertForbidden();

    $expired = URL::temporarySignedRoute('access.login', now()->subMinute(), ['user' => $buyer->id, 'hash' => sha1('novo@gmail.com')]);
    $this->get($expired)->assertForbidden();

    $this->assertGuest();
});

it('e-mails a new access link only to buyers, with the same answer for any address', function () {
    Notification::fake();

    $buyer = makeBuyer(['email' => 'ana.souza@gmail.com']);
    grantPurchase($buyer, makeProduct());
    $stranger = makeBuyer(['email' => 'sem.compras@gmail.com']);

    foreach (['ana.souza@gmail.com', 'sem.compras@gmail.com', 'ninguem@gmail.com'] as $email) {
        $this->post(route('access.store'), ['form_token' => formToken(), 'email' => $email])
            ->assertRedirect(route('access.create'))
            ->assertSessionHas('status');
    }

    Notification::assertSentTo($buyer, AccessLinkNotification::class);
    Notification::assertNotSentTo($stranger, AccessLinkNotification::class);
});

it('releases a free product to a guest on the order page', function () {
    Http::preventStrayRequests();

    makeProduct(['slug' => 'guia-gratis', 'price' => 0]);

    $this->post('/comprar/guia-gratis', guestCheckout(['cpf' => null, 'phone' => null, 'payment_method' => null]))
        ->assertRedirect(route('orders.show', ['purchase' => Purchase::sole()->uuid]));

    expect(Purchase::sole()->isPaid())->toBeTrue()
        ->and(User::count())->toBe(0);
});

it('delivers a PDF the stamp cannot read without failing or spending a download for nothing', function () {
    Storage::fake('local');

    // Real PDF with a compressed cross-reference table, which the free FPDI parser refuses.
    $modernPdf = base64_decode('JVBERi0xLjUKJb/3ov4KMSAwIG9iago8PCAvVHlwZSAvT2JqU3RtIC9MZW5ndGggMzA2IC9GaWx0ZXIgL0ZsYXRlRGVjb2RlIC9OIDcgL0ZpcnN0IDM5ID4+CnN0cmVhbQp4nE2QW2vCQBSE3/0V86ZScLObe5FAjZVKKQ1qaUF8WJND2GJ3S7IW++9LNgb7dC4M3wwj4MFHECAA90OEEDxCBJ9HiOEnPhIEPB7N52C5OWsLDvasqhZ7BPCwwQFs9/tNYIWsqUWWOe3KaAu3cIROl2VgRWPKLVnswYrlCmxHFwu2/pI1La4zv851B/54PX5S6UBZNqBzoy1p2yJ1XPZClZILc0HS34VsSFuI/tpQa85NSS38/nELOwAXsiWXlz3R6YesKiXYoy5NpXQN9q70g27V7bE9H62DdCgOtjNvWpWmInDvv4djDqEbklYZvZSWMFneC09EnIuU+34s4jvPG3veeOoaqs4lNZisuob4LJ0OiL5f8d8hl1aeTN0p9ui8wzSciQRJwGdJisPoD9fagUoKZW5kc3RyZWFtCmVuZG9iago5IDAgb2JqCjw8IC9GaWx0ZXIgL0ZsYXRlRGVjb2RlIC9MZW5ndGggNjcgPj4Kc3RyZWFtCnicM1Lw4jLQMzVXKOdyClHQdzNUMDTSMzBQCElTcA0BCRkb6hlaKphbmuqZmyuEpCholKQWl6RqKoRkgRQAAKgHDj4KZW5kc3RyZWFtCmVuZG9iagoxMCAwIG9iago8PCAvRmlsdGVyIC9GbGF0ZURlY29kZSAvTGVuZ3RoIDM3MCA+PgpzdHJlYW0KeJxdUstugzAQvPsrfEwOETZpEixZlihJJA59qDQfQGChSMUgxznk76tdO2nVA9Z42Jmd1Topyn1pB8+Tdzc1FXjeDbZ1cJmurgF+hn6wTKa8HRofb3Q2Yz2zpCj31e3iYSxtNzGtkw/oh4t3N77I2+kMS5a8uRbcYHu+OBXVkiXVdZ6/YQTruWDG8BY6lhQv9fxaj8ATkq3KFqwf/G11Kqrfis/bDDyluwxZmqmFy1w34GrbA9NCGK6PR8PAtv/+bYPi3P0t3R0N10IIYZjOtobrbGe4TkWKhJKGa5USITMk1kg8BaJAAiUqSOTaMJ3H/miaC4pxbyjVPUDzVTumM0GyHH2y2CRHjE2EVCni2OuAeBOSbRFnWJMWhBXxaxohJ+2W8HPgFeKC+A15Hgjv9pg/eiKvguee5iJPGfjoKRFHT8ypoieOraIn5lTHgLM4PU2L68AH89hzc3UOrKdXRbvFrQ4WHg9vnmZU4fcDfw22qQplbmRzdHJlYW0KZW5kb2JqCjExIDAgb2JqCjw8IC9UeXBlIC9YUmVmIC9MZW5ndGggNDIgL0ZpbHRlciAvRmxhdGVEZWNvZGUgL0RlY29kZVBhcm1zIDw8IC9Db2x1bW5zIDQgL1ByZWRpY3RvciAxMiA+PiAvVyBbIDEgMiAxIF0gL0luZm8gNiAwIFIgL1Jvb3QgNyAwIFIgL1NpemUgMTIgL0lEIFs8M2YzYmFhNTNlZjU5MTA5MTlkN2E5NmE1MzhiOTRlYWQ+PDNmM2JhYTUzZWY1OTEwOTE5ZDdhOTZhNTM4Yjk0ZWFkPl0gPj4Kc3RyZWFtCnicY2JgYGBgYmTgBxGfGJgYGBgYcRP/GZf+YmJg7GJgYmDczQAAWZQFCAplbmRzdHJlYW0KZW5kb2JqCnN0YXJ0eHJlZgoxMDAzCiUlRU9GCg==');

    $product = makeProduct();
    Storage::disk('local')->put('products/files/moderno.pdf', $modernPdf);
    $file = $product->files()->create([
        'label' => 'Ebook em PDF',
        'disk' => 'local',
        'path' => 'products/files/moderno.pdf',
        'original_name' => 'moderno.pdf',
    ]);
    $purchase = paidGuestOrder(['product' => $product]);

    expect(LicensedPdfService::canStamp(Storage::disk('local')->path('products/files/moderno.pdf')))->toBeFalse();

    $response = $this->get(route('orders.download', ['purchase' => $purchase->uuid, 'file' => $file->id]))->assertOk();

    expect($response->streamedContent())->toBe($modernPdf)
        ->and($purchase->fresh()->download_count)->toBe(1);
});
