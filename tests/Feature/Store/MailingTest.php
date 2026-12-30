<?php

use App\Enums\MailingDeliveryStatus;
use App\Enums\ProductType;
use App\Filament\Resources\Mailings\Pages\CreateMailing;
use App\Filament\Resources\Mailings\Pages\EditMailing;
use App\Filament\Resources\Mailings\Pages\ListMailings;
use App\Filament\Resources\Mailings\Pages\ManageMailingDeliveries;
use App\Models\LicenseTrial;
use App\Models\Mailing;
use App\Models\MailingOptout;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\User;
use App\Services\AccountClosingService;
use App\Services\Mailing\MailingAudience;
use App\Services\Mailing\MailingDispatcher;
use App\Services\Mailing\MailingSender;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;

function makeMailing(array $products = [], array $overrides = []): Mailing
{
    $mailing = Mailing::factory()->create($overrides);
    $mailing->products()->sync(collect($products)->pluck('id'));

    return $mailing;
}

function confirmMailing(Mailing $mailing): Mailing
{
    $dispatcher = app(MailingDispatcher::class);
    $dispatcher->confirm($mailing, $dispatcher->fingerprint($mailing, MailingAudience::for($mailing)));

    return $mailing;
}

function startTrial(Product $product, string $email): LicenseTrial
{
    return LicenseTrial::create([
        'product_id' => $product->id,
        'machine_hash' => hash('sha256', $email),
        'email' => $email,
        'started_at' => now(),
        'expires_at' => now()->addDays(7),
        'last_seen_at' => now(),
    ]);
}

/**
 * Mail server that gives the listed answers, one per message. Null = accepted.
 */
function fakeMailServer(array $answers): void
{
    $transport = Mockery::mock(TransportInterface::class);
    $transport->shouldReceive('send')->times(count($answers))->andReturnUsing(function () use (&$answers) {
        $answer = array_shift($answers);

        return $answer ? throw $answer : null;
    });

    config(['mail.default' => 'fake-server', 'mail.mailers.fake-server' => ['transport' => 'fake-server']]);
    Mail::extend('fake-server', fn () => $transport);
}

function audienceEmails(Mailing $mailing): array
{
    return collect(MailingAudience::for($mailing)->recipients())->pluck('email')->sort()->values()->all();
}

function sentMessages()
{
    return Mail::mailer()->getSymfonyTransport()->messages();
}

// ── Who receives ────────────────────────────────────────────────

it('writes only to who paid for the chosen products, once per person', function () {
    $sheet = makeProduct();
    $book = makeProduct();
    $other = makeProduct();

    $both = makeBuyer(['email' => 'ambos@example.com']);
    grantPurchase($both, $sheet);
    grantPurchase($both, $book);
    grantPurchase(makeBuyer(['email' => 'outro@example.com']), $other);
    grantPurchase(makeBuyer(['email' => 'pendente@example.com']), $sheet, 'pending');
    grantPurchase(makeBuyer(['email' => 'estornado@example.com']), $sheet, 'refunded');
    makeBuyer(['email' => 'sem-compra@example.com']);

    expect(audienceEmails(makeMailing([$sheet, $book])))->toBe(['ambos@example.com']);
});

it('writes to every confirmed account when no product is chosen', function () {
    grantPurchase(makeBuyer(['email' => 'comprou@example.com']), makeProduct());
    makeBuyer(['email' => 'conta@example.com']);
    makeBuyer(['email' => 'nao-confirmou@example.com', 'email_verified_at' => null]);
    makeBuyer(['email' => 'bloqueada@example.com', 'is_active' => false]);
    makeBuyer(['email' => 'encerrando@example.com', 'delete_requested_at' => now()]);

    expect(audienceEmails(makeMailing()))->toBe(['comprou@example.com', 'conta@example.com']);
});

it('adds the free trials only when asked, without repeating who bought', function () {
    $sheet = makeProduct(['type' => ProductType::Spreadsheet]);
    grantPurchase(makeBuyer(['email' => 'comprou@example.com']), $sheet);
    startTrial($sheet, 'Comprou@example.com');
    startTrial($sheet, 'testou@example.com');
    startTrial(makeProduct(['type' => ProductType::Spreadsheet]), 'outra-planilha@example.com');

    expect(audienceEmails(makeMailing([$sheet])))->toBe(['comprou@example.com'])
        ->and(audienceEmails(makeMailing([$sheet], ['include_trials' => true])))->toBe(['comprou@example.com', 'testou@example.com']);
});

