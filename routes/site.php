<?php

use App\Enums\ProductType;
use App\Http\Controllers\Site\AccessLinkController;
use App\Http\Controllers\Site\CheckoutController;
use App\Http\Controllers\Site\HomeController;
use App\Http\Controllers\Site\InstagramLinkController;
use App\Http\Controllers\Site\InstagramWebhookController;
use App\Http\Controllers\Site\LicenseController;
use App\Http\Controllers\Site\MailingUnsubscribeController;
use App\Http\Controllers\Site\MercadoPagoWebhookController;
use App\Http\Controllers\Site\OrderController;
use App\Http\Controllers\Site\ProductController;
use App\Http\Controllers\Site\ProductFeedbackController;
use App\Http\Controllers\Site\ProductSampleController;
use App\Http\Controllers\Site\ProductTrialController;
use App\Http\Controllers\Site\SitemapController;
use App\Http\Controllers\Site\YoutubeLinkController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

// Engineering services, portfolio and contact (/servicos, /portfolio, /contato).
require base_path('routes/showcase.php');

// Store: /ebooks, /ebooks/{slug}, /planilhas, /planilhas/{slug}.
// The first segment comes from App\Enums\ProductType, so a new product type
// only needs a new enum case.
$types = ProductType::segmentPattern();

Route::get('/{type}', [ProductController::class, 'index'])
    ->where('type', $types)
    ->name('products.index');

Route::get('/{type}/{product:slug}', [ProductController::class, 'show'])
    ->where('type', $types)
    ->name('products.show');

// Free sample chapters of an ebook (public, indexable).
Route::get('/{type}/{product:slug}/amostra/{chapter:slug}', [ProductController::class, 'preview'])
    ->where('type', $types)
    ->scopeBindings()
    ->name('products.preview');

// Free sample PDF: a page to share on social media and the download itself (public, no account).
Route::get('/{type}/{product:slug}/amostra-gratis', [ProductSampleController::class, 'show'])
    ->where('type', $types)
    ->name('products.sample');

Route::get('/{type}/{product:slug}/amostra-gratis/baixar', [ProductSampleController::class, 'download'])
    ->where('type', $types)
    ->middleware('throttle:20,1')
    ->name('products.sample.download');

// Free trial of a spreadsheet: a page to share and the download of the workbook (public, no account).
Route::get('/{type}/{product:slug}/teste-gratis', [ProductTrialController::class, 'show'])
    ->where('type', $types)
    ->name('products.trial');

Route::get('/{type}/{product:slug}/teste-gratis/baixar', [ProductTrialController::class, 'download'])
    ->where('type', $types)
    ->middleware('throttle:20,1')
    ->name('products.trial.download');

Route::get('/{type}/{product:slug}/teste-gratis/arquivos/{file}', [ProductTrialController::class, 'file'])
    ->where('type', $types)
    ->whereNumber('file')
    ->middleware('throttle:30,1')
    ->name('products.trial.file');

// Logged-in, verified users only.
Route::middleware(['auth', 'verified'])->group(function () use ($types) {
    Route::get('/{type}/{product:slug}/avaliar', [ProductFeedbackController::class, 'reviewForm'])
        ->where('type', $types)
        ->name('products.feedback.review');

    Route::post('/{type}/{product:slug}/avaliar', [ProductFeedbackController::class, 'submitReview'])
        ->where('type', $types)
        ->middleware('throttle:5,1')
        ->name('products.feedback.review.store');

    Route::get('/{type}/{product:slug}/colaborar', [ProductFeedbackController::class, 'suggestionForm'])
        ->where('type', $types)
        ->name('products.feedback.suggestion');

    Route::post('/{type}/{product:slug}/colaborar', [ProductFeedbackController::class, 'submitSuggestion'])
        ->where('type', $types)
        ->middleware('throttle:5,1')
        ->name('products.feedback.suggestion.store');

    Route::get('/compra/{purchase}/retorno', [CheckoutController::class, 'finish'])
        ->whereNumber('purchase')
        ->name('checkout.finish');
});

// Checkout and order page: open to guests. See CheckoutController for the rules.
Route::get('/comprar/{product:slug}', [CheckoutController::class, 'show'])->name('checkout.show');

