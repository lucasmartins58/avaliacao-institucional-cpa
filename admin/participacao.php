<?php
require __DIR__ . '/../app/admin.php';
exige_admin('participacao');
$curso = (int)($_GET['curso'] ?? 0);
const MIN_TURMA = 5; // turmas menores: números ocultos para não permitir identificar quem respondeu (LGPD)

// Totais de alunos e de avaliações esperadas por curso/período (cadastro)
$w = $curso ? 'WHERE a.curso_id = ' . $curso : '';
$base = q("SELECT a.curso_id, c.nome curso, a.periodo, COUNT(*) alunos,
    COUNT(*) * (SELECT COUNT(*) FROM " . itens_add() . " o WHERE o.curso_id = a.curso_id AND o.periodo = a.periodo) adde
    FROM alunos a JOIN cursos c ON c.id = a.curso_id $w GROUP BY a.curso_id, a.periodo ORDER BY c.nome, a.periodo")->fetchAll();
// Só os períodos que o curso tem (Cadastros → Cursos e períodos); alunos fora deles ficam num aviso
$fora = array_filter($base, fn($b) => !in_array((int)$b['periodo'], periodos_de((int)$b['curso_id']), true));
$base = array_diff_key($base, $fora);

// Participação agregada por curso/período (a tabela guarda só códigos pseudônimos, nunca a identidade)
$part = [];
foreach (q("SELECT x.curso_id, x.periodo, COUNT(*) part, SUM(x.aig) aig, SUM(x.nadd) addf,
            SUM(x.aig = 1 AND x.nadd >= COALESCE(o.nof, 0)) completos
            FROM (SELECT sujeito, curso_id, periodo, MAX(questionario = 'AIG_DISC') aig, SUM(questionario = 'ADD') nadd
                  FROM participacoes WHERE curso_id IS NOT NULL GROUP BY sujeito, curso_id, periodo) x
            LEFT JOIN (SELECT curso_id, periodo, COUNT(*) nof FROM " . itens_add() . " x GROUP BY curso_id, periodo) o ON o.curso_id = x.curso_id AND o.periodo = x.periodo
            GROUP BY x.curso_id, x.periodo") as $r) $part[$r['curso_id'] . ':' . $r['periodo']] = $r;

$docTot = (int)q('SELECT COUNT(*) FROM docentes WHERE acesso = 1 AND email IS NOT NULL')->fetchColumn();
$docFeito = (int)q("SELECT COUNT(*) FROM participacoes WHERE questionario = 'AIG_DOC'")->fetchColumn();
$colTot = (int)q('SELECT COUNT(DISTINCT cpf) FROM colaboradores')->fetchColumn();
$colFeito = (int)q("SELECT COUNT(*) FROM participacoes WHERE questionario = 'AIG_TA'")->fetchColumn();

adm_cabecalho('Participação'); ?>
<div class="saudacao">
  <div><h1>Participação</h1><p class="mudo" style="margin:0">Somente números agregados. Em conformidade com a LGPD, o sistema não mostra nem guarda quem respondeu ou quem ainda falta responder.</p></div>
  <form class="filtros" method="get" style="margin:0">
    <div class="campo"><label class="rotulo pequeno" for="curso">Curso</label><select id="curso" name="curso" onchange="this.form.submit()"><?= select_cursos($curso) ?></select></div>
  </form>
</div>

<div class="aviso aviso-info pequeno"><i class="fa-solid fa-shield-halved"></i> <b>Proteção de dados:</b> o controle de participação guarda apenas um código irreversível (pseudônimo) no lugar da matrícula, do e-mail e do CPF. Ele serve só para impedir respostas duplicadas. As respostas ficam em outra tabela, sem nenhum vínculo com a pessoa. Turmas com menos de <?= MIN_TURMA ?> alunos têm os números ocultos.</div>

<div class="kpis">
  <div class="kpi"><div class="rot">AIG Docente</div><div class="val"><?= pct($docFeito, $docTot) ?></div><div class="det"><b><?= n($docFeito) ?></b> de <?= n($docTot) ?> docentes responderam</div><div class="progresso"><i style="width:<?= $docTot ? round(min(100, 100 * $docFeito / $docTot), 1) : 0 ?>%"></i></div></div>
  <div class="kpi"><div class="rot">AIG Técnico-administrativo</div><div class="val"><?= pct($colFeito, $colTot) ?></div><div class="det"><b><?= n($colFeito) ?></b> de <?= n($colTot) ?> colaboradores responderam</div><div class="progresso"><i style="width:<?= $colTot ? round(min(100, 100 * $colFeito / $colTot), 1) : 0 ?>%"></i></div></div>
</div>

<?= tabela_adesao_docentes() ?>

<section class="painel">
  <h2>Discentes por curso e período</h2>
  <p class="sub">“Concluíram tudo” = avaliaram todos os professores da turma (ou marcaram “sem aula”) e a instituição.</p>
  <div class="tabela-rolagem"><table class="tab">
    <thead><tr><th>Curso</th><th class="num">Período</th><th class="num">Alunos</th><th>Participaram</th><th class="num">AIG</th><th class="num">ADD feitas/esperadas</th><th class="num">Concluíram tudo</th></tr></thead>
    <tbody>
    <?php $t = array_fill_keys(['alunos', 'part', 'aig', 'addf', 'adde', 'completos'], 0);
    foreach ($base as $b):
        $r = $part[$b['curso_id'] . ':' . $b['periodo']] ?? ['part' => 0, 'aig' => 0, 'addf' => 0, 'completos' => 0];
        $l = ['alunos' => (int)$b['alunos'], 'adde' => (int)$b['adde'], 'part' => (int)$r['part'], 'aig' => (int)$r['aig'], 'addf' => (int)$r['addf'], 'completos' => (int)$r['completos']];
        foreach ($t as $k => $_) $t[$k] += $l[$k];
        $oculta = $l['alunos'] < MIN_TURMA;
        $p = 100 * $l['part'] / max(1, $l['alunos']); ?>
      <tr>
        <td><?= h($b['curso']) ?></td><td class="num"><?= (int)$b['periodo'] ?>º</td><td class="num"><?= n($l['alunos']) ?></td>
        <?php if ($oculta): ?>
          <td colspan="4" class="mudo pequeno" data-dica="Números ocultos para não permitir identificar quem respondeu">Turma com menos de <?= MIN_TURMA ?> alunos — números ocultos (contam no total)</td>
        <?php else: ?>
          <td class="num" style="text-align:left"><span class="barra-mini"><i style="width:<?= round($p) ?>%"></i></span><?= n($l['part']) ?> · <?= pct($l['part'], $l['alunos']) ?></td>
          <td class="num"><?= n($l['aig']) ?> · <?= pct($l['aig'], $l['alunos']) ?></td>
          <td class="num"><?= n($l['addf']) ?>/<?= n($l['adde']) ?> · <?= pct($l['addf'], $l['adde']) ?></td>
          <td class="num"><?= n($l['completos']) ?> · <?= pct($l['completos'], $l['alunos']) ?></td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr><th colspan="2">Total</th><th class="num"><?= n($t['alunos']) ?></th><th class="num" style="text-align:left"><?= n($t['part']) ?> · <?= pct($t['part'], $t['alunos']) ?></th><th class="num"><?= pct($t['aig'], $t['alunos']) ?></th><th class="num"><?= pct($t['addf'], $t['adde']) ?></th><th class="num"><?= pct($t['completos'], $t['alunos']) ?></th></tr></tfoot>
  </table></div>
  <?php if ($fora): ?><p class="ajuda" style="color:#b0122c"><i class="fa-solid fa-triangle-exclamation"></i> Fora da tabela: <?= h(implode('; ', array_map(fn($b) => "{$b['curso']} {$b['periodo']}º ({$b['alunos']} aluno" . ($b['alunos'] > 1 ? 's' : '') . ')', $fora))) ?> — período que o curso não tem. Corrija em Cadastros → Cursos e períodos.</p><?php endif; ?>
  <p class="ajuda">Para estimular a participação, use os percentuais por turma junto às coordenações e os QR Codes — sem listas nominais.</p>
</section>
<?php adm_rodape();
