<x-layouts.site title="Novidades por e-mail" :noindex="true">
    <div class="mx-auto w-full max-w-md px-4 py-12">
        <div class="rounded-card bg-surface p-6 text-center shadow-card">
            @if ($optedOut)
                <h1 class="text-2xl font-semibold text-ink">Pronto, você saiu da lista</h1>
                <p class="mt-3 text-sm text-muted">
                    {{ $email }} não recebe mais novidades. Você ainda recebe os e-mails da sua conta e avisos importantes sobre o que comprou, como uma correção.
                </p>

                <form method="POST" action="{{ route('mailings.resubscribe', ['token' => $token]) }}" class="mt-6">
                    @csrf
                    @method('DELETE')
                    <x-ui.button variant="outline" class="w-full">Quero voltar a receber</x-ui.button>
                </form>
            @else
                <h1 class="text-2xl font-semibold text-ink">Parar de receber novidades?</h1>
                <p class="mt-3 text-sm text-muted">
                    Vale para {{ $email }}. Você ainda recebe os e-mails da sua conta e avisos importantes sobre o que comprou, como uma correção.
                </p>

                <form method="POST" action="{{ route('mailings.unsubscribe.store', ['token' => $token]) }}" class="mt-6">
                    @csrf
                    <x-ui.button class="w-full">Não quero receber</x-ui.button>
                </form>
            @endif
        </div>
    </div>
</x-layouts.site>
