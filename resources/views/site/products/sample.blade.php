@php
    // Shareable free-sample page (Produtos → Amostra grátis). The link is posted on social media, so the
    // download sits on the first screen and the full product comes right after.
    $sampleSize = $product->sampleSize();
    $text = $product->sample_text ?: 'Baixe grátis páginas selecionadas de ' . $product->title . ' e veja a linguagem, as ilustrações e o nível de detalhe antes de decidir.';
    $pages = array_slice($product->preview_images ?? [], 0, 6);
@endphp

<x-layouts.site
    :title="'Amostra grátis · ' . $product->title"
    :description="$text"
    :image="$product->cover_url">

    <x-site.page-hero>
        <div class="mx-auto grid max-w-5xl gap-8 px-4 py-8 sm:py-14 md:grid-cols-12 md:items-center">
            @if ($product->cover_url)
                <img src="{{ $product->cover_url }}" alt="Capa de {{ $product->title }}" width="600" height="800" fetchpriority="high" class="mx-auto aspect-[3/4] w-40 rounded-card object-cover shadow-card sm:w-56 md:col-span-4 md:w-full">
            @endif

            <div @class(['text-center md:text-left', 'md:col-span-8' => $product->cover_url, 'md:col-span-12' => ! $product->cover_url])>
                <p class="inline-flex items-center gap-1.5 rounded-full bg-accent px-3 py-1 text-sm font-bold text-brand-950">
                    @svg('heroicon-o-gift', 'size-4')
                    Amostra grátis
                </p>
                <h1 class="mt-4 text-balance font-display text-4xl font-bold leading-[1.05] tracking-tight text-ink sm:text-5xl">{{ $product->title }}</h1>
                @if ($product->subtitle)
                    <p class="mt-3 text-pretty text-lg font-medium text-ink/80">{{ $product->subtitle }}</p>
                @endif
                <p class="mt-4 max-w-2xl text-pretty leading-relaxed text-muted sm:text-lg">{{ $text }}</p>

                <div class="mt-6 flex flex-col items-center gap-2 md:items-start">
                    <x-ui.button :href="$product->sample_download_url" variant="gradient" size="lg" rel="nofollow" class="w-full sm:w-auto">
                        @svg('heroicon-o-arrow-down-tray', 'size-5')
                        Baixar amostra grátis
                    </x-ui.button>
                    <p class="text-sm text-muted">PDF · {{ $sampleSize }} · sem cadastro, é só baixar</p>
                </div>
            </div>
        </div>
    </x-site.page-hero>

    <div class="mx-auto max-w-5xl space-y-12 px-4 py-12">
        @if ($pages !== [])
            <section aria-labelledby="pages-heading">
                <h2 id="pages-heading" class="font-display text-2xl font-bold tracking-tight text-ink">Algumas páginas da amostra</h2>
                <ul class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4">
                    @foreach ($pages as $image)
                        <li>
                            <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($image['path']) }}" alt="{{ $image['alt'] }}" loading="lazy" width="1061" height="1500" class="w-full rounded-control border border-line bg-white shadow-card">
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section aria-labelledby="full-heading" class="rounded-card bg-primary-soft p-6 text-center sm:p-10">
            <h2 id="full-heading" class="text-balance font-display text-2xl font-bold text-on-primary-soft sm:text-3xl">Gostou? Leve a versão completa</h2>
            <p class="mx-auto mt-2 max-w-xl text-on-primary-soft/80">{{ $product->summary }}</p>
            <p class="mt-5 text-3xl font-bold tracking-tight text-ink">
                @if ($product->hasDiscount())
                    <span class="mr-2 text-base font-medium text-subtle line-through">{{ $product->formattedCompareAtPrice() }}</span>
                @endif
                {{ $product->formattedPrice() }}
            </p>
            <div class="mt-5 flex flex-col items-center justify-center gap-3 sm:flex-row">
                <x-ui.button :href="route('checkout.show', ['product' => $product->slug])" variant="gradient" size="lg" class="w-full sm:w-auto">Quero a versão completa</x-ui.button>
                <x-ui.button :href="$product->url" variant="outline" size="lg" class="w-full sm:w-auto">Ver todos os detalhes</x-ui.button>
            </div>
        </section>
    </div>
</x-layouts.site>
