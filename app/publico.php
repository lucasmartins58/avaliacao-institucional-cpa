<?php
/**
 * Resultados públicos: a comissão escolhe o que divulgar.
 * Cada item guarda um retrato (snapshot) dos números — o público só vê o que foi revisado,
 * e os números só mudam quando a comissão clica em "Atualizar números".
 * Nunca há resultado por docente nem comentários abertos na área pública.
 */
require_once __DIR__ . '/graficos.php';

const MIN_PUBLICAR = 5; // menos respostas que isso não pode ser publicado (protege o anonimato)

const TIPOS_PUB = [
    'participacao' => 'Adesão — participação por público',
    'questoes' => 'Resultados por questão (escala 1 a 5)',
    'nps' => 'NPS institucional',
    'nucleo' => 'Núcleo fixo — comparativo entre públicos',
    'texto' => 'Texto livre (ações de melhoria, comunicados)',
];
const PUBLICOS = ['AIG_DISC' => 'Discentes', 'AIG_DOC' => 'Docentes', 'AIG_TA' => 'Técnico-administrativos'];

/** Calcula os números do item. Retorna ['dados' => [...]] ou ['erro' => '...']. */
function pub_snapshot(string $tipo, array $p): array {
    switch ($tipo) {
    case 'participacao':
        $totAl = (int)q('SELECT COUNT(*) FROM alunos')->fetchColumn();
        $linhas = [
            ['Discentes', $totAl, (int)q("SELECT COUNT(DISTINCT sujeito) FROM participacoes WHERE questionario IN ('ADD','AIG_DISC')")->fetchColumn()],
            ['Docentes', (int)q('SELECT COUNT(*) FROM docentes WHERE acesso = 1 AND email IS NOT NULL')->fetchColumn(), (int)q("SELECT COUNT(*) FROM participacoes WHERE questionario = 'AIG_DOC'")->fetchColumn()],
            ['Técnico-administrativos', (int)q('SELECT COUNT(DISTINCT cpf) FROM colaboradores')->fetchColumn(), (int)q("SELECT COUNT(*) FROM participacoes WHERE questionario = 'AIG_TA'")->fetchColumn()],
        ];
        $add = [(int)q('SELECT COUNT(*) FROM alunos a JOIN ' . itens_add() . ' o ON o.curso_id = a.curso_id AND o.periodo = a.periodo')->fetchColumn(),
                (int)q("SELECT COUNT(*) FROM participacoes WHERE questionario = 'ADD' AND situacao = 'respondida'")->fetchColumn()];
        return ['dados' => ['linhas' => $linhas, 'add' => $add]];

    case 'questoes':
        $q = $p['q'] ?? '';
        if (!isset(QUESTIONARIOS[$q])) return ['erro' => 'Escolha o instrumento.'];
        $f = ['q' => $q, 'curso' => (int)($p['curso'] ?? 0), 'periodo' => 0, 'docente' => 0];
        [$w, $par] = where_respostas($f);
        $n = (int)q("SELECT COUNT(*) FROM respostas r WHERE $w", $par)->fetchColumn();
        if ($n < MIN_PUBLICAR) return ['erro' => "Só há $n resposta(s) neste recorte. O mínimo para publicar é " . MIN_PUBLICAR . '.'];
        $dist = distribuicao($f);
        $quest = questoes($q);
        $blocos = [];
        foreach (QUESTIONARIOS[$q]['blocos'] as $b) {
            $itens = [];
            foreach ($b['questoes'] as $cod => [$t, $txt]) if ($t === 'likert') {
                $d = $dist[$cod] ?? ['dist' => [], 'nsa' => 0, 'n' => 0, 'media' => null];
                $itens[] = ['num' => $quest[$cod][2], 'texto' => $txt, 'dist' => $d['dist'], 'nsa' => $d['nsa'], 'n' => $d['n'], 'media' => $d['media']];
            }
            if ($itens) $blocos[] = ['titulo' => $b['titulo'], 'itens' => $itens];
        }
        return ['dados' => ['n' => $n, 'blocos' => $blocos]];

    case 'nps':
        $q = $p['q'] ?? '';
        $cod = $p['cod'] ?? 'nps';
        if ((questoes($q)[$cod][0] ?? '') !== 'nps') return ['erro' => 'Este instrumento não tem essa questão de NPS.'];
        $d = distribuicao(['q' => $q, 'curso' => 0, 'periodo' => 0, 'docente' => 0]);
        $np = nps($d[$cod]['dist'] ?? []);
        if ($np['n'] < MIN_PUBLICAR) return ['erro' => "Só há {$np['n']} resposta(s). O mínimo para publicar é " . MIN_PUBLICAR . '.'];
        return ['dados' => $np + ['dist' => $d[$cod]['dist']]];

    case 'nucleo':
        $m = [];
        foreach (q("SELECT r.questionario, i.questao, AVG(i.valor) m, COUNT(i.valor) n FROM respostas r JOIN respostas_itens i ON i.resposta_id = r.id
                    WHERE r.questionario IN ('AIG_DISC','AIG_DOC','AIG_TA') AND i.questao IN ('q1','q2','q3','q4','q5') AND i.nsa = 0
                    GROUP BY r.questionario, i.questao") as $r)
            if ($r['n'] >= MIN_PUBLICAR) $m[$r['questao']][$r['questionario']] = round((float)$r['m'], 2);
        if (!$m) return ['erro' => 'Ainda não há respostas suficientes no Núcleo fixo.'];
        $linhas = [];
        foreach (QUESTIONARIOS['AIG_DISC']['blocos'][0]['questoes'] as $cod => [, $txt]) $linhas[] = ['num' => (int)substr($cod, 1), 'texto' => $txt, 'medias' => $m[$cod] ?? []];
        return ['dados' => ['linhas' => $linhas]];

    case 'texto':
        return ['dados' => []];
    }
    return ['erro' => 'Tipo desconhecido.'];
}

/** HTML de um item publicado (usado na página pública e na pré-visualização da comissão). */
function pub_render(array $it): string {
    $d = json_decode((string)$it['dados'], true) ?: [];
    $p = json_decode((string)$it['params'], true) ?: [];
    ob_start(); ?>
<article class="painel pub">
  <h2><?= h($it['titulo']) ?></h2>
  <?php if (trim((string)$it['texto']) !== ''): ?><div class="pub-texto"><?= nl2br(h($it['texto'])) ?></div><?php endif; ?>

  <?php if ($it['tipo'] === 'participacao'): ?>
    <div class="kpis" style="margin-top:12px">
      <?php foreach ($d['linhas'] as [$rot, $tot, $feitos]): ?>
      <div class="kpi"><div class="rot"><?= h($rot) ?></div><div class="val"><?= pct($feitos, $tot) ?></div>
        <div class="det"><b><?= n($feitos) ?></b> de <?= n($tot) ?> participaram</div>
        <div class="progresso"><i style="width:<?= $tot ? round(min(100, 100 * $feitos / $tot), 1) : 0 ?>%"></i></div></div>
      <?php endforeach; ?>
      <div class="kpi"><div class="rot">Avaliações de docentes (ADD)</div><div class="val"><?= n($d['add'][1]) ?></div><div class="det">avaliações respondidas pelos estudantes</div></div>
    </div>

  <?php elseif ($it['tipo'] === 'questoes'): ?>
    <p class="sub"><?= h(QUESTIONARIOS[$p['q']]['titulo'] ?? '') ?><?= !empty($p['curso_nome']) ? ' · ' . h($p['curso_nome']) : '' ?> · <?= n($d['n']) ?> respostas · médias de 1 a 5, sem “não sei avaliar”.</p>
    <?= legenda_likert() ?>
    <div class="tabela-rolagem"><table class="tab">
      <thead><tr><th style="width:50%">Questão</th><th>Distribuição</th><th class="num">Média</th></tr></thead>
      <tbody><?php foreach ($d['blocos'] as $b): ?>
        <?php if (count($d['blocos']) > 1): ?><tr><th colspan="3" style="background:#fff;color:var(--azul);text-transform:none;font-size:.9rem;letter-spacing:0"><?= h($b['titulo']) ?></th></tr><?php endif; ?>
        <?php foreach ($b['itens'] as $q): ?>
        <tr><td><b><?= $q['num'] ?>.</b> <?= h($q['texto']) ?></td><td><?= barra_likert(['dist' => array_combine(array_map('intval', array_keys($q['dist'])), $q['dist']) ?: [], 'n' => $q['n']]) ?></td>
          <td class="num media"><?= $q['media'] ? n($q['media'], 2) : '—' ?></td></tr>
        <?php endforeach; ?>
      <?php endforeach; ?></tbody>
    </table></div>

  <?php elseif ($it['tipo'] === 'nps'): ?>
    <p class="sub"><?= h(QUESTIONARIOS[$p['q']]['titulo'] ?? '') ?> · <?= n($d['n']) ?> respostas · “<?= ($p['cod'] ?? 'nps') === 'nps_curso' ? 'Qual a probabilidade de recomendar seu curso?' : 'Qual a probabilidade de recomendar a IES?' ?>” (0 a 10)</p>
    <div style="display:flex;gap:24px;align-items:center;flex-wrap:wrap">
      <div><div class="kpi" style="min-width:160px"><div class="rot">NPS</div><div class="val"><?= ($d['score'] > 0 ? '+' : '') . $d['score'] ?></div><div class="det">de −100 a +100</div></div></div>
      <div style="flex:1;min-width:240px">
        <div class="nps-barra" style="height:22px">
          <?php foreach ([['det', '#b0122c', 'Detratores (0–6)'], ['neu', '#b4b3ad', 'Neutros (7–8)'], ['pro', '#333674', 'Promotores (9–10)']] as [$k, $cor, $rot]) if ($d[$k]) echo '<i style="width:' . round(100 * $d[$k] / $d['n'], 2) . '%;background:' . $cor . '" data-dica="' . $rot . ': ' . pct($d[$k], $d['n'], 1) . '"></i>'; ?>
        </div>
        <div class="legenda"><span><i style="background:#b0122c"></i>Detratores <?= pct($d['det'], $d['n']) ?></span><span><i style="background:#b4b3ad"></i>Neutros <?= pct($d['neu'], $d['n']) ?></span><span><i style="background:#333674"></i>Promotores <?= pct($d['pro'], $d['n']) ?></span></div>
      </div>
    </div>

  <?php elseif ($it['tipo'] === 'nucleo'): ?>
    <p class="sub">Médias de 1 a 5 das questões comuns aos três públicos.</p>
    <div class="tabela-rolagem"><table class="tab">
      <thead><tr><th style="width:52%">Questão</th><?php foreach (PUBLICOS as $rot): ?><th class="num"><?= $rot ?></th><?php endforeach; ?></tr></thead>
      <tbody><?php foreach ($d['linhas'] as $l): ?><tr><td><b><?= $l['num'] ?>.</b> <?= h($l['texto']) ?></td>
        <?php foreach (PUBLICOS as $k => $_): ?><td class="num media"><?= isset($l['medias'][$k]) ? n($l['medias'][$k], 2) : '—' ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
    </table></div>
  <?php endif; ?>
  <p class="pequeno mudo" style="margin:10px 0 0">Atualizado em <?= h(data_br($it['atualizado_em'], true)) ?></p>
</article>
<?php return ob_get_clean();
}

/** Script da dica ao passar o mouse (data-dica) — usado na página pública. */
function script_dica(): string {
    return <<<'H'
<div id="dica" role="tooltip" style="position:fixed;z-index:50;pointer-events:none;background:#0f172a;color:#fff;font-size:.82rem;padding:6px 10px;border-radius:8px;display:none;max-width:280px"></div>
<script>
(function () { var d = document.getElementById('dica');
  function m(e) { var t = e.target.closest && e.target.closest('[data-dica]'); if (!t) { d.style.display = 'none'; return; }
    d.textContent = t.getAttribute('data-dica'); d.style.display = 'block';
    var x = (e.touches ? e.touches[0].clientX : e.clientX) + 14, y = (e.touches ? e.touches[0].clientY : e.clientY) + 14;
    d.style.left = Math.min(x, innerWidth - d.offsetWidth - 8) + 'px'; d.style.top = Math.min(y, innerHeight - d.offsetHeight - 8) + 'px'; }
  document.addEventListener('mousemove', m); document.addEventListener('touchstart', m, { passive: true }); })();
</script>
H;
}
