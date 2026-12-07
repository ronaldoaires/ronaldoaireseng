<?php

use App\Enums\ProductType;
use App\Models\LicenseActivation;
use App\Models\LicenseTrial;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\User;
use App\Services\LicenseService;
use Illuminate\Testing\TestResponse;

/**
 * Spreadsheet on sale, as the license API expects it.
 */
function makeSpreadsheet(array $overrides = []): Product
{
    return makeProduct(array_merge([
        'type' => ProductType::Spreadsheet,
        'title' => 'Armei Vigas',
        'slug' => 'armei-vigas',
        'has_reader' => false,
        'price' => 197.00,
    ], $overrides));
}

/**
 * What the workbook sends about the computer it runs on.
 */
function workbookClient(string $seed = 'pc-1', array $overrides = []): array
{
    return array_merge([
        'product' => 'armei-vigas',
        'machine' => hash('sha256', $seed),
        'machine_name' => strtoupper($seed),
        'app_version' => '1.0.0',
        'nonce' => 'abc123XYZ'.strlen($seed),
        'terms' => '2026-12-07',
    ], $overrides);
}

/**
 * Checks the signature with the public key, as the workbook does, and returns the payload.
 */
function licenseAnswer(TestResponse $response): array
{
    $response->assertOk();
    expect($response->headers->get('Cache-Control'))->toContain('no-store');

    $json = base64_decode($response->json('payload'), true);
    $signature = base64_decode($response->json('signature'), true);
    $publicKey = openssl_pkey_get_details(openssl_pkey_get_private(file_get_contents(config('licenses.private_key_path'))))['key'];

    expect(openssl_verify($json, $signature, $publicKey, OPENSSL_ALGO_SHA256))->toBe(1);

    return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
}

function paidSpreadsheetPurchase(?Product $product = null): Purchase
{
    return grantPurchase(makeBuyer(['name' => 'Ana Maria Souza']), $product ?? makeSpreadsheet())->refresh();
}

beforeEach(function () {
    $path = tempnam(sys_get_temp_dir(), 'license-key-');
    file_put_contents($path, LicenseService::createPrivateKey());

    config(['licenses.private_key_path' => $path, 'licenses.trial_days' => 7, 'licenses.max_activations' => 2]);
});

it('gives a key to a paid spreadsheet, and only to it', function () {
    $user = makeBuyer();

    $spreadsheet = grantPurchase($user, makeSpreadsheet())->refresh();
    $ebook = grantPurchase($user, makeProduct())->refresh();
    $pending = grantPurchase(makeBuyer(), makeSpreadsheet(['slug' => 'outra-planilha']), 'pending')->refresh();

    expect($spreadsheet->license_key)->toMatch('/^[A-HJKMNP-Z2-9]{4}(-[A-HJKMNP-Z2-9]{4}){3}$/')
        ->and($ebook->license_key)->toBeNull()
        ->and($pending->license_key)->toBeNull();

    // The key comes when the Pix is paid, and stays the same afterwards.
    $pending->update(['status' => 'paid', 'paid_at' => now()]);
    $key = $pending->refresh()->license_key;
    $pending->update(['notes' => 'outra alteração']);

    expect($key)->not->toBeNull()->and($pending->refresh()->license_key)->toBe($key);
});

it('reads a key typed in lower case, with spaces or without dashes', function () {
    expect(LicenseService::normalizeKey(' k7q2 mx9f-4tra ph3d '))->toBe('K7Q2-MX9F-4TRA-PH3D')
        ->and(LicenseService::normalizeKey('K7Q2MX9F4TRAPH3D'))->toBe('K7Q2-MX9F-4TRA-PH3D')
        ->and(LicenseService::normalizeKey('K7Q2-MX9F-4TRA'))->toBeNull()
        ->and(LicenseService::normalizeKey('O0I1-MX9F-4TRA-PH3D'))->toBeNull();
});

it('starts a seven day trial signed for this computer and this request', function () {
    makeSpreadsheet();

    $answer = licenseAnswer($this->postJson('/api/licencas/teste', workbookClient('pc-1', ['email' => 'Joao@Gmail.com '])));

    expect($answer)
        ->status->toBe('trial')
        ->days_left->toBe(7)
        ->email->toBe('joao@gmail.com')
        ->machine->toBe(hash('sha256', 'pc-1'))
        ->nonce->toBe('abc123XYZ4')
        ->product->toBe('armei-vigas')
        ->and(LicenseTrial::sole()->expires_at->toDateString())->toBe(now()->addDays(7)->toDateString());

    // A trial copy asks the server again within a day, so the end follows the server clock.
    expect(now()->diffInHours($answer['valid_until']))->toBeLessThanOrEqual(24);
});