Route::post('/comprar/{product:slug}', [CheckoutController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('checkout.store');

Route::get('/pedido/{purchase:uuid}', [OrderController::class, 'show'])->name('orders.show');

Route::get('/pedido/{purchase:uuid}/status', [OrderController::class, 'status'])
    ->middleware('throttle:60,1')
    ->name('orders.status');

Route::post('/pedido/{purchase:uuid}/pix', [OrderController::class, 'renewPix'])
    ->middleware('throttle:6,1')
    ->name('orders.pix');

Route::post('/pedido/{purchase:uuid}/acesso', [OrderController::class, 'claim'])
    ->middleware('throttle:6,1')
    ->name('orders.claim');

Route::get('/pedido/{purchase:uuid}/arquivos/{file}/baixar', [OrderController::class, 'download'])
    ->whereNumber('file')
    ->middleware('throttle:30,1')
    ->name('orders.download');

// Password-less access for buyers (link e-mailed after the payment).
Route::get('/meu-acesso', [AccessLinkController::class, 'create'])->name('access.create');

Route::post('/meu-acesso', [AccessLinkController::class, 'store'])
    ->middleware('throttle:6,1')
    ->name('access.store');

Route::get('/meu-acesso/{user}/{hash}', [AccessLinkController::class, 'login'])
    ->whereNumber('user')
    ->middleware(['signed', 'throttle:6,1'])
    ->name('access.login');

// Called by Mercado Pago's servers: no session and no CSRF token. The x-signature header is the protection.
Route::post('/webhooks/mercadopago', MercadoPagoWebhookController::class)
    ->withoutMiddleware([PreventRequestForgery::class])
    ->middleware('throttle:120,1')
    ->name('webhooks.mercadopago');

// Called by the paid spreadsheets (free trial, activation, periodic check). No session and
// no CSRF token: the answers are signed and only ever unlock the computer that asked.
Route::prefix('api/licencas')
    ->withoutMiddleware([PreventRequestForgery::class])
    ->middleware('throttle:30,1')
    ->name('licenses.')
    ->group(function () {
        Route::post('/teste', [LicenseController::class, 'trial'])->name('trial');
        Route::post('/ativar', [LicenseController::class, 'activate'])->name('activate');
        Route::post('/conferir', [LicenseController::class, 'check'])->name('check');
    });

// Called by Meta's servers: no session and no CSRF token. The X-Hub-Signature-256 header is the protection.
Route::get('/webhooks/instagram', [InstagramWebhookController::class, 'verify'])
    ->middleware('throttle:30,1')
    ->name('webhooks.instagram.verify');

Route::post('/webhooks/instagram', [InstagramWebhookController::class, 'handle'])
    ->withoutMiddleware([PreventRequestForgery::class])
    ->middleware('throttle:300,1')
    ->name('webhooks.instagram');

// Tracked link sent in the Instagram automation DMs.
Route::get('/l/{token}', InstagramLinkController::class)
    ->where('token', '[A-Za-z0-9]{10}')
    ->middleware('throttle:60,1')
    ->name('instagram.link');

// Link posted in the YouTube automation replies: a reply token or an automation's short slug.
Route::get('/y/{token}', YoutubeLinkController::class)
    ->where('token', '[A-Za-z0-9-]{2,40}')
    ->middleware('throttle:60,1')
    ->name('youtube.link');

// Leaves the news list. The POST is also called by Gmail and Outlook, without session or CSRF token:
// the random token is the protection.
Route::prefix('avisos/sair/{token}')
    ->where(['token' => '[A-Za-z0-9]{40}'])
    ->middleware('throttle:30,1')
    ->name('mailings.')
    ->group(function () {
        Route::get('/', [MailingUnsubscribeController::class, 'show'])->name('unsubscribe');
        Route::post('/', [MailingUnsubscribeController::class, 'store'])
            ->withoutMiddleware([PreventRequestForgery::class])
            ->name('unsubscribe.store');
        Route::delete('/', [MailingUnsubscribeController::class, 'destroy'])->name('resubscribe');
    });

Route::view('/termos-de-uso', 'site.legal.terms')->name('legal.terms');
Route::view('/politica-de-privacidade', 'site.legal.privacy')->name('legal.privacy');
Route::view('/licenca-de-uso', 'site.legal.license')->name('legal.license');
