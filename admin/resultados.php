<?php
require __DIR__ . '/../app/admin.php';
exige_admin('resultados');
$f = filtros();
if (!pode('docentes')) $f['docente'] = 0;
$Q = QUESTIONARIOS[$f['q']];
$quest = questoes($f['q']);
$dist = distribuicao($f);
[$w, $p] = where_respostas($f);
$nResp = (int)q("SELECT COUNT(*) FROM respostas r WHERE $w", $p)->fetchColumn();
$porCursoAplica = in_array($f['q'], ['ADD', 'AIG_DISC'], true);

// comparativo por curso (ADD / AIG discente) ou por área de atuação (docente/técnico)
$comp = [];
if ($nResp) {
    $grupo = $porCursoAplica ? 'c.nome' : 'r.extra';
    $join = $porCursoAplica ? 'JOIN cursos c ON c.id = r.curso_id' : '';
    foreach (q("SELECT $grupo g, COUNT(DISTINCT r.id) n,
                AVG(CASE WHEN i.questao LIKE 'q%' AND i.nsa = 0 THEN i.valor END) media,
                SUM(i.questao = 'nps' AND i.valor >= 9) pro, SUM(i.questao = 'nps' AND i.valor <= 6) det, SUM(i.questao = 'nps') tn
                FROM respostas r $join JOIN respostas_itens i ON i.resposta_id = r.id WHERE $w GROUP BY g ORDER BY g", $p) as $r) $comp[] = $r;
}

adm_cabecalho('Resultados'); ?>
<h1>Resultados por questão</h1>
<form class="filtros" method="get">
  <div class="campo"><label class="rotulo pequeno" for="q">Instrumento</label>
    <select id="q" name="q" onchange="this.form.submit()">
      <?php foreach (QUESTIONARIOS as $k => $qq): ?><option value="<?= $k ?>" <?= $k === $f['q'] ? 'selected' : '' ?>><?= h($qq['titulo']) ?></option><?php endforeach; ?>
    </select></div>
  <?php if ($porCursoAplica): ?>
  <div class="campo"><label class="rotulo pequeno" for="curso">Curso</label><select id="curso" name="curso" onchange="this.form.submit()"><?= select_cursos($f['curso']) ?></select></div>
  <div class="campo"><label class="rotulo pequeno" for="periodo">Período</label><select id="periodo" name="periodo" onchange="this.form.submit()"><?= select_periodos($f['periodo'], $f['curso']) ?></select></div>
  <?php endif; ?>
  <?php if ($f['q'] === 'ADD' && $f['docente']): ?><input type="hidden" name="docente" value="<?= $f['docente'] ?>">
    <span class="aviso aviso-info pequeno" style="margin:0">Docente: <b><?= h(q('SELECT nome FROM docentes WHERE id = ?', [$f['docente']])->fetchColumn()) ?></b> · <a href="<?= url('admin/resultados.php?q=ADD&curso=' . $f['curso'] . '&periodo=' . $f['periodo']) ?>">remover</a></span><?php endif; ?>
  <a class="botao secundario pequeno" href="<?= url('admin/exportar.php?tipo=relatorio') ?>" data-dica="Planilha Excel com uma aba por avaliação e filtros por curso, período, professor, setor..."><i class="fa-solid fa-file-excel"></i> Relatório (Excel)</a>
</form>

<div class="kpis">
  <div class="kpi"><div class="rot">Respostas</div><div class="val"><?= n($nResp) ?></div><div class="det"><?= h($Q['titulo']) ?></div></div>
  <?php
  $medias = array_filter(array_column(array_intersect_key($dist, array_filter($quest, fn($x) => $x[0] === 'likert')), 'media'), fn($x) => $x !== null);
  $mg = $medias ? array_sum($medias) / count($medias) : null; ?>
  <div class="kpi"><div class="rot">Média geral (1 a 5)</div><div class="val"><?= $mg ? n($mg, 2) : '—' ?></div><div class="det">média das questões, sem NSA</div></div>
  <?php foreach (array_keys(array_filter($quest, fn($x) => $x[0] === 'nps')) as $codNps): $np = nps($dist[$codNps]['dist'] ?? []); ?>
  <div class="kpi"><div class="rot"><?= $codNps === 'nps_curso' ? 'NPS do curso' : 'NPS institucional' ?></div><div class="val"><?= $np['score'] === null ? '—' : ($np['score'] > 0 ? '+' : '') . $np['score'] ?></div>
    <div class="nps-barra" role="img" aria-label="Promotores, neutros e detratores">
      <?php if ($np['n']) foreach ([['det', '#b0122c', 'Detratores (0–6)'], ['neu', '#b4b3ad', 'Neutros (7–8)'], ['pro', '#333674', 'Promotores (9–10)']] as [$k, $cor, $rot]) if ($np[$k]) echo '<i style="width:' . round(100 * $np[$k] / $np['n'], 2) . '%;background:' . $cor . '" data-dica="' . $rot . ': ' . $np[$k] . ' (' . pct($np[$k], $np['n'], 1) . ')"></i>'; ?>
    </div>
    <div class="det"><?= pct($np['pro'], $np['n']) ?> promotores · <?= pct($np['neu'], $np['n']) ?> neutros · <?= pct($np['det'], $np['n']) ?> detratores</div></div>
  <?php endforeach; ?>
</div>

<?php if ($f['q'] === 'AIG_DOC') echo tabela_adesao_docentes(); ?>

<?php if ($f['q'] !== 'ADD'):
    // Bloco A — Núcleo fixo é comum aos três públicos: compara as médias lado a lado
    $publicos = ['AIG_DISC' => 'Discentes', 'AIG_DOC' => 'Docentes', 'AIG_TA' => 'Técnico-administrativos'];
    $nf = [];
    foreach (q("SELECT r.questionario, i.questao, AVG(i.valor) m, COUNT(i.valor) n FROM respostas r JOIN respostas_itens i ON i.resposta_id = r.id
                WHERE r.questionario IN ('AIG_DISC','AIG_DOC','AIG_TA') AND i.questao IN ('q1','q2','q3','q4','q5') AND i.nsa = 0
                GROUP BY r.questionario, i.questao") as $r) $nf[$r['questao']][$r['questionario']] = $r; ?>
<section class="painel">
  <h2>Bloco A — Núcleo fixo: comparativo entre públicos</h2>
  <p class="sub">Médias de 1 a 5 (sem NSA) das questões comuns a todos os instrumentos. Não depende dos filtros acima.</p>
  <div class="tabela-rolagem"><table class="tab">
    <thead><tr><th style="width:52%">Questão (texto do instrumento discente)</th><?php foreach ($publicos as $rot): ?><th class="num"><?= $rot ?></th><?php endforeach; ?></tr></thead>
    <tbody><?php foreach (QUESTIONARIOS['AIG_DISC']['blocos'][0]['questoes'] as $cod => [, $txt]): ?>
      <tr><td><b><?= substr($cod, 1) ?>.</b> <?= h($txt) ?></td>
      <?php foreach ($publicos as $qq => $_): $c = $nf[$cod][$qq] ?? null; ?><td class="num media" data-dica="n = <?= (int)($c['n'] ?? 0) ?>"><?= $c ? n($c['m'], 2) : '—' ?></td><?php endforeach; ?></tr>
    <?php endforeach; ?></tbody>
  </table></div>
</section>
<?php endif; ?>

<?php if (!$nResp): ?>
  <div class="painel"><p class="mudo">Ainda não há respostas para este filtro.</p></div>
<?php else: ?>
<section class="painel">
  <h2><?= h($Q['titulo']) ?></h2>
  <?= legenda_likert() ?>
  <div class="tabela-rolagem"><table class="tab">
    <thead><tr><th style="width:44%">Questão</th><th>Distribuição</th><th class="num">Média</th><th class="num">n</th><th class="num">NSA</th></tr></thead>
    <tbody>
    <?php foreach ($Q['blocos'] as $b):
        $temLikert = array_filter($b['questoes'], fn($x) => $x[0] === 'likert');
        if (!$temLikert) continue; ?>
      <tr><th colspan="5" style="background:#fff;color:var(--azul);text-transform:none;font-size:.9rem;letter-spacing:0"><?= h($b['titulo']) ?></th></tr>
      <?php foreach ($temLikert as $cod => [, $texto]): $d = $dist[$cod] ?? ['dist' => [], 'nsa' => 0, 'n' => 0, 'media' => null]; ?>
      <tr>
        <td><b><?= $quest[$cod][2] ?>.</b> <?= h($texto) ?></td>
        <td><?= barra_likert($d) ?></td>
        <td class="num media"><?= $d['media'] ? n($d['media'], 2) : '—' ?></td>
        <td class="num"><?= n($d['n']) ?></td>
        <td class="num" data-dica="<?= n($d['nsa']) ?> marcaram NSA"><?= pct($d['nsa'], $d['n'] + $d['nsa']) ?></td>
      </tr>
      <?php endforeach; ?>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>

<?php foreach (array_keys(array_filter($quest, fn($x) => $x[0] === 'nps')) as $codNps): if (!($dist[$codNps]['n'] ?? 0)) continue; $nd = $dist[$codNps]['dist']; $mx = max($nd); ?>
<section class="painel">
  <h2><?= $codNps === 'nps_curso' ? 'NPS do curso' : 'NPS institucional' ?> — distribuição das notas</h2>
  <p class="sub"><?= h($quest[$codNps][1]) ?></p>
  <div style="display:grid;grid-template-columns:repeat(11,1fr);gap:4px;align-items:end;height:160px">
    <?php for ($i = 0; $i <= 10; $i++): $v = $nd[$i] ?? 0; $cor = $i <= 6 ? '#b0122c' : ($i <= 8 ? '#b4b3ad' : '#333674'); ?>
      <div style="display:flex;flex-direction:column;justify-content:flex-end;height:100%" data-dica="Nota <?= $i ?>: <?= $v ?> (<?= pct($v, $dist[$codNps]['n'], 1) ?>)">
        <span class="pequeno mudo" style="text-align:center"><?= $v ?: '' ?></span>
        <div style="height:<?= $mx ? round(120 * $v / $mx) : 0 ?>px;background:<?= $cor ?>;border-radius:4px 4px 0 0;min-height:<?= $v ? 2 : 0 ?>px"></div>
      </div>
    <?php endfor; ?>
  </div>
  <div style="display:grid;grid-template-columns:repeat(11,1fr);gap:4px;text-align:center;border-top:1px solid var(--linha);padding-top:4px" class="pequeno mudo">
    <?php for ($i = 0; $i <= 10; $i++) echo "<span>$i</span>"; ?>
  </div>
  <div class="legenda" style="margin-top:10px"><span><i style="background:#b0122c"></i>Detratores (0–6)</span><span><i style="background:#b4b3ad"></i>Neutros (7–8)</span><span><i style="background:#333674"></i>Promotores (9–10)</span></div>
</section>
<?php endforeach; ?>

<?php if ($comp): ?>
<section class="painel">
  <h2>Comparativo por <?= $porCursoAplica ? 'curso' : ($f['q'] === 'AIG_DOC' ? 'curso(s) de atuação informado(s)' : 'setor') ?></h2>
  <div class="tabela-rolagem"><table class="tab">
    <thead><tr><th><?= $porCursoAplica ? 'Curso' : 'Grupo' ?></th><th class="num">Respostas</th><th class="num">Média geral</th><?= isset($quest['nps']) ? '<th class="num">NPS</th>' : '' ?></tr></thead>
    <tbody><?php foreach ($comp as $r): ?>
      <tr><td><?= h($r['g'] ?? 'Não informado') ?></td><td class="num"><?= n($r['n']) ?></td><td class="num media"><?= $r['media'] ? n($r['media'], 2) : '—' ?></td>
      <?= isset($quest['nps']) ? '<td class="num">' . ($r['tn'] ? (($s = round(100 * ($r['pro'] - $r['det']) / $r['tn'])) > 0 ? '+' : '') . $s : '—') . '</td>' : '' ?></tr>
    <?php endforeach; ?></tbody>
  </table></div>
</section>
<?php endif; ?>
<?php endif;
adm_rodape();
