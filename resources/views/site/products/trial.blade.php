@php
    // Shareable free-trial page of a spreadsheet. The link is posted on social media, so the
    // download sits on the first screen; how to start and what happens after come right after.
    $trialSize = $product->trialSize();
    $text = 'Baixe a planilha completa e use tudo por ' . $trialDays . ' dias, sem cartão e sem cadastro no site. Depois, é só ativar a chave para continuar.';
@endphp

<x-layouts.site
    :title="'Teste grátis · ' . $product->title"
    :description="$text"
    :image="$product->cover_url">

    <x-site.page-hero>
        <div class="mx-auto grid max-w-5xl gap-8 px-4 py-8 sm:py-14 md:grid-cols-12 md:items-center">
            @if ($product->cover_url)
                <img src="{{ $product->cover_url }}" alt="{{ $product->title }}" width="600" height="800" fetchpriority="high" class="mx-auto aspect-[3/4] w-40 rounded-card object-cover shadow-card sm:w-56 md:col-span-4 md:w-full">
            @endif

            <div @class(['text-center md:text-left', 'md:col-span-8' => $product->cover_url, 'md:col-span-12' => ! $product->cover_url])>
                <p class="inline-flex items-center gap-1.5 rounded-full bg-accent px-3 py-1 text-sm font-bold text-brand-950">
                    @svg('heroicon-o-gift', 'size-4')
                    Teste grátis por {{ $trialDays }} dias
                </p>
                <h1 class="mt-4 text-balance font-display text-4xl font-bold leading-[1.05] tracking-tight text-ink sm:text-5xl">{{ $product->title }}</h1>
                @if ($product->subtitle)
                    <p class="mt-3 text-pretty text-lg font-medium text-ink/80">{{ $product->subtitle }}</p>
                @endif
                <p class="mt-4 max-w-2xl text-pretty leading-relaxed text-muted sm:text-lg">{{ $text }}</p>

                <div class="mt-6 flex flex-col items-center gap-2 md:items-start">
                    <x-ui.button :href="$product->trial_download_url" variant="gradient" size="lg" rel="nofollow" class="w-full sm:w-auto">
                        @svg('heroicon-o-arrow-down-tray', 'size-5')
                        Baixar grátis e testar {{ $trialDays }} dias
                    </x-ui.button>
                    <p class="text-sm text-muted">Excel para Windows · {{ $trialSize }} · sem cadastro, é só baixar</p>
                    @if ($extraFiles->isNotEmpty())
                        <a href="#tutorials-heading" class="text-sm font-semibold text-primary hover:underline">E baixe também os {{ $extraFiles->count() }} tutoriais em PDF</a>
                    @endif
                </div>
            </div>
        </div>
    </x-site.page-hero>

    <div class="mx-auto max-w-5xl space-y-12 px-4 py-12">
        <section aria-labelledby="start-heading">
            <h2 id="start-heading" class="font-display text-2xl font-bold tracking-tight text-ink">Como começar</h2>
            <div class="mt-5 grid gap-6 md:grid-cols-2">
                <x-site.unblock-macros />

                <ol class="space-y-3 text-ink">
                    <li class="flex gap-3">
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary-soft font-bold text-primary">1</span>
                        <span>Abra a planilha com internet e escolha <strong>Começar teste grátis</strong>. Ela pede só o seu e-mail.</span>
                    </li>
                    <li class="flex gap-3">
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary-soft font-bold text-primary">2</span>
                        <span>Durante {{ $trialDays }} dias tudo funciona: cálculo, detalhamento e PDF (com "versão de teste" no rodapé).</span>
                    </li>
                    <li class="flex gap-3">
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary-soft font-bold text-primary">3</span>
                        <span>Quando o teste acabar, a planilha continua abrindo os exemplos. Para calcular suas vigas, compre a licença e ative a chave <strong>no mesmo arquivo</strong>: nada para baixar de novo.</span>
                    </li>
                </ol>
            </div>
        </section>

        @if ($extraFiles->isNotEmpty())
            <section aria-labelledby="tutorials-heading">
                <h2 id="tutorials-heading" class="font-display text-2xl font-bold tracking-tight text-ink">Tutoriais para aprender a usar</h2>
                <p class="mt-2 text-muted">Exemplos resolvidos passo a passo. Baixe e acompanhe com a planilha aberta.</p>
                <ul class="mt-5 grid gap-3 sm:grid-cols-2">
                    @foreach ($extraFiles as $file)
                        <li>
                            <a href="{{ route('products.trial.file', ['type' => $product->type->segment(), 'product' => $product->slug, 'file' => $file->id]) }}" rel="nofollow" class="flex items-center gap-3 rounded-card border border-line bg-surface p-4 transition hover:border-primary">
                                @svg('heroicon-o-' . $file->iconName(), 'size-6 shrink-0 text-primary')
                                <span class="min-w-0 flex-1">
                                    <span class="block font-semibold text-ink">{{ $file->label }}</span>
                                    <span class="block text-sm text-muted">{{ strtoupper($file->extension()) }} · {{ $file->formattedSize() }}</span>
                                </span>
                                @svg('heroicon-o-arrow-down-tray', 'size-5 shrink-0 text-muted')
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section aria-labelledby="full-heading" class="rounded-card bg-primary-soft p-6 text-center sm:p-10">
            <h2 id="full-heading" class="text-balance font-display text-2xl font-bold text-on-primary-soft sm:text-3xl">Já decidiu? Compre e ative agora</h2>
            <p class="mx-auto mt-2 max-w-xl text-on-primary-soft/80">{{ $product->summary }}</p>
            <p class="mt-5 text-3xl font-bold tracking-tight text-ink">
                @if ($product->hasDiscount())
                    <span class="mr-2 text-base font-medium text-subtle line-through">{{ $product->formattedCompareAtPrice() }}</span>
                @endif
                {{ $product->formattedPrice() }}
            </p>
            <div class="mt-5 flex flex-col items-center justify-center gap-3 sm:flex-row">
                <x-ui.button :href="route('checkout.show', ['product' => $product->slug])" variant="gradient" size="lg" class="w-full sm:w-auto">Comprar a licença</x-ui.button>
                <x-ui.button :href="$product->url" variant="outline" size="lg" class="w-full sm:w-auto">Ver todos os detalhes</x-ui.button>
            </div>
        </section>
    </div>
</x-layouts.site>