it('respects the opt-out, except for an important notice to a buyer', function () {
    $sheet = makeProduct(['type' => ProductType::Spreadsheet]);
    grantPurchase(makeBuyer(['email' => 'comprou@example.com']), $sheet);
    startTrial($sheet, 'testou@example.com');
    MailingOptout::add('comprou@example.com');
    MailingOptout::add('testou@example.com');

    $news = MailingAudience::for(makeMailing([$sheet], ['include_trials' => true]));

    expect($news->count())->toBe(0)
        ->and($news->optedOutCount())->toBe(2)
        ->and(audienceEmails(makeMailing([$sheet], ['include_trials' => true, 'is_essential' => true])))->toBe(['comprou@example.com'])
        ->and(audienceEmails(makeMailing()))->toBe([]);
});

it('counts the guest orders that have no e-mail', function () {
    $product = makeProduct();
    Purchase::create(['product_id' => $product->id, 'amount' => 10, 'licensed_name' => 'Maria', 'payer_phone' => '66999990000', 'status' => 'paid', 'paid_at' => now()]);

    $audience = MailingAudience::for(makeMailing([$product]));

    expect($audience->count())->toBe(0)->and($audience->ordersWithoutEmail())->toBe(1);
});

// ── Confirming ──────────────────────────────────────────────────

it('freezes the list once, even when confirmed twice', function () {
    $product = makeProduct();
    grantPurchase(makeBuyer(), $product);
    $mailing = makeMailing([$product]);
    $fingerprint = app(MailingDispatcher::class)->fingerprint($mailing, MailingAudience::for($mailing));

    app(MailingDispatcher::class)->confirm($mailing, $fingerprint);
    app(MailingDispatcher::class)->confirm($mailing, $fingerprint);

    expect($mailing->deliveries()->count())->toBe(1)->and($mailing->isDraft())->toBeFalse();
});

it('asks for a new review when the text or the list changed', function (Closure $change) {
    $product = makeProduct();
    grantPurchase(makeBuyer(), $product);
    $mailing = makeMailing([$product]);
    $fingerprint = app(MailingDispatcher::class)->fingerprint($mailing, MailingAudience::for($mailing));

    $change($mailing, $product);

    expect(fn () => app(MailingDispatcher::class)->confirm($mailing, $fingerprint))->toThrow(ValidationException::class)
        ->and($mailing->fresh()->isDraft())->toBeTrue()
        ->and($mailing->deliveries()->count())->toBe(0);
})->with([
    'new text' => [fn (Mailing $mailing) => $mailing->update(['subject' => 'Outro assunto'])],
    'new buyer' => [fn (Mailing $mailing, Product $product) => grantPurchase(makeBuyer(), $product)],
    'products removed' => [fn (Mailing $mailing) => $mailing->products()->detach()],
]);

// ── Sending ─────────────────────────────────────────────────────

it('sends a personal e-mail with the opt-out link and headers', function () {
    $product = makeProduct(['title' => 'Armei Vigas']);
    grantPurchase(makeBuyer(['name' => 'Maria da Silva', 'email' => 'maria@example.com']), $product);
    $mailing = confirmMailing(makeMailing([$product], [
        'body' => '<p>Baixe a <strong>0.6.3</strong> &amp; recalcule.</p><script>alert(1)</script>',
        'button_label' => 'Abrir', 'button_url' => 'https://example.com/biblioteca',
    ]));

    $this->artisan('mailings:send')->assertSuccessful();

    $delivery = $mailing->deliveries()->sole();
    $message = sentMessages()->sole()->getOriginalMessage();
    $link = route('mailings.unsubscribe', ['token' => $delivery->token]);

    expect($message->getTo()[0]->getAddress())->toBe('maria@example.com')
        ->and($message->getReplyTo()[0]->getAddress())->toBe(config('legal.email'))
        ->and($message->getHtmlBody())->toContain('Olá, Maria!', 'tem Armei Vigas na sua biblioteca', 'https://example.com/biblioteca', $link)->not->toContain('<script')
        ->and($message->getTextBody())->toContain('Olá, Maria!', 'Baixe a 0.6.3 & recalcule.', $link)->not->toContain('<p')
        ->and($message->getHeaders()->get('List-Unsubscribe')->getBodyAsString())->toContain($delivery->token)
        ->and($message->getHeaders()->get('List-Unsubscribe-Post')->getBodyAsString())->toBe('List-Unsubscribe=One-Click')
        ->and($delivery->status)->toBe(MailingDeliveryStatus::Simulated)
        ->and($mailing->fresh()->completed_at)->not->toBeNull();

    $this->artisan('mailings:send');
    expect(sentMessages())->toHaveCount(1);
});

