<x-legal.page
    title="Licença de Uso"
    description="O que você pode e o que não pode fazer com os ebooks, planilhas e a versão digital comprados no site.">

    <x-legal.section title="1. O que a compra garante">
        <p>
            Ao comprar um ebook ou uma planilha, você recebe uma licença <strong>pessoal, não exclusiva e intransferível</strong>
            para usar o material, sem prazo de validade, enquanto respeitar esta licença.
        </p>
    </x-legal.section>

    <x-legal.section title="2. Você pode">
        <ul>
            <li>ler, estudar e imprimir o ebook para uso próprio;</li>
            <li>usar as planilhas em quantos projetos quiser, inclusive projetos feitos para seus clientes;</li>
            <li>guardar cópias de segurança dos arquivos nos seus dispositivos;</li>
            <li>citar trechos curtos com indicação da fonte, como em trabalhos acadêmicos.</li>
        </ul>
    </x-legal.section>

    <x-legal.section title="3. Você não pode">
        <ul>
            <li>compartilhar, enviar, publicar ou disponibilizar os arquivos, no todo ou em parte, por qualquer meio (grupos, redes sociais, nuvem, sites);</li>
            <li>revender, alugar, sublicenciar ou incluir o material em cursos, apostilas ou produtos, pagos ou gratuitos;</li>
            <li>remover proteções, senhas, marcas d'água ou a identificação do comprador;</li>
            <li>copiar fórmulas, macros ou códigos das planilhas para criar outro produto;</li>
            <li>dar acesso à sua conta ou à versão digital para outra pessoa.</li>
        </ul>
    </x-legal.section>

    <x-legal.section title="4. Planilhas: ativação e teste grátis">
        <ul>
            <li>Cada compra de planilha gera uma <strong>chave de ativação</strong>, que aparece na página do pedido, na sua biblioteca e no e-mail de acesso.</li>
            <li>A chave vale para <strong>até {{ config('licenses.max_activations') }} computadores</strong> seus ao mesmo tempo. Para trocar de computador, libere o antigo em Minha conta e ative no novo.</li>
            <li>É preciso internet para ativar. Depois, a planilha confere a licença sozinha de tempos em tempos e funciona até {{ config('licenses.offline_days') }} dias sem internet.</li>
            <li>O teste grátis dura {{ config('licenses.trial_days') }} dias e vale uma vez por computador. Terminado o teste, a planilha abre só para consulta até ser ativada.</li>
            <li>Se a compra for cancelada ou estornada, a chave deixa de valer.</li>
            <li>Na primeira ativação ou no início do teste, a planilha mostra um resumo desta licença e pede o seu aceite. A data e a versão aceitas ficam registradas.</li>
        </ul>
    </x-legal.section>

    <x-legal.section title="5. Uso em empresas e turmas">
        <p>
            Cada licença vale para uma pessoa. Para equipes, escritórios ou turmas de curso, fale comigo em
            <a href="mailto:{{ config('legal.email') }}">{{ config('legal.email') }}</a> para uma licença coletiva.
        </p>
    </x-legal.section>

    <x-legal.section title="6. Identificação e violação">
        <p>
            Cada página do ebook em PDF entregue após a compra contém o nome confirmado no checkout, e os relatórios em PDF gerados
            pelas planilhas trazem o nome do titular da licença no rodapé. Os downloads e as ativações ficam registrados.
            O uso fora desta licença leva ao bloqueio da conta, sem reembolso, e pode gerar responsabilização nos termos da
            Lei 9.610/1998 (Direitos Autorais) e do art. 184 do Código Penal.
        </p>
    </x-legal.section>

    <x-legal.section title="7. Responsabilidade técnica">
        <p>
            O material é de apoio e estudo. As planilhas de cálculo não substituem o projeto estrutural elaborado e assinado por
            engenheiro habilitado, com a devida ART (Lei 6.496/1977). Os resultados dependem dos dados lançados e só cobrem os casos
            descritos na ajuda de cada planilha. A conferência dos resultados e a responsabilidade técnica por projetos e obras
            são do profissional que o utiliza. Veja também os <a href="{{ route('legal.terms') }}">Termos de Uso</a>.
        </p>
    </x-legal.section>
</x-legal.page>
