<x-layouts.account :title="$product->title">
    <a href="{{ route('account.library') }}" class="mb-4 inline-flex min-h-11 items-center gap-1.5 text-sm font-medium text-primary hover:underline">
        @svg('heroicon-o-arrow-left', 'size-4')
        Minha biblioteca
    </a>

    <div class="flex gap-4">
        @if ($product->cover_thumb_url)
            <img src="{{ $product->cover_thumb_url }}" alt="" width="80" height="107" class="aspect-[3/4] w-20 shrink-0 rounded-control object-cover shadow-card">
        @endif
        <x-account.page-header :title="$product->title" :description="$product->subtitle" />
    </div>

    <div class="space-y-6">
        @if ($product->hasOnlineReader() && ($product->chapters->isNotEmpty() || $product->files->contains(fn ($file) => $file->extension() === 'pdf')))
            <section class="rounded-card bg-surface p-6 shadow-card" aria-labelledby="reader-heading">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 id="reader-heading" class="text-lg font-semibold text-ink">Versão digital</h2>
                        <p class="text-sm text-muted">{{ $product->chapters->isNotEmpty() ? $product->chapters->count().' capítulos' : 'Livro completo em PDF' }} para ler no celular ou no computador.</p>
                    </div>
                    <x-ui.button :href="route('account.reader', ['product' => $product->slug])">
                        @svg('heroicon-o-book-open', 'size-5')
                        {{ $purchase->lastChapter ? 'Continuar lendo' : 'Começar a ler' }}
                    </x-ui.button>
                </div>

                @if ($product->chapters->isNotEmpty())
                <ol class="mt-4 divide-y divide-line text-sm">
                    @foreach ($product->chapters as $chapter)
                        <li>
                            <a href="{{ route('account.reader', ['product' => $product->slug, 'chapter' => $chapter->slug]) }}"
                               class="flex min-h-12 items-center justify-between gap-3 hover:text-primary">
                                <span><span class="text-subtle">{{ $loop->iteration }}.</span> {{ $chapter->title }}</span>
                                @if ($purchase->last_chapter_id === $chapter->id)
                                    <x-ui.badge tone="info">Você parou aqui</x-ui.badge>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ol>
                @endif
            </section>
        @endif

        @if ($purchase->license_key)
            <section class="rounded-card bg-surface p-6 shadow-card" aria-labelledby="license-heading">
                <h2 id="license-heading" class="text-lg font-semibold text-ink">Chave de ativação</h2>
                <p class="mt-1 text-sm text-muted">Na primeira vez que abrir a planilha, escolha "Já comprei" e cole esta chave.</p>

                <p class="mt-4 select-all rounded-control border border-line bg-canvas px-4 py-3 text-center font-mono text-lg font-semibold tracking-wider text-ink">{{ $purchase->license_key }}</p>

                @if (session('license_status'))
                    <x-ui.alert tone="success" icon="check-circle" class="mt-4" role="status">
                        {{ session('license_status') }}
                    </x-ui.alert>
                @endif

                <h3 class="mt-6 text-sm font-semibold text-ink">
                    Computadores ativados ({{ $activations->count() }} de {{ config('licenses.max_activations') }})
                </h3>

                @if ($activations->isEmpty())
                    <p class="mt-2 text-sm text-muted">Nenhum ainda.</p>
                @else
                    <ul class="mt-3 space-y-3">
                        @foreach ($activations as $activation)
                            <li class="flex flex-col gap-3 rounded-control border border-line p-4 sm:flex-row sm:items-center">
                                <span class="flex size-11 shrink-0 items-center justify-center rounded-control bg-primary-soft text-primary">
                                    @svg('heroicon-o-computer-desktop', 'size-6')
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block font-medium text-ink">{{ $activation->displayName() }}</span>
                                    <span class="block text-xs text-subtle">
                                        Ativado em {{ $activation->activated_at->format('d/m/Y') }} · usado em {{ $activation->last_seen_at->format('d/m/Y') }}
                                    </span>
                                </span>
                                <form method="POST" action="{{ route('account.library.activations.destroy', ['product' => $product->slug, 'activation' => $activation->id]) }}"
                                      onsubmit="return confirm('Liberar este computador? A planilha nele volta a pedir a chave.')">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.button variant="outline" class="w-full sm:w-auto">Liberar</x-ui.button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <p class="mt-4 text-xs text-subtle">
                    Trocou de computador ou formatou? Libere o antigo aqui e ative no novo com a mesma chave.
                </p>

                <x-site.unblock-macros class="mt-4" />
            </section>
        @endif

        <section class="rounded-card bg-surface p-6 shadow-card" aria-labelledby="files-heading">
            <h2 id="files-heading" class="text-lg font-semibold text-ink">Arquivos</h2>

            @if ($product->files->isEmpty())
                <p class="mt-2 text-sm text-muted">Os arquivos ainda estão sendo preparados. Você recebe um aviso quando estiverem prontos.</p>
            @else
                <ul class="mt-3 space-y-3">
                    @foreach ($product->files as $file)
                        <li class="flex flex-col gap-3 rounded-control border border-line p-4 sm:flex-row sm:items-center">
                            <span class="flex size-11 shrink-0 items-center justify-center rounded-control bg-primary-soft text-primary">
                                @svg('heroicon-o-' . $file->iconName(), 'size-6')
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block font-medium text-ink">{{ $file->label }}</span>
                                <span class="block text-xs text-subtle">
                                    <span class="uppercase">{{ $file->extension() }}</span> · {{ $file->formattedSize() }}
                                    @if ($file->version) · versão {{ $file->version }} @endif
                                    @if ($last = $lastDownloads[$file->id] ?? null)
                                        · baixado em {{ \Illuminate\Support\Carbon::parse($last)->format('d/m/Y') }}
                                    @endif
                                </span>
                            </span>
                            {{-- Plain link (no form): the browser shows the native download progress. --}}
                            <x-ui.button :href="route('account.files.download', ['file' => $file->id])" variant="tonal" download>
                                @svg('heroicon-o-arrow-down-tray', 'size-5')
                                Baixar
                            </x-ui.button>
                        </li>
                    @endforeach
                </ul>

                <p class="mt-4 text-xs text-subtle">
                    Material de uso pessoal, conforme a <a href="{{ route('legal.license') }}" class="underline">Licença de Uso</a>.
                    Os downloads ficam registrados na sua conta.
                </p>
            @endif
        </section>

        @if ($product->isPublished())
            <section class="rounded-card bg-surface p-6 shadow-card" aria-labelledby="feedback-heading">
                <h2 id="feedback-heading" class="scroll-mt-24 text-lg font-semibold text-ink">Sua experiência ajuda a melhorar</h2>
                <p class="mt-2 text-sm text-muted">Conte o que achou do material ou sugira um assunto.</p>
                @if (session('feedback_status'))
                    <x-ui.alert tone="success" icon="check-circle" class="mt-4" role="status">
                        {{ session('feedback_status') }}
                    </x-ui.alert>
                @endif
                <div class="mt-4 flex flex-wrap gap-3">
                    <x-ui.button :href="route('products.feedback.review', ['type' => $product->type->segment(), 'product' => $product->slug])" variant="outline">Avaliar produto</x-ui.button>
                    <x-ui.button :href="route('products.feedback.suggestion', ['type' => $product->type->segment(), 'product' => $product->slug])" variant="tonal">Sugerir melhoria</x-ui.button>
                </div>
            </section>
        @endif

        @unless ($product->isPublished())
            <x-ui.alert tone="info" icon="information-circle">
                Este material não está mais à venda, mas continua seu para sempre.
            </x-ui.alert>
        @endunless
    </div>
</x-layouts.account>