it('never gives a second trial to the same computer, whatever the e-mail', function () {
    makeSpreadsheet();
    $this->postJson('/api/licencas/teste', workbookClient('pc-1', ['email' => 'joao@gmail.com']));

    $this->travel(8)->days();

    $again = licenseAnswer($this->postJson('/api/licencas/teste', workbookClient('pc-1', ['email' => 'outro@gmail.com'])));
    $check = licenseAnswer($this->postJson('/api/licencas/conferir', workbookClient('pc-1')));

    expect($again['status'])->toBe('trial_expired')
        ->and($again['email'])->toBe('joao@gmail.com')
        ->and($check['status'])->toBe('trial_expired')
        ->and(LicenseTrial::count())->toBe(1);

    // Another computer still gets its own trial.
    expect(licenseAnswer($this->postJson('/api/licencas/teste', workbookClient('pc-2', ['email' => 'outro@gmail.com'])))['status'])->toBe('trial');
});

it('asks for a trial or a key when the computer has neither', function () {
    makeSpreadsheet();

    expect(licenseAnswer($this->postJson('/api/licencas/conferir', workbookClient()))['status'])->toBe('no_trial');
});

it('activates a key with the buyer name for the reports', function () {
    $purchase = paidSpreadsheetPurchase();

    $answer = licenseAnswer($this->postJson('/api/licencas/ativar', workbookClient('pc-1', [
        'key' => strtolower(str_replace('-', ' ', $purchase->license_key)),
    ])));

    expect($answer)
        ->status->toBe('active')
        ->licensed_to->toBe('Ana Maria Souza')
        ->and(now()->diffInDays($answer['valid_until']))->toBeGreaterThanOrEqual(29.0);

    $activation = LicenseActivation::sole();

    expect($activation->purchase_id)->toBe($purchase->id)
        ->and($activation->machine_name)->toBe('PC-1')
        ->and($activation->isActive())->toBeTrue();

    $check = licenseAnswer($this->postJson('/api/licencas/conferir', workbookClient('pc-1', ['key' => $purchase->license_key])));

    expect($check['status'])->toBe('active');
});

it('keeps a key to two computers, and the same computer never takes a second seat', function () {
    $purchase = paidSpreadsheetPurchase();
    $key = ['key' => $purchase->license_key];

    licenseAnswer($this->postJson('/api/licencas/ativar', workbookClient('pc-1', $key)));
    licenseAnswer($this->postJson('/api/licencas/ativar', workbookClient('pc-1', $key)));
    licenseAnswer($this->postJson('/api/licencas/ativar', workbookClient('pc-2', $key)));

    $third = licenseAnswer($this->postJson('/api/licencas/ativar', workbookClient('pc-3', $key)));

    expect($third['status'])->toBe('limit_reached')
        ->and($third['message'])->toContain('Minha conta')
        ->and(LicenseActivation::count())->toBe(2);
});

it('lets the buyer free a computer in the library so another one can be activated', function () {
    $purchase = paidSpreadsheetPurchase();
    $key = ['key' => $purchase->license_key];

    licenseAnswer($this->postJson('/api/licencas/ativar', workbookClient('pc-1', $key)));
    licenseAnswer($this->postJson('/api/licencas/ativar', workbookClient('pc-2', $key)));

    $this->actingAs($purchase->user)
        ->get('/conta/biblioteca/armei-vigas')
        ->assertOk()
        ->assertSee($purchase->license_key)
        ->assertSee('PC-1')
        ->assertSee('Computadores ativados (2 de 2)');

    $old = LicenseActivation::where('machine_name', 'PC-1')->sole();

    $this->delete(route('account.library.activations.destroy', ['product' => 'armei-vigas', 'activation' => $old->id]))
        ->assertRedirect(route('account.library.show', ['product' => 'armei-vigas']))
        ->assertSessionHas('license_status');

    expect(licenseAnswer($this->postJson('/api/licencas/conferir', workbookClient('pc-1', $key)))['status'])->toBe('released')
        ->and(licenseAnswer($this->postJson('/api/licencas/ativar', workbookClient('pc-3', $key)))['status'])->toBe('active');
});

