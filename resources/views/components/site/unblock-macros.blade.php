{{-- Windows marks downloaded workbooks and Excel then blocks their macros with a red
     "Risco de segurança" bar and no button to allow them. One unblock per file fixes it. --}}
<div {{ $attributes->merge(['class' => 'rounded-control border border-line bg-canvas p-4 text-left']) }}>
    <p class="flex items-center gap-2 text-sm font-semibold text-ink">
        @svg('heroicon-o-shield-check', 'size-5 shrink-0 text-primary')
        Antes de abrir: libere as macros
    </p>
    <p class="mt-1 text-sm text-muted">O Windows bloqueia planilhas baixadas da internet. É só uma vez por arquivo:</p>
    <ol class="mt-2 list-decimal space-y-1 pl-5 text-sm text-ink">
        <li>Clique com o botão direito no arquivo e escolha <strong>Propriedades</strong>.</li>
        <li>Na aba Geral, marque <strong>Desbloquear</strong> (no fim da janela) e clique em <strong>OK</strong>.</li>
        <li>Abra a planilha. Se aparecer a faixa amarela, clique em <strong>Habilitar Conteúdo</strong>.</li>
    </ol>
    <p class="mt-2 text-xs text-subtle">Funciona no Excel para Windows (Microsoft 365, 2021, 2019 ou 2016).</p>
</div>
