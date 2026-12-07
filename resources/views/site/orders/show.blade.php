@php
    $orderUrl = route('orders.show', ['purchase' => $purchase->uuid]);
    $whatsappUrl = 'https://wa.me/?text=' . rawurlencode('Meu pedido de ' . $product->title . ': ' . $orderUrl);
@endphp

<x-layouts.site title="Seu pedido" :noindex="true">
    <div class="mx-auto w-full max-w-md px-4 py-10">
        <div class="rounded-card bg-surface p-6 text-center shadow-card">
            <p class="text-sm text-subtle">{{ $product->type->getLabel() }}</p>
            <p class="mt-0.5 font-semibold text-ink">{{ $product->title }}</p>

            @if ($purchase->isPaid())
                <span class="mx-auto mt-6 flex size-14 items-center justify-center rounded-full bg-success-soft text-success">
                    @svg('heroicon-o-check-circle', 'size-8')
                </span>

                <h1 class="mt-4 text-2xl font-semibold">{{ (float) $purchase->amount > 0 ? 'Pagamento confirmado!' : 'Pronto!' }}</h1>

                @if ($purchase->license_key)
                    <div class="mt-6 rounded-control border border-line bg-canvas p-4 text-left">
                        <p class="text-sm font-semibold text-ink">Sua chave de ativação</p>
                        <p class="mt-2 select-all text-center font-mono text-lg font-semibold tracking-wider text-ink">{{ $purchase->license_key }}</p>
                        <p class="mt-2 text-xs text-subtle">Abra a planilha, escolha "Já comprei" e cole a chave. Vale para {{ config('licenses.max_activations') }} computadores.</p>
                    </div>

                    <x-site.unblock-macros class="mt-4" />
                @endif

                @if ($files->isNotEmpty())
                    <p class="mt-3 text-sm text-muted">Toque no botão para baixar.</p>

                    <div class="mt-6 flex flex-col gap-3">
                        @foreach ($files as $file)
                            <x-ui.button :href="route('orders.download', ['purchase' => $purchase->uuid, 'file' => $file->id])" variant="gradient" size="lg">
                                @svg('heroicon-o-arrow-down-tray', 'size-5')
                                Baixar {{ $file->label }}
                            </x-ui.button>
                        @endforeach
                    </div>

                    @unless ($isOwner)
                        <p class="mt-3 text-xs text-subtle">
                            Este link baixa até {{ \App\Models\Purchase::LINK_DOWNLOADS }} vezes, até {{ $purchase->linkExpiresAt()->format('d/m/Y') }}.
                            Restam {{ $purchase->linkDownloadsLeft() }}.
                        </p>
                    @endunless

                    <x-ui.button :href="$whatsappUrl" variant="outline" class="mt-5 w-full" target="_blank" rel="noopener">
                        @svg('heroicon-o-chat-bubble-left-right', 'size-5')
                        Enviar este link para meu WhatsApp
                    </x-ui.button>
                    <p class="mt-1.5 text-xs text-subtle">Assim você baixa de novo pelo celular ou pede ajuda a alguém da família.</p>
                @elseif ($purchase->user)
                    <p class="mt-3 text-sm text-muted">
                        O link de download deste pedido terminou. Sua compra continua na biblioteca de <strong class="text-ink">{{ $maskedEmail }}</strong>.
                    </p>
                @else
                    <p class="mt-3 text-sm text-muted">
                        O link de download deste pedido terminou. Informe um e-mail abaixo para guardar a compra na sua biblioteca.
                    </p>
                @endif

                @if ($purchase->user)
                    <div class="mt-6 border-t border-line pt-5 text-sm text-muted">
                        @if ($isOwner)
                            <x-ui.button :href="route('account.library.show', ['product' => $product->slug])" variant="tonal" class="w-full">Abrir na minha biblioteca</x-ui.button>
                        @else
                            Esta compra também está na biblioteca de <strong class="text-ink">{{ $maskedEmail }}</strong>.
                            <a href="{{ route('access.create') }}" class="font-medium text-primary underline">Receber o link de acesso</a>
                        @endif
                    </div>
                @else
                    <form method="POST" action="{{ route('orders.claim', ['purchase' => $purchase->uuid]) }}" class="mt-6 space-y-4 border-t border-line pt-5 text-left">
                        @csrf

                        <div>
                            <h2 class="font-semibold text-ink">Quer guardar no seu e-mail? (opcional)</h2>
                            <p class="mt-1 text-sm text-muted">Você recebe o link de acesso e pode ler online e baixar quando quiser, sem limite.</p>
                        </div>

                        <x-ui.input name="email" label="E-mail" type="email" inputmode="email" autocomplete="email" autocapitalize="off" spellcheck="false" placeholder="voce@gmail.com" maxlength="255" required />

                        <details class="text-sm" @if ($errors->has('password')) open @endif>
                            <summary class="cursor-pointer font-medium text-primary">Criar uma senha também</summary>

                            <div class="mt-3 space-y-4">
                                <x-ui.input name="password" label="Senha" type="password" autocomplete="new-password" />
                                <x-ui.input name="password_confirmation" label="Repita a senha" type="password" autocomplete="new-password" />
                            </div>
                        </details>

                        @error('password')
                            <p class="text-sm text-red-600">{{ $message }}</p>
                        @enderror

                        <x-ui.button variant="outline" class="w-full">Enviar para meu e-mail</x-ui.button>
                    </form>
                @endif
            @elseif ($purchase->hasActivePix())
                <h1 class="mt-6 text-2xl font-semibold">Pague com Pix</h1>
                <p class="mt-2 text-sm text-muted">
                    Abra o app do seu banco e escaneie o QR Code ou use o Pix copia e cola.
                    Valor: <strong class="text-ink">R$ {{ number_format((float) $purchase->amount, 2, ',', '.') }}</strong>
                </p>

                @if ($purchase->pix_qr_image)
                    <img src="data:image/png;base64,{{ $purchase->pix_qr_image }}" alt="QR Code do Pix" width="240" height="240" class="mx-auto mt-5 size-60 rounded-control border border-line bg-white p-2">
                @endif

                <label for="pix-code" class="mt-5 block text-left text-sm font-medium text-ink">Pix copia e cola</label>
                <textarea id="pix-code" readonly rows="3" class="mt-1.5 block w-full resize-none rounded-control border border-line bg-canvas px-3 py-2 text-xs text-ink break-all">{{ $purchase->pix_qr_code }}</textarea>

                <x-ui.button type="button" variant="gradient" size="lg" class="mt-3 w-full" data-copy-pix>
                    @svg('heroicon-o-clipboard-document', 'size-5')
                    <span data-copy-label>Copiar código Pix</span>
                </x-ui.button>

                <p class="mt-5 flex items-center justify-center gap-2 text-sm text-muted">
                    <span class="size-2 animate-pulse rounded-full bg-primary"></span>
                    Aguardando o pagamento...
                </p>

                <x-ui.alert tone="info" icon="information-circle" class="mt-5 text-left">
                    O código vale até {{ $purchase->pix_expires_at->timezone(config('app.timezone'))->format('H:i') }}.
                    Assim que o pagamento cair, o botão de baixar aparece aqui.
                    Se a internet cair, volte por este mesmo link.
                </x-ui.alert>

                <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="mt-4 inline-flex items-center gap-1.5 text-sm font-medium text-primary underline">
                    @svg('heroicon-o-chat-bubble-left-right', 'size-4')
                    Guardar o link deste pedido no WhatsApp
                </a>

                <script>
                    (() => {
                        const button = document.querySelector('[data-copy-pix]');
                        const code = document.getElementById('pix-code');

                        button?.addEventListener('click', async () => {
                            try {
                                await navigator.clipboard.writeText(code.value);
                            } catch {
                                code.select();
                                document.execCommand('copy');
                            }

                            button.querySelector('[data-copy-label]').textContent = 'Código copiado!';
                        });

                        // Reloads the page as soon as the payment is confirmed.
                        // Stops when the QR Code expires; a lost connection just retries.
                        const statusUrl = @json(route('orders.status', ['purchase' => $purchase->uuid]));
                        const expiresAt = {{ $purchase->pix_expires_at->getTimestampMs() }};

                        const check = async () => {
                            if (Date.now() > expiresAt) {
                                window.location.reload();

                                return;
                            }

                            try {
                                const response = await fetch(statusUrl, { headers: { Accept: 'application/json' } });
                                const order = await response.json();

                                if (order.paid || order.status !== 'pending') {
                                    window.location.reload();

                                    return;
                                }
                            } catch {
                                // Offline or server busy: try again on the next round.
                            }

                            setTimeout(check, 4000);
                        };

                        setTimeout(check, 4000);
                    })();
                </script>
            @elseif ($purchase->status === 'pending' && filled($purchase->payment_id) && blank($purchase->pix_qr_code))
                <span class="mx-auto mt-6 flex size-14 items-center justify-center rounded-full bg-primary-soft text-primary">
                    @svg('heroicon-o-clock', 'size-8')
                </span>

                <h1 class="mt-4 text-2xl font-semibold">Estamos confirmando seu pagamento</h1>
                <p class="mt-3 text-sm text-muted">
                    Assim que o Mercado Pago confirmar, o botão de baixar aparece nesta página. Volte por este mesmo link.
                </p>

                <x-ui.button :href="$whatsappUrl" variant="outline" class="mt-5 w-full" target="_blank" rel="noopener">
                    @svg('heroicon-o-chat-bubble-left-right', 'size-5')
                    Guardar o link no WhatsApp
                </x-ui.button>
            @else
                <span class="mx-auto mt-6 flex size-14 items-center justify-center rounded-full bg-primary-soft text-primary">
                    @svg('heroicon-o-clock', 'size-8')
                </span>

                <h1 class="mt-4 text-2xl font-semibold">
                    {{ $purchase->status === 'failed' ? 'O pagamento não foi aprovado' : 'Pagamento ainda não concluído' }}
                </h1>
                <p class="mt-3 text-sm text-muted">
                    {{ filled($purchase->pix_qr_code) ? 'O código Pix venceu, mas o pedido continua salvo.' : 'O pedido continua salvo.' }}
                    Você pode tentar de novo quando quiser.
                </p>

                @error('payment')
                    <x-ui.alert tone="danger" class="mt-5 text-left">{{ $message }}</x-ui.alert>
                @enderror

                <div class="mt-6 flex flex-col gap-3">
                    @if ($purchase->status !== 'refunded')
                        <form method="POST" action="{{ route('orders.pix', ['purchase' => $purchase->uuid]) }}">
                            @csrf
                            <x-ui.button variant="gradient" size="lg" class="w-full">Gerar novo Pix</x-ui.button>
                        </form>
                    @endif

                    <x-ui.button :href="route('checkout.show', ['product' => $product->slug])" variant="outline">Pagar de outra forma</x-ui.button>
                </div>
            @endif
        </div>

        <p class="mt-6 text-center text-xs text-subtle">
            Pedido {{ Str::upper(Str::substr($purchase->uuid, 0, 8)) }}. Guarde o link desta página: é por ele que você baixa.
        </p>
    </div>
</x-layouts.site>
