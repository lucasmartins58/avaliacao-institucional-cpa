<?php
require __DIR__ . '/../app/admin.php';
exige_admin('docentes');
$f = filtros();
$f['q'] = 'ADD';
$ordem = in_array($_GET['ordem'] ?? '', ['nome', 'media', 'n'], true) ? $_GET['ordem'] : 'nome';

$w = ['1=1']; $p = [];
if ($f['curso']) { $w[] = 'o.curso_id = ?'; $p[] = $f['curso']; }
if ($f['periodo']) { $w[] = 'o.periodo = ?'; $p[] = $f['periodo']; }
$wSql = implode(' AND ', $w);

// alunos que deveriam avaliar cada docente (no recorte) e respostas recebidas
$linhas = q("SELECT d.id, d.nome,
    GROUP_CONCAT(DISTINCT CONCAT(c.nome, ' ', o.periodo, 'º — ', o.componentes) ORDER BY c.nome, o.periodo, o.componentes SEPARATOR '\n') ofertas,
    SUM((SELECT COUNT(*) FROM alunos a WHERE a.curso_id = o.curso_id AND a.periodo = o.periodo)) esperadas,
    (SELECT COUNT(*) FROM respostas r JOIN ofertas o2 ON o2.id = r.oferta_id WHERE r.docente_id = d.id AND " . str_replace('o.', 'o2.', $wSql) . ") n,
    (SELECT AVG(i.valor) FROM respostas r JOIN ofertas o2 ON o2.id = r.oferta_id JOIN respostas_itens i ON i.resposta_id = r.id
       WHERE r.docente_id = d.id AND i.questao LIKE 'q%' AND i.nsa = 0 AND " . str_replace('o.', 'o2.', $wSql) . ") media
    FROM " . itens_add() . " o JOIN docentes d ON d.id = o.docente_id JOIN cursos c ON c.id = o.curso_id
    WHERE $wSql GROUP BY d.id, d.nome", array_merge($p, $p, $p))->fetchAll();

// médias por questão por docente
$porQ = [];
foreach (q("SELECT r.docente_id, i.questao, AVG(i.valor) m FROM respostas r JOIN ofertas o ON o.id = r.oferta_id JOIN respostas_itens i ON i.resposta_id = r.id
            WHERE r.questionario = 'ADD' AND i.questao LIKE 'q%' AND i.nsa = 0 AND $wSql GROUP BY r.docente_id, i.questao", $p) as $r)
    $porQ[$r['docente_id']][$r['questao']] = $r['m'];

usort($linhas, fn($a, $b) => match ($ordem) {
    'media' => [$b['media'] ?? -1, $a['nome']] <=> [$a['media'] ?? -1, $b['nome']],
    'n' => [$b['n'], $a['nome']] <=> [$a['n'], $b['nome']],
    default => strcoll($a['nome'], $b['nome']),
});
$qs = array_filter(questoes('ADD'), fn($x) => $x[0] === 'likert');
$link = fn($o) => url('admin/docentes.php?' . http_build_query(['curso' => $f['curso'], 'periodo' => $f['periodo'], 'ordem' => $o]));

adm_cabecalho('ADD por docente'); ?>
<h1>Avaliação Discente do Docente — por docente</h1>
<form class="filtros" method="get">
  <div class="campo"><label class="rotulo pequeno" for="curso">Curso</label><select id="curso" name="curso" onchange="this.form.submit()"><?= select_cursos($f['curso']) ?></select></div>
  <div class="campo"><label class="rotulo pequeno" for="periodo">Período</label><select id="periodo" name="periodo" onchange="this.form.submit()"><?= select_periodos($f['periodo'], $f['curso']) ?></select></div>
  <input type="hidden" name="ordem" value="<?= h($ordem) ?>">
  <a class="botao secundario pequeno" href="<?= url('admin/exportar.php?tipo=add_docentes&curso=' . $f['curso'] . '&periodo=' . $f['periodo']) ?>"><i class="fa-solid fa-file-csv"></i> Exportar (CSV)</a>
</form>
<section class="painel">
  <p class="sub">Médias de 1 a 5, sem NSA. Passe o mouse nos cabeçalhos Q1–Q4 para ver o enunciado. Clique no nome para ver a distribuição e os comentários.</p>
  <div class="tabela-rolagem"><table class="tab">
    <thead><tr>
      <th><a href="<?= $link('nome') ?>">Docente <?= $ordem === 'nome' ? '▲' : '' ?></a></th><th>Componentes</th>
      <th class="num"><a href="<?= $link('n') ?>">Respostas <?= $ordem === 'n' ? '▼' : '' ?></a></th>
      <?php foreach ($qs as $cod => [, $txt, $num]): ?><th class="num" data-dica="<?= h($txt) ?>">Q<?= $num ?></th><?php endforeach; ?>
      <th class="num"><a href="<?= $link('media') ?>">Média <?= $ordem === 'media' ? '▼' : '' ?></a></th>
    </tr></thead>
    <tbody>
    <?php foreach ($linhas as $r): ?>
      <tr>
        <td><a href="<?= url('admin/resultados.php?q=ADD&docente=' . $r['id'] . '&curso=' . $f['curso'] . '&periodo=' . $f['periodo']) ?>"><b><?= h($r['nome']) ?></b></a></td>
        <td class="pequeno"><?= nl2br(h($r['ofertas'])) ?></td>
        <td class="num" data-dica="<?= n($r['n']) ?> de <?= n($r['esperadas']) ?> alunos possíveis"><?= n($r['n']) ?> <span class="mudo">/ <?= n($r['esperadas']) ?></span></td>
        <?php foreach ($qs as $cod => $_): $m = $porQ[$r['id']][$cod] ?? null; ?><td class="num"><?= $m ? n($m, 2) : '—' ?></td><?php endforeach; ?>
        <td class="num media"><?= $r['media'] ? n($r['media'], 2) : '—' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?php adm_rodape();
