<?php

use App\Enums\ProductType;
use App\Models\ProductChapter;
use Illuminate\Support\Facades\Storage;

it('lists published products under their own prefix', function () {
    makeProduct(['title' => 'Concreto Armado na Prática', 'slug' => 'concreto-armado']);
    makeProduct(['title' => 'Rascunho', 'slug' => 'rascunho', 'is_published' => false]);
    makeProduct(['title' => 'Armei Vigas', 'slug' => 'armei-vigas', 'type' => ProductType::Spreadsheet, 'has_reader' => false]);

    $this->get('/ebooks')
        ->assertOk()
        ->assertSee('Concreto Armado na Prática')
        ->assertDontSee('Rascunho')
        ->assertDontSee('Armei Vigas');

    $this->get('/planilhas')->assertOk()->assertSee('Armei Vigas');
});

it('shows an empty state when there is nothing to sell yet', function () {
    $this->get('/planilhas')->assertOk()->assertSee('Em breve');
});

it('renders the sales page with price, structured data and buy button', function () {
    makeProduct([
        'title' => 'Concreto Armado na Prática',
        'slug' => 'concreto-armado',
        'price' => 79.90,
        'compare_at_price' => 129.90,
        'highlights' => ['12 exemplos resolvidos'],
        'faq' => [['question' => 'Serve para NBR 6118:2023?', 'answer' => 'Sim.']],
    ]);

    $this->get('/ebooks/concreto-armado')
        ->assertOk()
        ->assertSee('R$ 79,90')
        ->assertSee('R$ 129,90')
        ->assertSee('12 exemplos resolvidos')
        ->assertSee('"@type":"Product"', false)
        ->assertSee('"@type":"FAQPage"', false)
        ->assertSee(route('checkout.show', ['product' => 'concreto-armado']), false);
});

it('uses the long sales page edited in the admin only when it is enabled', function () {
    $page = [
        'enabled' => true,
        'headline' => 'Entenda cada ferro da sua obra',
        'stats' => [['value' => '167', 'label' => 'páginas ilustradas']],
        'errors_heading' => 'Os 42 erros que mais estragam estruturas',
        'errors' => [['number' => '4', 'title' => 'Sapata direto na terra', 'problem' => 'O ferro encosta no solo.', 'fix' => 'Lastro de concreto magro.']],
        'guarantee' => 'Peça o reembolso em até 7 dias.',
    ];
    $product = makeProduct(['slug' => 'concreto-armado-sem-misterio', 'sales_page' => $page]);

    $this->get($product->url)
        ->assertOk()
        ->assertSee('Entenda cada ferro da sua obra')
        ->assertSee('167')
        ->assertSee('Os 42 erros que mais estragam estruturas')
        ->assertSee('Garantia de 7 dias')
        ->assertSee(route('checkout.show', ['product' => $product->slug]), false);

    $product->update(['sales_page' => [...$page, 'enabled' => false]]);

    $this->get($product->url)
        ->assertOk()
        ->assertDontSee('Entenda cada ferro da sua obra')
        ->assertSee($product->title);
});

it('hides the empty reviews block from visitors', function () {
    $product = makeProduct();

    $this->get($product->url)
        ->assertOk()
        ->assertDontSee('id="avaliacoes"', false);
});

it('shows a real PDF preview and only embeds supported sales video links', function () {
    $product = makeProduct([
        'preview_pdf_path' => 'products/previews/exemplo.pdf',
        'sales_video_url' => 'https://youtu.be/abcdefghijk',
    ]);

    $this->get($product->url)
        ->assertOk()
        ->assertSee('Veja o livro por dentro')
        ->assertSee('/media/products/previews/exemplo.pdf', false)
        ->assertSee('https://www.youtube-nocookie.com/embed/abcdefghijk', false);

    $product->update(['sales_video_url' => 'https://example.com/abcdefghijk']);

    $this->get($product->url)->assertOk()->assertDontSee('https://example.com/abcdefghijk');
});

it('shares the free sample PDF on its own page and counts each download', function () {
    Storage::fake('public');
    Storage::disk('public')->put('products/previews/amostra.pdf', '%PDF-1.4 amostra');
    $product = makeProduct(['slug' => 'concreto-armado', 'preview_pdf_path' => 'products/previews/amostra.pdf']);

    $this->get($product->url)->assertOk()->assertSee($product->sample_download_url, false);

    $this->get('/ebooks/concreto-armado/amostra-gratis')
        ->assertOk()
        ->assertSee('Baixar amostra grátis')
        ->assertSee($product->sample_download_url, false)
        ->assertSee(route('checkout.show', ['product' => 'concreto-armado']), false);

    $this->get('/ebooks/concreto-armado/amostra-gratis/baixar')->assertDownload('concreto-armado-amostra-gratis.pdf');

    expect($product->refresh()->sample_downloads)->toBe(1);
});

it('has no sample page while the product has no sample PDF', function () {
    $product = makeProduct(['slug' => 'concreto-armado']);

    $this->get('/ebooks/concreto-armado/amostra-gratis')->assertNotFound();
    $this->get('/ebooks/concreto-armado/amostra-gratis/baixar')->assertNotFound();
    $this->get($product->url)->assertOk()->assertDontSee('amostra-gratis', false);
});

it('redirects a product opened under the wrong prefix to its canonical URL', function () {
    makeProduct(['slug' => 'armei-vigas', 'type' => ProductType::Spreadsheet]);

    $this->get('/ebooks/armei-vigas')->assertRedirect('/planilhas/armei-vigas')->assertStatus(301);
});

it('hides unpublished products', function () {
    makeProduct(['slug' => 'rascunho', 'is_published' => false]);

    $this->get('/ebooks/rascunho')->assertNotFound();
});

it('opens only the chapters marked as free sample', function () {
    $product = makeProduct(['slug' => 'concreto-armado']);
    $free = ProductChapter::create(['product_id' => $product->id, 'title' => 'Introdução', 'slug' => 'introducao', 'body' => '<p>Texto livre</p>', 'is_preview' => true]);
    ProductChapter::create(['product_id' => $product->id, 'title' => 'Lajes', 'slug' => 'lajes', 'body' => '<p>Pago</p>', 'sort_order' => 1]);

    $this->get('/ebooks/concreto-armado/amostra/introducao')->assertOk()->assertSee('Texto livre');
    $this->get('/ebooks/concreto-armado/amostra/lajes')->assertNotFound();

    expect($free->readingMinutes())->toBe(1);
});

it('lists products and sample chapters in the sitemap', function () {
    $product = makeProduct(['slug' => 'concreto-armado']);
    ProductChapter::create(['product_id' => $product->id, 'title' => 'Introdução', 'slug' => 'introducao', 'is_preview' => true]);

    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertSee(url('/ebooks'), false)
        ->assertSee(url('/ebooks/concreto-armado'), false)
        ->assertSee(url('/ebooks/concreto-armado/amostra/introducao'), false);
});

it('shows the featured products on the home page', function () {
    makeProduct(['title' => 'Concreto Armado na Prática', 'is_featured' => true]);

    $this->get('/')->assertOk()->assertSee('Concreto Armado na Prática')->assertSee('id="materiais"', false);
});
