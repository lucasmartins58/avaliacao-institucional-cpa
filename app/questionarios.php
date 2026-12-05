<?php
/**
 * Instrumentos da CPA 2026/2 (VI Ciclo Avaliativo 2025–2027).
 * Tipos de questão: likert (1–5 + NSA), nps (0–10), aberta (texto opcional).
 * Os códigos (q1, q2...) são gravados no banco: não renumere depois que a coleta começar.
 */

const ESCALA_LIKERT = [
    1 => 'Discordo totalmente',
    2 => 'Discordo parcialmente',
    3 => 'Nem concordo nem discordo',
    4 => 'Concordo parcialmente',
    5 => 'Concordo totalmente',
];

const QUESTIONARIOS = [
    'ADD' => [
        'sigla' => 'ADD',
        'titulo' => 'Avaliação Discente do Docente',
        'publico' => 'discente',
        'apresentacao' => 'Este instrumento tem como objetivo conhecer sua percepção sobre a atuação dos docentes no semestre e subsidiar ações de acompanhamento e aprimoramento da qualidade do ensino. Avalie cada professor considerando exclusivamente sua experiência com ele(a) no componente curricular cursado. As respostas serão analisadas de forma agregada, preservando a confidencialidade dos estudantes.',
        'blocos' => [
            ['titulo' => 'Avaliação da atuação docente', 'questoes' => [
                'q1' => ['likert', 'O(A) docente demonstra domínio dos conteúdos trabalhados e os apresenta, com as orientações, de forma clara e objetiva.'],
                'q2' => ['likert', 'As estratégias e metodologias utilizadas pelo(a) docente favorecem minha participação e aprendizagem.'],
                'q3' => ['likert', 'O(A) docente favorece a articulação entre teoria e prática, quando pertinente ao componente curricular.'],
                'q4' => ['likert', 'O(A) docente está disponível e fornece orientações e/ou feedbacks que contribuem para minha aprendizagem.'],
            ]],
            ['titulo' => 'Contribuição aberta — opcional', 'questoes' => [
                'aberta' => ['aberta', 'Caso deseje, registre uma sugestão objetiva que possa contribuir para o aprimoramento da atuação docente, ressaltando o papel do mesmo em eixos de sua atuação (Ex.: o professor X leciona no eixo/disciplina A, mas também no B; dessa forma, detalhe sobre a atuação do mesmo em cada um dos eixos/disciplinas).'],
            ]],
        ],
        'rodape' => 'Avalie com responsabilidade e respeito. Sua participação contribui para o aprimoramento da qualidade do ensino.',
    ],

    // AIG 2026/2 — Questionário Discente (AIG_2026_2_Questionario_Discente_REESTRUTURADO_FINAL.docx)
    'AIG_DISC' => [
        'sigla' => 'AIG',
        'titulo' => 'Avaliação Institucional Geral — Discente',
        'publico' => 'discente',
        'apresentacao' => 'A Avaliação Institucional, conduzida pela Comissão Própria de Avaliação (CPA), tem como objetivo conhecer sua percepção sobre a IES e subsidiar ações de melhoria da instituição e dos cursos. Sua participação é muito importante. Responda considerando sua experiência no semestre atual. As respostas serão analisadas de forma agregada, preservando a confidencialidade dos participantes.',
        'blocos' => [
            ['titulo' => 'Bloco A — Núcleo fixo', 'questoes' => [
                'q1' => ['likert', 'De modo geral, estou satisfeito(a) com a IES.'],
                'q2' => ['likert', 'A comunicação da IES é clara e me permite acessar, em tempo adequado, as informações de que necessito.'],
                'q3' => ['likert', 'Percebo que a IES realiza melhorias a partir das necessidades identificadas junto à comunidade acadêmica.'],
                'q4' => ['likert', 'Conheço a atuação da Comissão Própria de Avaliação (CPA).'],
                'q5' => ['likert', 'Os resultados e/ou melhorias decorrentes das avaliações realizadas pela CPA são divulgados aos estudantes.'],
            ]],
            ['titulo' => 'Bloco B — Planejamento e avaliação institucional', 'questoes' => [
                'q6' => ['likert', 'A Avaliação Institucional oferece oportunidade para que os estudantes expressem sua percepção sobre a instituição e o curso.'],
                'q7' => ['likert', 'Percebo que os resultados das avaliações institucionais são considerados no planejamento de melhorias da IES.'],
                'q8' => ['likert', 'As melhorias realizadas pela IES são comunicadas de forma que consigo relacioná-las às necessidades identificadas pela comunidade acadêmica.'],
            ]],
            ['titulo' => 'Bloco C — Desenvolvimento institucional', 'questoes' => [
                'q9' => ['likert', 'Conheço a missão e os principais objetivos institucionais da IES.'],
                'q10' => ['likert', 'Percebo coerência entre a missão da IES e as atividades de ensino, pesquisa/iniciação científica e extensão desenvolvidas pela instituição.'],
                'q11' => ['likert', 'A formação oferecida pela IES contribui para minha preparação profissional e para o desenvolvimento das competências previstas no meu curso.'],
            ]],
            ['titulo' => 'Bloco D — Responsabilidade social', 'questoes' => [
                'q12' => ['likert', 'A IES desenvolve ações de extensão e/ou responsabilidade social que contribuem para a comunidade e para o desenvolvimento regional.'],
                'q13' => ['likert', 'A instituição promove respeito à diversidade, inclusão e igualdade de oportunidades no ambiente acadêmico.'],
                'q14' => ['likert', 'As condições de acessibilidade da IES favorecem a participação das pessoas com deficiência nas atividades acadêmicas e institucionais.'],
            ]],
            ['titulo' => 'Bloco E — Indicadores sentinela', 'questoes' => [
                'q15' => ['likert', 'Os laboratórios utilizados nas atividades práticas do meu curso apresentam estrutura, equipamentos e condições adequadas para o desenvolvimento das atividades acadêmicas previstas.'],
                'q16' => ['likert', 'Os serviços e setores de atendimento ao estudante respondem adequadamente às minhas necessidades acadêmicas.'],
                'q17' => ['likert', 'A coordenação do meu curso é acessível e contribui para a organização e o acompanhamento das atividades acadêmicas.'],
                'q18' => ['likert', 'As salas de aula apresentam condições adequadas de espaço, conforto, iluminação, climatização e recursos para o desenvolvimento das atividades acadêmicas.'],
            ]],
            ['titulo' => 'Bloco F — NPS institucional e do curso', 'questoes' => [
                'nps' => ['nps', 'Em uma escala de 0 a 10, qual a probabilidade de você recomendar a IES a um amigo, familiar ou conhecido?'],
                'nps_curso' => ['nps', 'Em uma escala de 0 a 10, qual a probabilidade de você recomendar seu curso da IES a alguém interessado nessa área de formação?'],
            ]],
            ['titulo' => 'Bloco G — Contribuição aberta', 'questoes' => [
                'aberta' => ['aberta', 'Na sua opinião, qual é a principal melhoria que a IES ou o seu curso deveria priorizar?'],
            ]],
        ],
        'rodape' => 'Sua participação contribui para o aprimoramento contínuo da IES. Obrigado(a) por participar!',
    ],

    'AIG_DOC' => [
        'sigla' => 'AIG',
        'titulo' => 'Avaliação Institucional Geral — Docente',
        'publico' => 'docente',
        'apresentacao' => 'A Avaliação Institucional, conduzida pela Comissão Própria de Avaliação (CPA), tem como objetivo conhecer sua percepção sobre a IES e subsidiar o planejamento e as ações de melhoria da instituição e dos cursos. Responda considerando sua experiência institucional e acadêmica no semestre atual. As respostas serão analisadas de forma agregada, preservando a confidencialidade dos participantes.',
        'identificacao' => 'cursos',
        'blocos' => [
            ['titulo' => 'Bloco A — Núcleo fixo', 'questoes' => [
                'q1' => ['likert', 'De modo geral, estou satisfeito(a) com a IES como instituição de ensino e ambiente de trabalho.'],
                'q2' => ['likert', 'A comunicação institucional é clara e me permite acessar, em tempo adequado, as informações necessárias ao desenvolvimento das minhas atividades.'],
                'q3' => ['likert', 'Percebo que a IES realiza melhorias a partir das necessidades identificadas junto à comunidade acadêmica.'],
                'q4' => ['likert', 'Conheço a atuação da Comissão Própria de Avaliação (CPA).'],
                'q5' => ['likert', 'Os resultados e/ou melhorias decorrentes das avaliações realizadas pela CPA são divulgados adequadamente à comunidade acadêmica.'],
            ]],
            ['titulo' => 'Bloco B — Planejamento e avaliação institucional', 'questoes' => [
                'q6' => ['likert', 'A Avaliação Institucional possibilita a participação efetiva dos docentes na identificação de potencialidades e necessidades de melhoria da instituição e dos cursos.'],
                'q7' => ['likert', 'Percebo que os resultados da Avaliação Institucional são considerados no planejamento e na tomada de decisões da IES.'],
                'q8' => ['likert', 'As ações de melhoria decorrentes dos processos avaliativos são acompanhadas e comunicadas à comunidade acadêmica.'],
            ]],
            ['titulo' => 'Bloco C — Desenvolvimento institucional', 'questoes' => [
                'q9' => ['likert', 'Conheço a missão, os objetivos institucionais e as diretrizes do Plano de Desenvolvimento Institucional (PDI) da IES.'],
                'q10' => ['likert', 'Percebo coerência entre o PDI, as políticas institucionais e as ações acadêmicas desenvolvidas pela IES.'],
                'q11' => ['likert', 'Conheço o Projeto Pedagógico do(s) Curso(s) em que atuo e percebo coerência entre o PPC, o perfil do egresso e as práticas acadêmicas desenvolvidas.'],
                'q12' => ['likert', 'As condições institucionais favorecem o desenvolvimento das atividades de ensino, pesquisa/iniciação científica e extensão.'],
            ]],
            ['titulo' => 'Bloco D — Responsabilidade social', 'questoes' => [
                'q13' => ['likert', 'A IES desenvolve ações de extensão e/ou responsabilidade social que contribuem para a comunidade e para o desenvolvimento regional.'],
                'q14' => ['likert', 'A instituição promove respeito à diversidade, inclusão e igualdade de oportunidades no ambiente acadêmico.'],
                'q15' => ['likert', 'As políticas e condições de acessibilidade favorecem a participação das pessoas com deficiência nas atividades acadêmicas e institucionais.'],
            ]],
            ['titulo' => 'Bloco E — Indicadores sentinela', 'questoes' => [
                'q16' => ['likert', 'De modo geral, considero satisfatória a atuação do(a) meu(minha) coordenador(a) direto(a) na gestão e no acompanhamento das atividades do curso.'],
                'q17' => ['likert', 'A infraestrutura e os recursos disponibilizados pela IES atendem adequadamente às necessidades das atividades acadêmicas que desenvolvo.'],
                'q18' => ['likert', 'De modo geral, considero satisfatória a qualidade acadêmica do(s) curso(s) em que atuo.'],
                'q19' => ['likert', 'Meu coordenador conduz a equipe de forma clara, respeitosa e acessível, oferecendo orientação e suporte adequados para o desenvolvimento das atividades docentes.'],
            ]],
            ['titulo' => 'Bloco F — NPS institucional', 'questoes' => [
                'nps' => ['nps', 'Em uma escala de 0 a 10, qual a probabilidade de você recomendar a IES a um amigo, familiar ou profissional de sua rede de relacionamento?'],
            ]],
            ['titulo' => 'Bloco G — Contribuição aberta', 'questoes' => [
                'aberta' => ['aberta', 'Na sua opinião, qual é a principal melhoria que a IES ou o(s) curso(s) em que atua deveria(m) priorizar?'],
            ]],
        ],
        'rodape' => 'Sua participação contribui para o aprimoramento contínuo da IES. Obrigado(a) por participar!',
    ],

    'AIG_TA' => [
        'sigla' => 'AIG',
        'titulo' => 'Avaliação Institucional Geral — Técnico-administrativo',
        'publico' => 'colaborador',
        'apresentacao' => 'A Avaliação Institucional, conduzida pela Comissão Própria de Avaliação (CPA), tem como objetivo conhecer sua percepção sobre a IES e subsidiar o planejamento e as ações de melhoria institucional. Responda considerando sua experiência de trabalho no semestre atual. As respostas serão analisadas de forma agregada, preservando a confidencialidade dos participantes.',
        'identificacao' => 'setor',
        'blocos' => [
            ['titulo' => 'Bloco A — Núcleo fixo', 'questoes' => [
                'q1' => ['likert', 'De modo geral, estou satisfeito(a) com a IES como instituição e ambiente de trabalho.'],
                'q2' => ['likert', 'A comunicação institucional é clara e me permite acessar, em tempo adequado, as informações necessárias ao desenvolvimento das minhas atividades.'],
                'q3' => ['likert', 'Percebo que a IES realiza melhorias a partir das necessidades identificadas junto à comunidade acadêmica e aos colaboradores.'],
                'q4' => ['likert', 'Conheço a atuação da Comissão Própria de Avaliação (CPA).'],
                'q5' => ['likert', 'Os resultados e/ou melhorias decorrentes das avaliações realizadas pela CPA são divulgados adequadamente aos colaboradores.'],
            ]],
            ['titulo' => 'Bloco B — Planejamento e avaliação institucional', 'questoes' => [
                'q6' => ['likert', 'A Avaliação Institucional possibilita que os técnico-administrativos expressem sua percepção sobre a instituição e suas condições de trabalho.'],
                'q7' => ['likert', 'Percebo que os resultados da Avaliação Institucional são considerados no planejamento e na tomada de decisões da IES.'],
                'q8' => ['likert', 'As ações de melhoria decorrentes dos processos avaliativos são acompanhadas e comunicadas aos colaboradores.'],
            ]],
            ['titulo' => 'Bloco C — Desenvolvimento institucional', 'questoes' => [
                'q9' => ['likert', 'Conheço a missão, os objetivos institucionais e as diretrizes do Plano de Desenvolvimento Institucional (PDI) relacionadas à minha atuação.'],
                'q10' => ['likert', 'Percebo coerência entre a missão da IES, suas políticas institucionais e as práticas desenvolvidas no cotidiano da instituição.'],
                'q11' => ['likert', 'A IES oferece condições adequadas para que meu setor contribua para o cumprimento de suas atividades acadêmicas e institucionais.'],
            ]],
            ['titulo' => 'Bloco D — Responsabilidade social', 'questoes' => [
                'q12' => ['likert', 'A IES desenvolve ações de extensão e/ou responsabilidade social que contribuem para a comunidade e para o desenvolvimento regional.'],
                'q13' => ['likert', 'A instituição promove respeito à diversidade, inclusão e igualdade de oportunidades no ambiente institucional.'],
                'q14' => ['likert', 'As políticas e condições de acessibilidade favorecem a participação das pessoas com deficiência nas atividades e nos espaços institucionais.'],
            ]],
            ['titulo' => 'Bloco E — Indicadores sentinela', 'questoes' => [
                'q15' => ['likert', 'O ambiente, a infraestrutura e os recursos disponíveis são adequados ao desenvolvimento das minhas atividades de trabalho.'],
                'q16' => ['likert', 'Existe integração e cooperação adequadas entre os setores para o desenvolvimento das atividades institucionais.'],
                'q17' => ['likert', 'De modo geral, considero satisfatória a qualidade dos serviços e processos institucionais da IES.'],
                'q18' => ['likert', 'Meu gestor direto conduz a equipe de forma clara, respeitosa e acessível, oferecendo orientação e suporte adequados para o desenvolvimento das atividades de trabalho.'],
            ]],
            ['titulo' => 'Bloco F — NPS institucional', 'questoes' => [
                'nps' => ['nps', 'Em uma escala de 0 a 10, qual a probabilidade de você recomendar a IES a uma pessoa de sua rede de relacionamento?'],
            ]],
            ['titulo' => 'Bloco G — Contribuição aberta', 'questoes' => [
                'aberta' => ['aberta', 'Na sua opinião, qual é a principal melhoria que a IES deveria priorizar para aprimorar a instituição e/ou as condições de trabalho?'],
            ]],
        ],
        'rodape' => 'Sua participação contribui para o aprimoramento contínuo da IES. Obrigado(a) por participar!',
    ],
];

// Áreas amplas (evita identificar pessoas de setores pequenos)
const SETORES = [
    'Secretaria acadêmica / atendimento ao estudante',
    'Financeiro / administrativo',
    'Biblioteca',
    'Laboratórios e clínicas',
    'Tecnologia da informação',
    'Coordenação / direção / apoio pedagógico',
    'Manutenção, limpeza e serviços gerais',
    'Outro',
    'Prefiro não informar',
];

/** Lista plana [codigo => [tipo, texto, numero]] de um questionário. */
function questoes(string $q): array {
    $out = []; $n = 0;
    foreach (QUESTIONARIOS[$q]['blocos'] as $b)
        foreach ($b['questoes'] as $cod => [$tipo, $texto]) $out[$cod] = [$tipo, $texto, ++$n];
    return $out;
}