it('stops at the batch size and at the hourly limit', function () {
    config(['mailing.per_run' => 2, 'mailing.per_hour' => 3]);
    $product = makeProduct();
    foreach (range(1, 5) as $i) {
        grantPurchase(makeBuyer(), $product);
    }
    $mailing = confirmMailing(makeMailing([$product]));
    $sender = app(MailingSender::class);

    expect([$sender->run(), $sender->run(), $sender->run()])->toBe([2, 1, 0])
        ->and($mailing->fresh()->completed_at)->toBeNull();

    $this->travel(61)->minutes();
    expect([$sender->run(), $sender->run()])->toBe([2, 0])
        ->and($mailing->fresh()->completed_at)->not->toBeNull();
});

it('skips who left, was refunded or closed the account after the confirmation', function () {
    $product = makeProduct();
    $left = makeBuyer();
    $refunded = makeBuyer();
    $closing = makeBuyer();
    collect([$left, $refunded, $closing])->each(fn (User $user) => grantPurchase($user, $product));
    $mailing = confirmMailing(makeMailing([$product]));

    MailingOptout::add($left->email);
    $refunded->purchases()->update(['status' => 'refunded']);
    $closing->update(['delete_requested_at' => now()]);
    app(MailingSender::class)->run();

    expect($mailing->deliveries()->where('status', MailingDeliveryStatus::Skipped)->count())->toBe(3)
        ->and(sentMessages())->toBeEmpty()
        ->and($mailing->fresh()->completed_at)->not->toBeNull();
});

it('holds the queue while paused', function () {
    $product = makeProduct();
    grantPurchase(makeBuyer(), $product);
    $mailing = confirmMailing(makeMailing([$product]));
    $dispatcher = app(MailingDispatcher::class);

    $dispatcher->pause($mailing);
    expect(app(MailingSender::class)->run())->toBe(0);

    $dispatcher->resume($mailing);
    expect(app(MailingSender::class)->run())->toBe(1);
});

it('keeps everyone in the queue when the mail server is offline', function () {
    $transport = Mockery::mock(SmtpTransport::class);
    $transport->shouldReceive('start')->once()->andThrow(new TransportException('Connection could not be established'));
    $transport->shouldNotReceive('send');
    config(['mail.default' => 'offline', 'mail.mailers.offline' => ['transport' => 'offline']]);
    Mail::extend('offline', fn () => $transport);

    $product = makeProduct();
    grantPurchase(makeBuyer(), $product);
    $mailing = confirmMailing(makeMailing([$product]));

    expect(app(MailingSender::class)->run())->toBe(0)
        ->and($mailing->deliveries()->sole()->status)->toBe(MailingDeliveryStatus::Pending)
        ->and($mailing->fresh()->last_error)->toContain('tenta de novo sozinho');
});

it('tries a temporary refusal again later and gives up after the limit', function () {
    config(['mailing.max_attempts' => 2]);
    fakeMailServer([new UnexpectedResponseException('Greylisted', 451), new UnexpectedResponseException('Greylisted', 451)]);
    $product = makeProduct();
    grantPurchase(makeBuyer(), $product);
    $mailing = confirmMailing(makeMailing([$product]));
    $sender = app(MailingSender::class);

    $sender->run();
    $sender->run();
    expect($mailing->deliveries()->sole())->status->toBe(MailingDeliveryStatus::Pending)->attempts->toBe(1);

    $this->travel(16)->minutes();
    $sender->run();
    expect($mailing->deliveries()->sole()->status)->toBe(MailingDeliveryStatus::Failed)
        ->and($mailing->fresh()->completed_at)->not->toBeNull();
});

it('separates a refused address from a lost answer, which is never sent again by itself', function () {
    fakeMailServer([new UnexpectedResponseException('Expected response code "250" but got code "550", with message "550 No such user".', 550), new TransportException('Connection lost')]);
    $product = makeProduct();
    foreach (range(1, 3) as $i) {
        grantPurchase(makeBuyer(), $product);
    }
    $mailing = confirmMailing(makeMailing([$product]));

    app(MailingSender::class)->run();

    // The third one was not tried: the connection was already broken.
    expect($mailing->deliveries()->orderBy('id')->pluck('status')->all())->toBe([
        MailingDeliveryStatus::Failed, MailingDeliveryStatus::Unknown, MailingDeliveryStatus::Pending,
    ]);

    expect($mailing->deliveries()->where('status', MailingDeliveryStatus::Failed)->sole()->detail)->toBe('Recusado: 550 No such user')
        ->and(app(MailingDispatcher::class)->retryFailed($mailing))->toBe(1)
        ->and($mailing->deliveries()->where('status', MailingDeliveryStatus::Unknown)->count())->toBe(1);
});