it('never lets someone else free a computer of a key', function () {
    $purchase = paidSpreadsheetPurchase();
    licenseAnswer($this->postJson('/api/licencas/ativar', workbookClient('pc-1', ['key' => $purchase->license_key])));

    // Another buyer of the same spreadsheet: owning the product is not enough.
    $stranger = makeBuyer();
    grantPurchase($stranger, $purchase->product);

    $this->actingAs($stranger)
        ->delete(route('account.library.activations.destroy', ['product' => 'armei-vigas', 'activation' => LicenseActivation::sole()->id]))
        ->assertNotFound();

    expect(LicenseActivation::sole()->isActive())->toBeTrue();
});

it('revokes the license of a refunded purchase on the next check', function () {
    $purchase = paidSpreadsheetPurchase();
    $client = workbookClient('pc-1', ['key' => $purchase->license_key]);

    licenseAnswer($this->postJson('/api/licencas/ativar', $client));
    $purchase->update(['status' => 'refunded']);

    expect(licenseAnswer($this->postJson('/api/licencas/conferir', $client))['status'])->toBe('revoked')
        ->and(licenseAnswer($this->postJson('/api/licencas/ativar', $client))['status'])->toBe('revoked');
});

it('refuses a key that does not exist or belongs to another spreadsheet', function () {
    $other = paidSpreadsheetPurchase(makeSpreadsheet(['slug' => 'armei-pilares', 'title' => 'Armei Pilares']));
    makeSpreadsheet();

    foreach (['AAAA-BBBB-CCCC-DDDD', $other->license_key, 'qualquer coisa'] as $key) {
        expect(licenseAnswer($this->postJson('/api/licencas/ativar', workbookClient('pc-1', ['key' => $key])))['status'])->toBe('invalid_key');
    }

    expect(LicenseActivation::count())->toBe(0);
});

it('answers a malformed request with a plain error, never signed', function () {
    makeSpreadsheet();

    $this->postJson('/api/licencas/ativar', workbookClient('pc-1', ['machine' => 'nao-e-um-hash', 'key' => 'X']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('machine')
        ->assertJsonMissingPath('signature');

    $this->postJson('/api/licencas/teste', workbookClient('pc-1', ['email' => 'joao@mailinator.com']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    $this->postJson('/api/licencas/conferir', workbookClient('pc-1', ['product' => 'concreto-armado']))
        ->assertNotFound();
});

it('shows the key on the order page of a guest who paid', function () {
    $product = makeSpreadsheet();
    $purchase = Purchase::create([
        'product_id' => $product->id,
        'amount' => $product->price,
        'licensed_name' => 'Ana Maria Souza',
        'status' => 'paid',
        'paid_at' => now(),
    ])->refresh();

    $this->get(route('orders.show', ['purchase' => $purchase->uuid]))
        ->assertOk()
        ->assertSee('Sua chave de ativação')
        ->assertSee($purchase->license_key);
});

it('renders the trials and the keys in the admin panel', function () {
    $purchase = paidSpreadsheetPurchase();
    $this->postJson('/api/licencas/teste', workbookClient('pc-9', ['email' => 'teste@gmail.com']));

    $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPERADMIN]));

    $this->get('/admin/testes-de-planilhas')->assertOk()->assertSee('teste@gmail.com');
    $this->get('/admin/vendas')->assertOk()->assertSee($purchase->license_key);
});

it('records the license terms accepted in the workbook, and refuses a trial or activation without them', function () {
    $purchase = paidSpreadsheetPurchase();

    $this->postJson('/api/licencas/teste', workbookClient('pc-1', ['email' => 'joao@gmail.com', 'terms' => null]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('terms');
    $this->postJson('/api/licencas/ativar', workbookClient('pc-1', ['key' => $purchase->license_key, 'terms' => null]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('terms');

    licenseAnswer($this->postJson('/api/licencas/teste', workbookClient('pc-1', ['email' => 'joao@gmail.com'])));
    licenseAnswer($this->postJson('/api/licencas/ativar', workbookClient('pc-1', ['key' => $purchase->license_key])));

    expect(LicenseTrial::sole())->terms_version->toBe('2026-12-07')->terms_accepted_at->not->toBeNull()
        ->and(LicenseActivation::sole())->terms_version->toBe('2026-12-07')->terms_accepted_at->not->toBeNull();

    // The periodic check needs no terms: they were accepted when the computer was activated.
    expect(licenseAnswer($this->postJson('/api/licencas/conferir', workbookClient('pc-1', ['key' => $purchase->license_key, 'terms' => null])))['status'])->toBe('active');
});
