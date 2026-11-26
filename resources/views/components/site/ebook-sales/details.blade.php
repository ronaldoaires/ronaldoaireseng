@props(['product', 'sales'])

@php
    $checkoutUrl = route('checkout.show', ['product' => $product->slug]);
    $cta = $sales['cta'] ?? null ?: 'Comprar agora';
    $person = config('showcase.person');
    $authorLinks = array_intersect_key($person['links'], array_flip(['Instagram', 'YouTube']));
    $eyebrow = 'text-xs font-bold uppercase tracking-[0.16em] text-primary';
    $title = 'mt-2 font-display text-3xl font-bold tracking-tight text-ink sm:text-4xl';
@endphp

{{-- Proof of value after the sample (edited in the admin): errors, chapter method, audience, contents and author. --}}
<div class="space-y-14">
    @if (filled($sales['errors'] ?? null))
        {{-- The strongest hook: real mistakes, shown as problem → fix. --}}
        <section aria-labelledby="ebook-errors-heading" class="rounded-card bg-ink px-5 py-10 text-white sm:px-10 sm:py-14">
            <div class="max-w-3xl">
                @if (filled($sales['errors_eyebrow'] ?? null))
                    <p class="text-xs font-bold uppercase tracking-[0.16em] text-accent">{{ $sales['errors_eyebrow'] }}</p>
                @endif
                <h2 id="ebook-errors-heading" class="mt-2 font-display text-3xl font-bold tracking-tight sm:text-5xl">{{ $sales['errors_heading'] ?? null ?: 'Erros que você vai evitar' }}</h2>
                @if (filled($sales['errors_text'] ?? null))
                    <p class="mt-4 text-lg text-white/75">{{ $sales['errors_text'] }}</p>
                @endif
            </div>

            <ul class="mt-10 grid gap-4 md:grid-cols-2">
                @foreach ($sales['errors'] as $error)
                    <li class="rounded-card bg-white/[0.06] p-5 ring-1 ring-white/15 sm:p-6">
                        <div class="flex items-center gap-3">
                            @if (filled($error['number'] ?? null))
                                <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-accent font-display text-lg font-bold text-brand-950">{{ $error['number'] }}</span>
                            @endif
                            <h3 class="font-display text-xl font-bold leading-tight">{{ $error['title'] }}</h3>
                        </div>
                        <p class="mt-4 flex items-start gap-2 text-white/80">
                            @svg('heroicon-s-x-circle', 'mt-0.5 size-5 shrink-0 text-red-400', ['aria-hidden' => 'true'])
                            <span><span class="font-semibold text-white">Problema:</span> {{ $error['problem'] }}</span>
                        </p>
                        <p class="mt-2 flex items-start gap-2 text-white/80">
                            @svg('heroicon-s-check-circle', 'mt-0.5 size-5 shrink-0 text-green-400', ['aria-hidden' => 'true'])
                            <span><span class="font-semibold text-white">Faça assim:</span> {{ $error['fix'] }}</span>
                        </p>
                    </li>
                @endforeach
            </ul>

            @if (filled($sales['phases'] ?? null))
                <div class="mt-10">
                    @if (filled($sales['phases_heading'] ?? null))
                        <p class="font-semibold">{{ $sales['phases_heading'] }}</p>
                    @endif
                    <ul class="mt-4 flex flex-wrap gap-2">
                        @foreach ($sales['phases'] as $phase)
                            <li class="rounded-full bg-white/10 px-3.5 py-1.5 text-sm font-medium ring-1 ring-white/20">
                                <span class="text-accent">{{ $loop->iteration }}.</span> {{ $phase }}
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <x-ui.button :href="$checkoutUrl" variant="light" size="lg" class="mt-10 w-full sm:w-auto">{{ $cta }}</x-ui.button>
        </section>
    @endif

    @if (filled($sales['method'] ?? null))
        {{-- How every chapter teaches: the format is part of the product. --}}
        <section aria-labelledby="ebook-method-heading">
            <div class="max-w-2xl">
                @if (filled($sales['method_eyebrow'] ?? null))
                    <p class="{{ $eyebrow }}">{{ $sales['method_eyebrow'] }}</p>
                @endif
                <h2 id="ebook-method-heading" class="{{ $title }}">{{ $sales['method_heading'] ?? null ?: 'Como você aprende' }}</h2>
                @if (filled($sales['method_text'] ?? null))
                    <p class="mt-3 text-lg text-muted">{{ $sales['method_text'] }}</p>
                @endif
            </div>

            <ol @class(['mt-8 grid grid-cols-2 gap-3 sm:gap-4', 'lg:grid-cols-6' => count($sales['method']) === 6, 'lg:grid-cols-4' => count($sales['method']) !== 6])>
                @foreach ($sales['method'] as $step)
                    <li class="rounded-card bg-surface p-4 shadow-card ring-1 ring-line sm:p-5">
                        <span class="flex size-9 items-center justify-center rounded-full bg-brand-gradient font-display font-bold text-white">{{ $loop->iteration }}</span>
                        <h3 class="mt-3 font-display text-lg font-bold leading-tight text-ink">{{ $step['title'] }}</h3>
                        <p class="mt-1 text-sm leading-snug text-muted">{{ $step['text'] }}</p>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    @if (filled($sales['audience'] ?? null))
        {{-- Who it is for: each reader finds their own reason to buy. --}}
        <section aria-labelledby="ebook-audience-heading">
            <div class="max-w-2xl">
                @if (filled($sales['audience_eyebrow'] ?? null))
                    <p class="{{ $eyebrow }}">{{ $sales['audience_eyebrow'] }}</p>
                @endif
                <h2 id="ebook-audience-heading" class="{{ $title }}">{{ $sales['audience_heading'] ?? null ?: 'Para quem é' }}</h2>
                @if (filled($sales['audience_text'] ?? null))
                    <p class="mt-3 text-lg text-muted">{{ $sales['audience_text'] }}</p>
                @endif
            </div>

            <ul class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($sales['audience'] as $item)
                    <li class="flex items-start gap-4 rounded-card bg-surface p-5 shadow-card ring-1 ring-line sm:block sm:p-6">
                        <span class="flex size-12 shrink-0 items-center justify-center rounded-control bg-primary-soft text-primary">
                            @svg('heroicon-o-' . ($item['icon'] ?? 'check-badge'), 'size-6', ['aria-hidden' => 'true'])
                        </span>
                        <div>
                            <h3 class="font-display text-xl font-bold text-ink sm:mt-4">{{ $item['title'] }}</h3>
                            <p class="mt-1 leading-relaxed text-muted sm:mt-2">{{ $item['text'] }}</p>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if (filled($sales['parts'] ?? null))
        {{-- What is inside: the parts of the material. --}}
        <section aria-labelledby="ebook-parts-heading" class="rounded-card bg-surface p-6 shadow-card ring-1 ring-line sm:p-10">
            <div class="max-w-2xl">
                @if (filled($sales['parts_eyebrow'] ?? null))
                    <p class="{{ $eyebrow }}">{{ $sales['parts_eyebrow'] }}</p>
                @endif
                <h2 id="ebook-parts-heading" class="{{ $title }}">{{ $sales['parts_heading'] ?? null ?: 'O que tem no material' }}</h2>
            </div>

            <ol class="mt-8 divide-y divide-line">
                @foreach ($sales['parts'] as $part)
                    <li class="flex items-start gap-4 py-5 first:pt-0 last:pb-0">
                        <span class="flex size-12 shrink-0 items-center justify-center rounded-control bg-primary-soft text-primary">
                            @svg('heroicon-o-' . ($part['icon'] ?? 'check-badge'), 'size-6', ['aria-hidden' => 'true'])
                        </span>
                        <div>
                            <h3 class="font-display text-xl font-bold text-ink"><span class="text-primary">Parte {{ $loop->iteration }}.</span> {{ $part['title'] }}</h3>
                            <p class="mt-1 leading-relaxed text-muted">{{ $part['text'] }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    @if (filled($sales['author_text'] ?? null))
        {{-- The author: a face and a registry build the trust a technical book needs. --}}
        <section aria-labelledby="ebook-author-heading" class="grid items-center gap-8 lg:grid-cols-12 lg:gap-12">
            <figure class="relative mx-auto w-full max-w-xs overflow-hidden rounded-2xl lg:col-span-4 lg:max-w-none">
                <img src="{{ asset('images/ronaldo-aires-capacete.webp') }}" alt="{{ $person['name'] }}, engenheiro civil, de capacete branco" width="720" height="720" loading="lazy" decoding="async" class="aspect-square w-full object-cover">
                <figcaption class="absolute bottom-4 left-4 rounded-md bg-white px-3 py-1.5 text-sm font-semibold text-ink">{{ config('showcase.profiles.engineering.badge') }}</figcaption>
            </figure>

            <div class="lg:col-span-8">
                <p class="{{ $eyebrow }}">Quem escreveu</p>
                <h2 id="ebook-author-heading" class="{{ $title }}">{{ $person['name'] }}</h2>
                <p class="mt-4 max-w-2xl text-lg leading-relaxed text-muted">{{ $sales['author_text'] }}</p>

                @if (filled($sales['author_credentials'] ?? null))
                    <ul class="mt-6 flex flex-wrap gap-2">
                        @foreach ($sales['author_credentials'] as $credential)
                            <li class="inline-flex items-center gap-1.5 rounded-full bg-primary-soft px-3 py-1.5 text-sm font-semibold text-on-primary-soft">
                                @svg('heroicon-o-check-badge', 'size-4', ['aria-hidden' => 'true'])
                                {{ $credential }}
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($authorLinks)
                    <p class="mt-6 text-muted">
                        Veja meus vídeos sobre erros de obra no
                        @foreach ($authorLinks as $network => $link)
                            <a href="{{ $link }}" target="_blank" rel="noopener" class="font-semibold text-primary underline">{{ $network }}</a>@if (! $loop->last) e @endif
                        @endforeach.
                    </p>
                @endif
            </div>
        </section>
    @endif
</div>