it('marks an interrupted delivery as uncertain', function () {
    $product = makeProduct();
    grantPurchase(makeBuyer(), $product);
    $mailing = confirmMailing(makeMailing([$product]));
    $mailing->deliveries()->update(['status' => MailingDeliveryStatus::Sending, 'attempted_at' => now()->subMinutes(11)]);

    app(MailingSender::class)->run();

    expect($mailing->deliveries()->sole()->status)->toBe(MailingDeliveryStatus::Unknown)
        ->and($mailing->fresh()->completed_at)->not->toBeNull()
        ->and(sentMessages())->toBeEmpty();
});

// ── Leaving the list ────────────────────────────────────────────

it('leaves the list only with the button, and can come back', function () {
    $product = makeProduct();
    grantPurchase(makeBuyer(['email' => 'maria@example.com']), $product);
    $token = confirmMailing(makeMailing([$product]))->deliveries()->sole()->token;

    $this->get(route('mailings.unsubscribe', $token))->assertOk()->assertSee('ma***@example.com')->assertDontSee('maria@example.com');
    expect(MailingOptout::has('maria@example.com'))->toBeFalse();

    $this->post(route('mailings.unsubscribe.store', $token))->assertRedirect(route('mailings.unsubscribe', $token));
    expect(MailingOptout::has('MARIA@example.com'))->toBeTrue();

    $this->get(route('mailings.unsubscribe', $token))->assertSee('você saiu da lista');
    $this->delete(route('mailings.resubscribe', $token))->assertRedirect();
    expect(MailingOptout::has('maria@example.com'))->toBeFalse();
});

it('accepts the one-click request of Gmail and Outlook', function () {
    $product = makeProduct();
    grantPurchase(makeBuyer(['email' => 'maria@example.com']), $product);
    $token = confirmMailing(makeMailing([$product]))->deliveries()->sole()->token;

    $this->post(route('mailings.unsubscribe.store', $token), ['List-Unsubscribe' => 'One-Click'])->assertNoContent();

    expect(MailingOptout::has('maria@example.com'))->toBeTrue();
});

it('answers 404 for an unknown link', function () {
    $this->get(route('mailings.unsubscribe', str_repeat('a', 40)))->assertNotFound();
});

it('erases the person from the history when the account is closed', function (bool $hasPurchase) {
    $user = makeBuyer(['email' => 'maria@example.com']);
    if ($hasPurchase) {
        grantPurchase($user, makeProduct());
    }
    $mailing = confirmMailing(makeMailing());

    app(AccountClosingService::class)->close($user);

    expect($mailing->deliveries()->sole())->email->toBeNull()->name->toBeNull()->user_id->toBeNull();

    app(MailingSender::class)->run();
    expect($mailing->deliveries()->sole()->status)->toBe(MailingDeliveryStatus::Skipped);
})->with(['with purchases' => true, 'without purchases' => false]);

// ── Panel ───────────────────────────────────────────────────────

it('creates a draft, reviews it and sends it from the panel', function () {
    $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPERADMIN]));
    $product = makeProduct(['title' => 'Armei Vigas']);
    grantPurchase(makeBuyer(['email' => 'maria@example.com']), $product);
    makeBuyer(['email' => 'sem-compra@example.com']);

    Livewire::test(CreateMailing::class)
        ->fillForm(['products' => [$product->id], 'is_essential' => true, 'subject' => 'Versão 0.6.3', 'body' => '<p>Recalcule.</p>'])
        ->call('create')
        ->assertHasNoFormErrors();

    $mailing = Mailing::sole();
    expect($mailing)->is_essential->toBeTrue()->and($mailing->products->modelKeys())->toBe([$product->id]);

    Livewire::test(EditMailing::class, ['record' => $mailing->id])
        ->fillForm(['subject' => 'Versão 0.6.3 corrigida'])
        ->mountAction('send')
        ->assertMountedActionModalSee(['1 pessoa vai receber', 'maria@example.com'])
        ->assertMountedActionModalDontSee('sem-compra@example.com')
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($mailing->refresh())->subject->toBe('Versão 0.6.3 corrigida')->isDraft()->toBeFalse()
        ->and($mailing->deliveries()->pluck('email')->all())->toBe(['maria@example.com']);

    $this->get('/admin/avisos')->assertOk()->assertSee('Versão 0.6.3 corrigida');
    $this->get("/admin/avisos/{$mailing->id}/envios")->assertOk()->assertSee('maria@example.com');
    $this->get("/admin/avisos/{$mailing->id}/edit")->assertForbidden();
});

