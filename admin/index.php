<?php
require __DIR__ . '/../app/admin.php';

/* ---------- login ---------- */
if (!admin()) {
    $erro = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_ok();
        if (bloqueado()) $erro = 'Muitas tentativas. Aguarde alguns minutos.';
        else {
            $u = q('SELECT * FROM admins WHERE usuario = ?', [strtolower(trim((string)($_POST['usuario'] ?? '')))])->fetch();
            if ($u && password_verify((string)($_POST['senha'] ?? ''), $u['senha_hash'])) {
                session_regenerate_id(true);
                $_SESSION['admin'] = ['id' => (int)$u['id'], 'nome' => $u['nome'], 'usuario' => $u['usuario']];
                redirect('admin/index.php');
            }
            registrar_falha();
            $erro = 'Usuário ou senha inválidos.';
        }
    }
    cabecalho('Acesso da comissão');
    topo(); ?>
<main class="estreito"><div class="login">
  <a class="voltar" href="<?= url('index.php') ?>"><i class="fa-solid fa-arrow-left"></i> Página de avaliação</a>
  <div class="cartao">
    <div class="icone"><i class="fa-solid fa-users-viewfinder"></i></div>
    <h1>Comissão Própria de Avaliação</h1>
    <p class="sub">Acompanhamento e resultados</p>
    <?php if ($erro): ?><div class="aviso aviso-erro" role="alert"><?= h($erro) ?></div><?php endif; ?>
    <form method="post">
      <?= csrf_campo() ?>
      <div class="campo"><label class="rotulo" for="usuario">Usuário (login)</label><input id="usuario" name="usuario" type="text" autocomplete="username" required autofocus></div>
      <div class="campo"><label class="rotulo" for="senha">Senha</label><input id="senha" name="senha" type="password" autocomplete="current-password" required></div>
      <button class="botao largo" type="submit">Entrar</button>
    </form>
  </div>
</div></main>
<?php rodape(); exit; }

/* ---------- painel geral ---------- */
if (!pode('painel')) redirect('admin/' . primeira_aba());
$totAlunos = (int)q('SELECT COUNT(*) FROM alunos')->fetchColumn();
$totDoc = (int)q('SELECT COUNT(*) FROM docentes WHERE acesso = 1 AND email IS NOT NULL')->fetchColumn();
$totColab = (int)q('SELECT COUNT(DISTINCT cpf) FROM colaboradores')->fetchColumn();
$esperadasADD = (int)q('SELECT COUNT(*) FROM alunos a JOIN ' . itens_add() . ' o ON o.curso_id = a.curso_id AND o.periodo = a.periodo')->fetchColumn();

