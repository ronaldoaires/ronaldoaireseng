<?php

/*
| Initial long sales page of "Concreto Armado sem Mistério".
| Used once by the migration that creates products.sales_page and by
| ProductSeeder on fresh installs. After that, the admin owns this content:
| edit it under Produtos → Página de vendas longa, never here.
*/

return [
    'enabled' => true,

    'headline' => 'Entenda o porquê de cada ferro, viga e pilar da sua obra',
    'promise' => 'Respostas diretas para as dúvidas da obra, com desenhos em 3D e o que a norma pede. Você sabe o que conferir antes de cada etapa e evita os erros que estragam a estrutura.',
    'price_note' => 'Preço de lançamento',
    'cta' => 'Quero o ebook',

    'stats' => [
        ['value' => '167', 'label' => 'páginas ilustradas'],
        ['value' => '21', 'label' => 'capítulos diretos'],
        ['value' => '42', 'label' => 'erros de obra explicados'],
        ['value' => '3D', 'label' => 'desenhos de cada peça'],
    ],

    'questions_eyebrow' => 'Isso já aconteceu com você?',
    'questions_heading' => 'Dúvidas que aparecem em toda obra',
    'questions' => [
        ['icon' => 'arrows-up-down', 'text' => 'Por que o ferro da viga fica embaixo e o da laje fica em cima, perto da viga?'],
        ['icon' => 'shield-check', 'text' => 'Quanto de concreto precisa cobrir o ferro para ele não enferrujar?'],
        ['icon' => 'bolt', 'text' => 'Essa trinca na parede é normal ou é sinal de problema na estrutura?'],
        ['icon' => 'beaker', 'text' => 'Colocar mais água deixa o concreto mais fácil ou mais fraco?'],
        ['icon' => 'clock', 'text' => 'Quando posso tirar as escoras da laje sem risco?'],
        ['icon' => 'document-text', 'text' => 'O que quer dizer "5 N2 c/21" na prancha do projeto?'],
    ],
    'questions_answer' => 'O livro responde cada uma delas de forma simples, com desenho e com o que a norma pede.',

    'gallery_eyebrow' => 'Desenhos em 3D',
    'gallery_heading' => 'Você vê onde vai cada ferro',
    'gallery_text' => 'Cada capítulo mostra a peça em 3D, com a armadura no lugar certo. Fica fácil entender o que a prancha do projeto quer dizer.',
    'gallery' => [
        ['image' => 'images/renders/ch02-caminho-cargas.webp', 'caption' => 'Para onde vai o peso da edificação?'],
        ['image' => 'images/renders/ch03-cargas-laje.webp', 'caption' => 'Que cargas a estrutura carrega?'],
        ['image' => 'images/renders/ch06-bitolas.webp', 'caption' => 'Aço: CA-50, CA-60 e as bitolas'],
        ['image' => 'images/renders/ch07-cobrimento.webp', 'caption' => 'Quanto de concreto cobre o aço?'],
        ['image' => 'images/renders/ch08-tipos-laje.webp', 'caption' => 'Lajes: maciça, treliçada ou nervurada?'],
        ['image' => 'images/renders/ch09-viga.webp', 'caption' => 'Vigas: por que o aço fica embaixo?'],
        ['image' => 'images/renders/ch10-emenda-pilar.webp', 'caption' => 'Pilares: por que tão cheios de estribo?'],
        ['image' => 'images/renders/ch11-fundacoes.webp', 'caption' => 'Fundações: sapata, bloco, estaca e radier'],
        ['image' => 'images/renders/ch17-escoramento.webp', 'caption' => 'Da fôrma à desforma'],
    ],

    'errors_eyebrow' => 'Um capítulo inteiro sobre isso',
    'errors_heading' => 'Os 42 erros que mais estragam estruturas',
    'errors_text' => 'Em ordem de obra, do projeto ao uso. Cada erro mostra o problema e como fazer certo. Use como lista de conferência antes de cada etapa.',
    'errors' => [
        ['number' => '4', 'title' => 'Sapata direto na terra', 'problem' => 'O ferro encosta no solo e o concreto perde água para a terra.', 'fix' => 'Lastro de concreto magro de 5 cm e espaçadores.'],
        ['number' => '7', 'title' => 'Armadura sem espaçador', 'problem' => 'O ferro encosta na fôrma, fica sem cobrimento e enferruja.', 'fix' => 'Espaçadores (calços) em toda a fôrma, na medida do projeto.'],
        ['number' => '11', 'title' => 'Negativa pisada', 'problem' => 'O ferro de cima desce e a laje trinca em cima da viga.', 'fix' => 'Tábuas para circular e conferência antes de concretar.'],
        ['number' => '18', 'title' => 'Furar viga ou pilar para passar cano', 'problem' => 'O furo corta o ferro e enfraquece a peça.', 'fix' => 'Passagens previstas no projeto, nunca abertas depois.'],
    ],
    'phases_heading' => 'E mais 38 erros, separados pelas 7 fases da obra:',
    'phases' => [
        'Projeto e fundação',
        'Armação',
        'Fôrma e escoramento',
        'O concreto',
        'Concretagem',
        'Impermeabilização',
        'Cura, desforma e uso',
    ],

    'method_eyebrow' => 'Como você aprende',
    'method_heading' => 'Todo capítulo começa pela resposta',
    'method_text' => 'Você abre no assunto da sua dúvida e já encontra a resposta. Se quiser, vai mais fundo.',
    'method' => [
        ['title' => 'Em 10 segundos', 'text' => 'A resposta curta, logo no começo.'],
        ['title' => 'Explicação com desenho', 'text' => 'A peça em 3D e o ferro no lugar certo.'],
        ['title' => 'Dúvidas frequentes', 'text' => 'As perguntas que aparecem na obra.'],
        ['title' => 'Erros comuns', 'text' => 'O que dá errado e como evitar.'],
        ['title' => 'O que diz a norma', 'text' => 'A referência para consultar a fonte.'],
        ['title' => 'Resumo e teste', 'text' => 'Para fixar antes do próximo capítulo.'],
    ],

    'audience_eyebrow' => 'Para quem é',
    'audience_heading' => 'Feito para quem vive a obra',
    'audience_text' => 'Não precisa saber cálculo. O livro avisa quando um trecho é para iniciante, estudante ou profissional.',
    'audience' => [
        ['icon' => 'home-modern', 'title' => 'Quem está construindo', 'text' => 'Acompanhe a obra sabendo o que conferir e o que perguntar ao engenheiro.'],
        ['icon' => 'wrench-screwdriver', 'title' => 'Mestre de obras e equipe', 'text' => 'Entenda o motivo de cada detalhe do projeto e execute com mais segurança.'],
        ['icon' => 'academic-cap', 'title' => 'Estudante', 'text' => 'Ligue o que aprende em sala ao que acontece no canteiro.'],
        ['icon' => 'briefcase', 'title' => 'Profissional', 'text' => 'Consulte rápido as normas, tabelas e o pré-dimensionamento.'],
    ],

    'parts_eyebrow' => 'O que tem no livro',
    'parts_heading' => 'Do caminho das cargas à desforma',
    'parts' => [
        ['icon' => 'cube-transparent', 'title' => 'Entender a estrutura', 'text' => 'Concreto armado, caminho das cargas, tipos de carga e esforços.'],
        ['icon' => 'square-3-stack-3d', 'title' => 'Conhecer os materiais', 'text' => 'Concreto, aço e cobrimento da armadura.'],
        ['icon' => 'building-office-2', 'title' => 'Cada peça da estrutura', 'text' => 'Lajes, vigas, pilares, fundações, escadas e reservatórios.'],
        ['icon' => 'wrench-screwdriver', 'title' => 'Da prancha ao canteiro', 'text' => 'Leitura do projeto, concretagem, fôrmas, escoramento, cura, fissuras e os 42 erros.'],
        ['icon' => 'calculator', 'title' => 'Para ir além', 'text' => 'Pré-dimensionamento, tabelas de consulta, respostas dos testes e glossário.'],
    ],

    'author_text' => 'Sou engenheiro civil e trabalho com projeto estrutural e BIM. Escrevi este livro para responder, de um jeito simples e com desenho, as dúvidas que aparecem entre o projeto e o canteiro.',
    'author_credentials' => [
        'Engenheiro Civil · CREA-MT 62629',
        'MBA em Gestão de Obras',
        'Pós-graduação em BIM',
    ],

    'final_heading' => 'Comece hoje a entender a sua obra',
    'guarantee' => 'Leia, veja se é para você. Se não gostar, peça o reembolso em até 7 dias e devolvo o valor pago.',
];