it('does not open the review while the draft has errors', function () {
    $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPERADMIN]));
    $mailing = makeMailing([makeProduct()]);

    Livewire::test(EditMailing::class, ['record' => $mailing->id])
        ->fillForm(['subject' => ''])
        ->mountAction('send')
        ->assertHasFormErrors(['subject' => 'required'])
        ->assertActionNotMounted('send');
});

it('asks for an extra confirmation before writing to everyone', function () {
    $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPERADMIN]));
    $mailing = makeMailing();

    Livewire::test(ListMailings::class)
        ->callAction(TestAction::make('send')->table($mailing))
        ->assertHasActionErrors(['everyone']);
    expect($mailing->fresh()->isDraft())->toBeTrue();

    Livewire::test(ListMailings::class)
        ->callAction(TestAction::make('send')->table($mailing), ['everyone' => true])
        ->assertHasNoActionErrors();
    expect($mailing->fresh()->isDraft())->toBeFalse();
});

it('drops the product-only options when no product is chosen', function () {
    $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPERADMIN]));
    $mailing = makeMailing([makeProduct()], ['is_essential' => true, 'include_trials' => true]);

    Livewire::test(EditMailing::class, ['record' => $mailing->id])
        ->fillForm(['products' => []])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($mailing->refresh())->is_essential->toBeFalse()->include_trials->toBeFalse();
});

it('sends the test only to the admin, without an opt-out link', function () {
    $admin = User::factory()->create(['role' => User::ROLE_SUPERADMIN]);
    $this->actingAs($admin);
    $product = makeProduct();
    grantPurchase(makeBuyer(), $product);
    $mailing = makeMailing([$product]);

    Livewire::test(EditMailing::class, ['record' => $mailing->id])->callAction('test');

    $message = sentMessages()->sole()->getOriginalMessage();
    expect($message->getTo()[0]->getAddress())->toBe($admin->email)
        ->and($message->getHtmlBody())->not->toContain('/avisos/sair/')
        ->and($mailing->fresh()->isDraft())->toBeTrue();
});

it('duplicates a sent mailing as a clean draft and only deletes drafts', function () {
    $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPERADMIN]));
    $product = makeProduct();
    grantPurchase(makeBuyer(), $product);
    $mailing = confirmMailing(makeMailing([$product]));

    Livewire::test(ListMailings::class)
        ->assertActionHidden(TestAction::make('delete')->table($mailing))
        ->callAction(TestAction::make('replicate')->table($mailing));

    $copy = Mailing::whereKeyNot($mailing->id)->sole();
    expect($copy->isDraft())->toBeTrue()
        ->and($copy->products->modelKeys())->toBe([$product->id])
        ->and($copy->deliveries()->count())->toBe(0);
});

it('pauses, resumes and retries from the history', function () {
    $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPERADMIN]));
    $product = makeProduct();
    grantPurchase(makeBuyer(), $product);
    $mailing = confirmMailing(makeMailing([$product]));

    Livewire::test(ManageMailingDeliveries::class, ['record' => $mailing->id])->callAction('pause');
    expect($mailing->fresh()->isPaused())->toBeTrue();
    Livewire::test(ManageMailingDeliveries::class, ['record' => $mailing->id])->callAction('resume');
    expect($mailing->fresh()->isPaused())->toBeFalse();

    $delivery = $mailing->deliveries()->sole();
    $delivery->update(['status' => MailingDeliveryStatus::Unknown]);
    $mailing->completeIfDone();
    Livewire::test(ManageMailingDeliveries::class, ['record' => $mailing->id])->callAction(TestAction::make('retry')->table($delivery));

    expect($delivery->fresh()->status)->toBe(MailingDeliveryStatus::Pending)
        ->and($mailing->fresh()->completed_at)->toBeNull();
});

it('opens a new notice with the product already chosen', function () {
    $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPERADMIN]));
    $product = makeProduct();

    $this->get("/admin/produtos/{$product->id}/edit")->assertOk()->assertSee('Avisar compradores');
    Livewire::withQueryParams(['produto' => $product->id])->test(CreateMailing::class)->assertFormSet(['products' => [$product->id]]);
});

it('keeps the notices away from admins who are not superadmins', function () {
    $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));
    $mailing = makeMailing();

    $this->get('/admin/avisos')->assertForbidden();
    $this->get("/admin/avisos/{$mailing->id}/envios")->assertForbidden();
});
