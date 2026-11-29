<x-layouts.site title="Receber meu acesso" :noindex="true">
    <div class="mx-auto w-full max-w-md px-4 py-12">
        <h1 class="text-2xl font-semibold">Receber meu acesso</h1>
        <p class="mt-1 text-sm text-muted">
            Informe o e-mail usado na compra. Enviamos um link que abre sua biblioteca, sem precisar de senha.
        </p>

        <form method="POST" action="{{ route('access.store') }}" class="mt-6 space-y-6 rounded-card bg-surface p-6 shadow-card">
            @csrf
            <x-auth.bot-trap />

            <x-ui.input name="email" label="E-mail" type="email" autocomplete="email" autocapitalize="off" required autofocus />

            <x-ui.button class="w-full">Enviar link de acesso</x-ui.button>
        </form>

        <x-ui.alert tone="info" icon="information-circle" class="mt-4">
            Pagou sem informar e-mail? Abra o link do pedido que você guardou no WhatsApp.
            Se perdeu o link, <a href="{{ route('contact.show') }}" class="underline">fale comigo</a> com seu nome e telefone que eu reenvio.
        </x-ui.alert>

        <p class="mt-4 text-center text-sm">
            Tem senha?
            <a href="{{ route('login') }}" class="text-primary underline">Entrar com e-mail e senha</a>
        </p>
    </div>
</x-layouts.site>