$c = q("SELECT
  COUNT(DISTINCT CASE WHEN questionario IN ('ADD','AIG_DISC') THEN sujeito END) disc,
  SUM(questionario = 'ADD' AND situacao = 'respondida') add_r,
  SUM(questionario = 'ADD' AND situacao = 'nao_cursa') add_n,
  SUM(questionario = 'AIG_DISC') aig_d,
  SUM(questionario = 'AIG_DOC') aig_doc,
  SUM(questionario = 'AIG_TA') aig_ta
  FROM participacoes")->fetch();
$c = array_map('intval', $c);

$kpis = [
    ['Discentes participantes', $c['disc'], $totAlunos, 'responderam ao menos uma avaliação'],
    ['ADD — avaliações de docentes', $c['add_r'] + $c['add_n'], $esperadasADD, n($c['add_r']) . ' respondidas · ' . n($c['add_n']) . ' "sem aula"'],
    ['AIG Discente', $c['aig_d'], $totAlunos, 'estudantes que avaliaram a instituição'],
    ['AIG Docente', $c['aig_doc'], $totDoc, 'docentes com acesso por e-mail'],
    ['AIG Técnico-administrativo', $c['aig_ta'], $totColab, 'colaboradores (CPF)'],
];

// por dia
$dias = q("SELECT DATE(criado_em) d, SUM(questionario IN ('ADD','AIG_DISC')) disc, SUM(questionario = 'AIG_DOC') doc, SUM(questionario = 'AIG_TA') ta
           FROM participacoes GROUP BY DATE(criado_em) ORDER BY d")->fetchAll();

// por curso
$porCurso = q("SELECT c.id, c.nome,
   (SELECT COUNT(*) FROM alunos a WHERE a.curso_id = c.id) alunos,
   (SELECT COUNT(DISTINCT p.sujeito) FROM participacoes p WHERE p.curso_id = c.id AND p.questionario IN ('ADD','AIG_DISC')) part,
   (SELECT COUNT(*) FROM participacoes p WHERE p.curso_id = c.id AND p.questionario = 'AIG_DISC') aig,
   (SELECT COUNT(*) FROM participacoes p WHERE p.curso_id = c.id AND p.questionario = 'ADD') addf,
   (SELECT COUNT(*) FROM alunos a JOIN " . itens_add() . " o ON o.curso_id = a.curso_id AND o.periodo = a.periodo WHERE a.curso_id = c.id) adde
   FROM cursos c ORDER BY c.nome")->fetchAll();

adm_cabecalho('Painel', true); ?>
<div class="saudacao">
  <div><h1>Acompanhamento da avaliação</h1>
  <p class="mudo" style="margin:0">Coleta <?= ['antes' => 'ainda não iniciada', 'aberto' => 'em andamento', 'encerrado' => 'encerrada'][situacao_coleta()] ?> · <?= h(data_br(cfg('inicio'), true)) ?> a <?= h(data_br(cfg('fim'), true)) ?> · atualizado às <?= date('H:i') ?></p></div>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <?php if (pode('configuracoes')): ?><a class="botao secundario pequeno" href="<?= url('admin/config.php#testes') ?>"><i class="fa-solid fa-rotate-left"></i> Testes / resetar</a><?php endif; ?>
    <a class="botao secundario pequeno" href="<?= url('admin/exportar.php?tipo=resumo') ?>"><i class="fa-solid fa-file-csv"></i> Exportar resumo</a>
  </div>
</div>
<?php $antigas = (int)q('SELECT COUNT(*) FROM participacoes WHERE criado_em < ?', [cfg('inicio')])->fetchColumn();
if (modo_teste()): ?>
  <div class="aviso aviso-alerta"><i class="fa-solid fa-flask"></i> <b>Modo de teste ligado.</b> As respostas abaixo são de teste. Lembre de <a href="<?= url('admin/config.php#resetar') ?>">resetar as avaliações</a> antes de <?= h(data_br(cfg('inicio'), true)) ?>.</div>
<?php elseif ($antigas && situacao_coleta() === 'aberto'): ?>
  <div class="aviso aviso-erro"><b>Atenção:</b> há <?= n($antigas) ?> participação(ões) registradas antes da abertura (provavelmente testes) misturadas aos dados. <a href="<?= url('admin/config.php#resetar') ?>">Resetar</a> apaga tudo, inclusive o que já foi respondido de verdade.</div>
<?php endif; ?>

<div class="kpis">
  <?php foreach ($kpis as [$rot, $v, $tot, $det]): $p = $tot ? min(100, 100 * $v / $tot) : 0; ?>
  <div class="kpi">
    <div class="rot"><?= h($rot) ?></div>
    <div class="val"><?= pct($v, $tot) ?></div>
    <div class="det"><b><?= n($v) ?></b> de <?= n($tot) ?> · <?= h($det) ?></div>
    <div class="progresso"><i style="width:<?= round($p, 1) ?>%"></i></div>
  </div>
  <?php endforeach; ?>
</div>

<div class="duas">
  <section class="painel">
    <h2>Participações por dia</h2>
    <p class="sub">Avaliações registradas (cada ADD conta uma; AIG conta uma por pessoa).</p>
    <?php if (!$dias): ?><p class="mudo">Nenhuma participação ainda.</p><?php else: ?>
    <div class="legenda">
      <span><i style="background:#454a9e"></i>Discentes</span><span><i style="background:#c8102e"></i>Docentes</span><span><i style="background:#0d9488"></i>Técnico-administrativos</span>
    </div>
    <div class="grafico"><canvas id="g-dias" aria-label="Participações por dia"></canvas></div>
    <?php endif; ?>
  </section>
  <section class="painel">
    <h2>Participação dos discentes por curso</h2>
    <p class="sub">% de estudantes que responderam ao menos uma avaliação.</p>
    <div class="tabela-rolagem"><table class="tab">
      <thead><tr><th>Curso</th><th class="num">Alunos</th><th>Participação</th><th class="num">AIG</th><th class="num">ADD</th></tr></thead>
      <tbody>
      <?php foreach ($porCurso as $r): $p = $r['alunos'] ? 100 * $r['part'] / $r['alunos'] : 0; ?>
        <tr>
          <td><a href="<?= url('admin/participacao.php?curso=' . $r['id']) ?>"><?= h($r['nome']) ?></a></td>
          <td class="num"><?= n($r['alunos']) ?></td>
          <td class="num" style="text-align:left"><span class="barra-mini"><i style="width:<?= round($p) ?>%"></i></span><?= pct($r['part'], $r['alunos']) ?></td>
          <td class="num" data-dica="<?= n($r['aig']) ?> de <?= n($r['alunos']) ?> avaliaram a instituição"><?= pct($r['aig'], $r['alunos']) ?></td>
          <td class="num" data-dica="<?= n($r['addf']) ?> de <?= n($r['adde']) ?> avaliações de docentes"><?= pct($r['addf'], $r['adde']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </section>
</div>

<?php if ($dias): ?>
<script>
(function () {
  var dados = <?= json_encode($dias) ?>;
  var tinta = '#64748b', grade = '#eef0f4';
  new Chart(document.getElementById('g-dias'), {
    type: 'bar',
    data: {
      labels: dados.map(function (d) { var p = d.d.split('-'); return p[2] + '/' + p[1]; }),
      datasets: [
        { label: 'Discentes', data: dados.map(function (d) { return +d.disc; }), backgroundColor: '#454a9e' },
        { label: 'Docentes', data: dados.map(function (d) { return +d.doc; }), backgroundColor: '#c8102e' },
        { label: 'Técnico-administrativos', data: dados.map(function (d) { return +d.ta; }), backgroundColor: '#0d9488' }
      ].map(function (s) { return Object.assign(s, { borderRadius: 4, borderSkipped: 'start', borderColor: '#fff', borderWidth: { top: 2 }, maxBarThickness: 36 }); })
    },
    options: {
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: { legend: { display: false }, tooltip: { backgroundColor: '#0f172a', padding: 10 } },
      scales: {
        x: { stacked: true, grid: { display: false }, ticks: { color: tinta } },
        y: { stacked: true, beginAtZero: true, grid: { color: grade }, border: { display: false }, ticks: { color: tinta, precision: 0 } }
      }
    }
  });
})();
</script>
<?php endif;
adm_rodape();
