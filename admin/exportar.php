<?php
require __DIR__ . '/../app/admin.php';
$tipo = $_GET['tipo'] ?? '';
exige_admin(['relatorio' => 'resultados', 'respostas' => 'resultados', 'add_docentes' => 'docentes', 'resumo' => 'painel'][$tipo] ?? 'painel');
$f = filtros();
$sem = str_replace('/', '-', $CFG['semestre']);

const ABA_RELATORIO = ['ADD' => 'ADD - Professores', 'AIG_DISC' => 'AIG Discente', 'AIG_DOC' => 'AIG Docente', 'AIG_TA' => 'AIG Técnico-administrativo'];

/** Uma aba do relatório: uma linha por resposta (anônima), uma coluna por questão. */
function aba_relatorio(string $qid, bool $comDocente): array {
    $quest = questoes($qid);
    $cab = ['Nº']; $larg = [6]; $quebra = [];
    if (in_array($qid, ['ADD', 'AIG_DISC'], true)) { array_push($cab, 'Curso', 'Período'); array_push($larg, 16, 9); }
    if ($qid === 'ADD' && $comDocente) { array_push($cab, 'Professor(a) avaliado(a)', 'Componente curricular'); array_push($larg, 32, 38); }
    if ($qid === 'AIG_DOC') { $cab[] = 'Cursos em que atua'; $larg[] = 34; }
    if ($qid === 'AIG_TA') { $cab[] = 'Setor'; $larg[] = 40; }
    $likert = array_keys(array_filter($quest, fn($x) => $x[0] === 'likert'));
    foreach ($quest as $cod => [$t, , $num]) {
        if ($t === 'likert') { $cab[] = 'Q' . $num; $larg[] = 7; }
        elseif ($t === 'nps') {
            $sobre = $cod === 'nps_curso' ? 'curso' : 'instituição';
            array_push($cab, "Q$num NPS $sobre (0 a 10)", "Q$num Perfil NPS $sobre"); array_push($larg, 13, 14);
        } else { $quebra[] = count($cab); $cab[] = "Q$num Contribuição aberta"; $larg[] = 70; }
        if ($cod === end($likert)) { $cab[] = 'Média (1 a 5)'; $larg[] = 10; }
    }
    $itens = [];
    foreach (q('SELECT i.* FROM respostas_itens i JOIN respostas r ON r.id = i.resposta_id WHERE r.questionario = ?', [$qid]) as $i)
        $itens[$i['resposta_id']][$i['questao']] = $i;
    $rs = q("SELECT r.id, c.nome curso, r.periodo, d.nome docente, o.componente, r.extra FROM respostas r
             LEFT JOIN cursos c ON c.id = r.curso_id LEFT JOIN docentes d ON d.id = r.docente_id LEFT JOIN ofertas o ON o.id = r.oferta_id
             WHERE r.questionario = ? ORDER BY c.nome, r.periodo, d.nome, o.componente, r.id", [$qid])->fetchAll();
    $linhas = []; $n = 0;
    foreach ($rs as $r) {
        $l = [++$n];
        if (in_array($qid, ['ADD', 'AIG_DISC'], true)) array_push($l, $r['curso'], $r['periodo'] === null ? null : (int)$r['periodo']);
        if ($qid === 'ADD' && $comDocente) array_push($l, $r['docente'], $r['componente']);
        if (in_array($qid, ['AIG_DOC', 'AIG_TA'], true)) $l[] = $r['extra'];
        $notas = [];
        foreach ($quest as $cod => [$t]) {
            $i = $itens[$r['id']][$cod] ?? null;
            if ($t === 'aberta') $l[] = trim((string)($i['texto'] ?? ''));
            elseif ($t === 'nps') {
                $v = $i && $i['valor'] !== null ? (int)$i['valor'] : null;
                array_push($l, $v, $v === null ? null : ($v >= 9 ? 'Promotor' : ($v >= 7 ? 'Neutro' : 'Detrator')));
            } else {
                $v = !$i ? null : ($i['nsa'] ? 'NSA' : ($i['valor'] === null ? null : (int)$i['valor']));
                if (is_int($v)) $notas[] = $v;
                $l[] = $v;
            }
            if ($cod === end($likert)) $l[] = $notas ? round(array_sum($notas) / count($notas), 2) : null;
        }
        $linhas[] = $l;
    }
    return ['nome' => ABA_RELATORIO[$qid], 'cab' => $cab, 'linhas' => $linhas, 'larguras' => $larg, 'quebra' => $quebra];
}

/** Aba com quantos professores responderam a AIG Docente e quantos faltam, por curso (só números). */
function aba_adesao_docentes(): array {
    $a = adesao_docentes(); $l = [];
    foreach ($a['cursos'] as $c => [$t, $ok])
        $l[] = $t < MIN_GRUPO ? [$c, $t, 'oculto (menos de ' . MIN_GRUPO . ')', null, null] : [$c, $t, $ok, $t - $ok, round(100 * $ok / $t, 1)];
    [$t, $ok] = $a['total'];
    $l[] = ['TOTAL GERAL (cada professor uma vez)', $t, $ok, $t - $ok, $t ? round(100 * $ok / $t, 1) : null];
    return ['nome' => 'Adesão docente por curso', 'cab' => ['Curso', 'Professores', 'Responderam', 'Faltam', '% que respondeu'], 'linhas' => $l, 'larguras' => [40, 12, 13, 10, 15]];
}

switch ($tipo) {
case 'relatorio':
    require __DIR__ . '/../app/planilha.php';
    $comDocente = pode('docentes'); // nomes de professores só para quem tem acesso à ADD por docente
    $abas = [];
    foreach (array_keys(ABA_RELATORIO) as $qid) {
        $abas[] = aba_relatorio($qid, $comDocente);
        if ($qid === 'AIG_DOC') $abas[] = aba_adesao_docentes();
    }
    $leia = [
        ['Relatório da Avaliação Institucional ' . $CFG['semestre'] . ' — CPA IES'],
        ['Gerado em ' . date('d/m/Y \à\s H:i') . ' por ' . admin()['nome'] . '. Coleta: ' . data_br(cfg('inicio')) . ' a ' . data_br(cfg('fim')) . '.'],
        [''],
        ['Abas: uma por avaliação (' . implode(', ', ABA_RELATORIO) . '), mais a aba "Questões", com o enunciado de cada código Q1, Q2...'],
        ['Cada linha é UMA resposta, anônima: não há nome, matrícula, e-mail nem CPF de quem respondeu.'],
        ['Para filtrar: clique na setinha do cabeçalho da coluna (Curso, Período, Professor(a), Setor, NPS...). Dá para combinar filtros de várias colunas.'],
        ['Na AIG Docente, "Cursos em que atua" pode ter vários cursos: use Filtros de Texto → Contém (ex.: Medicina).'],
        ['Adesão docente por curso: quantos professores responderam a AIG Docente e quantos faltam em cada curso (pelos horários). Quem dá aula em mais de um curso conta em cada um; o total geral conta cada professor uma vez.'],
        ['Escala das questões: ' . implode(' · ', array_map(fn($k, $v) => "$k = $v", array_keys(ESCALA_LIKERT), ESCALA_LIKERT)) . ' · NSA = não se aplica (fica fora da média).'],
        ['Média (1 a 5): média das questões de escala daquela resposta, sem NSA.'],
        ['NPS (0 a 10): Promotor = 9 ou 10 · Neutro = 7 ou 8 · Detrator = 0 a 6. NPS = % de promotores − % de detratores.'],
        $comDocente ? ['ADD - Professores: cada linha é a avaliação de um professor em um componente/turma.']
                    : ['ADD - Professores: sem as colunas de professor e componente (seu acesso não inclui “ADD por docente”).'],
        [''],
        ['Respostas por avaliação:'],
    ];
    foreach ($abas as $a) $leia[] = ['   ' . $a['nome'] . ': ' . count($a['linhas'])];
    $qs = [];
    foreach (ABA_RELATORIO as $qid => $aba) {
        $num = 0;
        foreach (QUESTIONARIOS[$qid]['blocos'] as $b)
            foreach ($b['questoes'] as [$t, $texto]) $qs[] = [$aba, 'Q' . ++$num, $b['titulo'], ['likert' => 'Escala 1 a 5', 'nps' => 'NPS 0 a 10', 'aberta' => 'Texto livre'][$t] ?? $t, $texto];
    }
    xlsx_saida("CPA_{$sem}_relatorio.xlsx", array_merge(
        [['nome' => 'Leia-me', 'cab' => ['Como usar esta planilha'], 'linhas' => $leia, 'larguras' => [130], 'filtro' => false]],
        $abas,
        [['nome' => 'Questões', 'cab' => ['Avaliação', 'Código', 'Bloco', 'Tipo', 'Enunciado'], 'linhas' => $qs, 'larguras' => [26, 8, 44, 13, 110], 'quebra' => [4]]]
    ));

case 'respostas':
    $quest = questoes($f['q']);
    $cab = ['resposta', 'curso', 'periodo', 'docente', 'componente', in_array($f['q'], ['AIG_DOC'], true) ? 'cursos_atuacao' : ($f['q'] === 'AIG_TA' ? 'setor' : 'extra')];
    foreach ($quest as $cod => [$t, $txt, $num]) $cab[] = $cod === 'aberta' ? 'contribuicao_aberta' : ($t === 'nps' ? $cod : 'Q' . $num);
    $rs = q("SELECT r.id, c.nome curso, r.periodo, d.nome docente, o.componente, r.extra FROM respostas r
             LEFT JOIN cursos c ON c.id = r.curso_id LEFT JOIN docentes d ON d.id = r.docente_id LEFT JOIN ofertas o ON o.id = r.oferta_id
             WHERE r.questionario = ? ORDER BY c.nome, r.periodo, d.nome, r.id", [$f['q']])->fetchAll();
    $itens = [];
    foreach (q('SELECT i.* FROM respostas_itens i JOIN respostas r ON r.id = i.resposta_id WHERE r.questionario = ?', [$f['q']]) as $i)
        $itens[$i['resposta_id']][$i['questao']] = $i['texto'] ?? ($i['nsa'] ? 'NSA' : $i['valor']);
    $n = 0;
    $linhas = (function () use ($rs, $itens, $quest, &$n) {
        foreach ($rs as $r) {
            $l = [++$n, $r['curso'], $r['periodo'], $r['docente'], $r['componente'], $r['extra']];
            foreach ($quest as $cod => $_) $l[] = $itens[$r['id']][$cod] ?? '';
            yield $l;
        }
    })();
    csv_saida("cpa_{$sem}_{$f['q']}_respostas.csv", $cab, $linhas);

case 'add_docentes':
    $w = ["r.questionario = 'ADD'"]; $p = [];
    if ($f['curso']) { $w[] = 'r.curso_id = ?'; $p[] = $f['curso']; }
    if ($f['periodo']) { $w[] = 'r.periodo = ?'; $p[] = $f['periodo']; }
    $qs = array_filter(questoes('ADD'), fn($x) => $x[0] === 'likert');
    $sel = '';
    foreach ($qs as $cod => $_) $sel .= ", ROUND(AVG(CASE WHEN i.questao = '$cod' AND i.nsa = 0 THEN i.valor END), 2) $cod";
    $rows = q("SELECT d.nome, c.nome curso, r.periodo, o.componente, COUNT(DISTINCT r.id) n $sel,
               ROUND(AVG(CASE WHEN i.questao LIKE 'q%' AND i.nsa = 0 THEN i.valor END), 2) media
               FROM respostas r JOIN docentes d ON d.id = r.docente_id JOIN cursos c ON c.id = r.curso_id JOIN ofertas o ON o.id = r.oferta_id
               JOIN respostas_itens i ON i.resposta_id = r.id WHERE " . implode(' AND ', $w) . "
               GROUP BY d.nome, c.nome, r.periodo, o.componente ORDER BY d.nome, c.nome, r.periodo", $p)->fetchAll(PDO::FETCH_NUM);
    $cab = ['docente', 'curso', 'periodo', 'componente', 'respostas'];
    foreach ($qs as $cod => [, , $num]) $cab[] = 'Q' . $num;
    $cab[] = 'media_geral';
    csv_saida("cpa_{$sem}_ADD_por_docente.csv", $cab, array_map(fn($r) => array_map(fn($v) => is_numeric($v) && str_contains((string)$v, '.') ? str_replace('.', ',', $v) : $v, $r), $rows));

// LGPD: não há exportação de quem respondeu ou de quem falta responder.
case 'resumo':
    $rows = [];
    $totAl = (int)q('SELECT COUNT(*) FROM alunos')->fetchColumn();
    foreach ([['AIG_DISC', $totAl], ['AIG_DOC', (int)q('SELECT COUNT(*) FROM docentes WHERE acesso = 1 AND email IS NOT NULL')->fetchColumn()],
              ['AIG_TA', (int)q('SELECT COUNT(DISTINCT cpf) FROM colaboradores')->fetchColumn()]] as [$qq, $tot]) {
        $feitas = (int)q('SELECT COUNT(*) FROM participacoes WHERE questionario = ?', [$qq])->fetchColumn();
        $d = distribuicao(['q' => $qq, 'curso' => 0, 'periodo' => 0, 'docente' => 0]);
        $np = nps($d['nps']['dist'] ?? []);
        $rows[] = [QUESTIONARIOS[$qq]['titulo'], $tot, $feitas, $tot ? str_replace('.', ',', round(100 * $feitas / $tot, 1)) : '', $np['score'] ?? ''];
    }
    $esp = (int)q('SELECT COUNT(*) FROM alunos a JOIN ' . itens_add() . ' o ON o.curso_id = a.curso_id AND o.periodo = a.periodo')->fetchColumn();
    $add = (int)q("SELECT COUNT(*) FROM participacoes WHERE questionario = 'ADD'")->fetchColumn();
    array_unshift($rows, [QUESTIONARIOS['ADD']['titulo'], $esp, $add, $esp ? str_replace('.', ',', round(100 * $add / $esp, 1)) : '', '']);
    csv_saida("cpa_{$sem}_resumo_participacao.csv", ['instrumento', 'esperadas', 'realizadas', 'percentual', 'nps'], $rows);

default:
    http_response_code(404);
    echo 'Exportação desconhecida.';
}
