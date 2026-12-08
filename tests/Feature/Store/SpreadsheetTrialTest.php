<?php

use App\Enums\ProductType;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\RelationManagers\FilesRelationManager;
use App\Models\Product;
use App\Models\ProductFile;
use App\Models\User;
use App\Notifications\AccessLinkNotification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * Stores a fake workbook on the (faked) private disk and registers it for the product.
 */
function attachWorkbook(Product $product, string $name = 'ArmeiVigas.xlsm'): ProductFile
{
    $path = "products/files/{$product->slug}/{$name}";
    Storage::disk('local')->put($path, 'PK fake workbook');

    return $product->files()->create([
        'label' => 'Planilha (Windows)',
        'disk' => 'local',
        'path' => $path,
        'original_name' => $name,
    ]);
}

beforeEach(function () {
    Storage::fake('local');
    config(['licenses.trial_days' => 7]);
});

it('lets anyone download the paid workbook to try it, and counts each download', function () {
    $product = makeProduct(['type' => ProductType::Spreadsheet, 'slug' => 'armei-vigas', 'title' => 'Armei Vigas', 'has_reader' => false]);
    attachWorkbook($product);

    $this->get($product->url)->assertOk()->assertSee($product->trial_url, false)->assertSee('Baixar grátis e testar 7 dias');

    $this->get('/planilhas/armei-vigas/teste-gratis')
        ->assertOk()
        ->assertSee('Teste grátis por 7 dias')
        ->assertSee($product->trial_download_url, false)
        ->assertSee('Desbloquear')
        ->assertSee(route('checkout.show', ['product' => 'armei-vigas']), false);

    $this->get('/planilhas/armei-vigas/teste-gratis/baixar')->assertDownload('ArmeiVigas.xlsm');

    expect($product->refresh()->trial_downloads)->toBe(1);

    $this->get(route('sitemap'))->assertOk()->assertSee('/planilhas/armei-vigas/teste-gratis', false);
});

it('hands out the tutorials marked for the trial, and only those', function () {
    $product = makeProduct(['type' => ProductType::Spreadsheet, 'slug' => 'armei-vigas', 'has_reader' => false]);
    attachWorkbook($product);
    $tutorial = attachPdf($product);
    $tutorial->update(['label' => 'Tutorial 01: viga biapoiada (PDF)', 'original_name' => 'exemplo-01.pdf', 'in_trial' => true]);
    Storage::disk('local')->put('products/files/bonus.pdf', '%PDF-1.4 bonus');
    $paidOnly = $product->files()->create([
        'label' => 'Bônus só para quem comprou',
        'disk' => 'local',
        'path' => 'products/files/bonus.pdf',
        'original_name' => 'bonus.pdf',
    ]);

    $tutorialUrl = route('products.trial.file', ['type' => 'planilhas', 'product' => 'armei-vigas', 'file' => $tutorial->id]);

    $this->get('/planilhas/armei-vigas/teste-gratis')
        ->assertOk()
        ->assertSee('Tutoriais para aprender a usar')
        ->assertSee('Tutorial 01: viga biapoiada (PDF)')
        ->assertSee($tutorialUrl, false)
        ->assertDontSee('Bônus só para quem comprou');

    $this->get($tutorialUrl)->assertDownload('exemplo-01.pdf');
    $this->get(route('products.trial.file', ['type' => 'planilhas', 'product' => 'armei-vigas', 'file' => $paidOnly->id]))->assertNotFound();

    // A file of another product is not reachable through this trial.
    $other = makeProduct(['type' => ProductType::Spreadsheet, 'slug' => 'outra', 'has_reader' => false]);
    $foreign = attachWorkbook($other, 'Outra.xlsm');
    $foreign->update(['in_trial' => true]);
    $this->get(route('products.trial.file', ['type' => 'planilhas', 'product' => 'armei-vigas', 'file' => $foreign->id]))->assertNotFound();
});

it('has no trial without a workbook in the files, nor for an ebook', function () {
    $spreadsheet = makeProduct(['type' => ProductType::Spreadsheet, 'slug' => 'armei-vigas', 'has_reader' => false]);
    attachPdf($spreadsheet);
    $ebook = makeProduct(['slug' => 'concreto-armado']);
    attachWorkbook($ebook, 'planilha-bonus.xlsx');

    $this->get('/planilhas/armei-vigas/teste-gratis')->assertNotFound();
    $this->get('/planilhas/armei-vigas/teste-gratis/baixar')->assertNotFound();
    $this->get('/ebooks/concreto-armado/teste-gratis')->assertNotFound();
    $this->get($spreadsheet->url)->assertOk()->assertDontSee('teste-gratis', false);
});

it('sends the license key and the unblock step in the access e-mail of a spreadsheet', function () {
    $buyer = makeBuyer();
    $product = makeProduct(['type' => ProductType::Spreadsheet, 'slug' => 'armei-vigas', 'has_reader' => false]);
    $purchase = grantPurchase($buyer, $product)->refresh();

    $mail = (new AccessLinkNotification($product))->toMail($buyer);
    $text = implode("\n", $mail->introLines);

    expect($text)->toContain($purchase->license_key)->toContain('Desbloquear');

    // An ebook e-mail stays as it was.
    $ebook = makeProduct(['slug' => 'concreto-armado']);
    grantPurchase($buyer, $ebook);

    expect(implode("\n", (new AccessLinkNotification($ebook))->toMail($buyer)->introLines))->not->toContain('chave');
});

it('shows who downloads each file in the admin and offers the trial switch only for extra files', function () {
    $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPERADMIN]));
    $product = makeProduct(['type' => ProductType::Spreadsheet, 'slug' => 'armei-vigas', 'has_reader' => false]);
    $workbook = attachWorkbook($product);
    $tutorial = attachPdf($product);

    $files = fn () => Livewire::test(FilesRelationManager::class, ['ownerRecord' => $product, 'pageClass' => EditProduct::class]);

    $files()
        ->assertTableColumnStateSet('trial_access', 'Todos (sempre liberada)', $workbook)
        ->assertTableColumnStateSet('trial_access', 'Só quem comprou', $tutorial)
        ->mountTableAction('edit', $workbook)
        ->assertFormFieldHidden('in_trial');

    $files()
        ->mountTableAction('edit', $tutorial)
        ->assertFormFieldVisible('in_trial')
        ->setTableActionData(['in_trial' => true])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors()
        ->assertTableColumnStateSet('trial_access', 'Todos', $tutorial->refresh());

    expect($tutorial->in_trial)->toBeTrue();
});
