<?php
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/tarefas.php';
$p = exige_participante();

$qid = (string)($_GET['q'] ?? '');
$ofertaId = (int)($_GET['o'] ?? 0);
$Q = QUESTIONARIOS[$qid] ?? null;
if (!$Q || $Q['publico'] !== $p['perfil']) { flash('Avaliação não disponível para o seu perfil.', 'erro'); redirect('painel.php'); }

$oferta = null;
if ($qid === 'ADD') {
    $oferta = oferta_do_aluno($p, $ofertaId);
    if (!$oferta) { flash('Professor/componente não encontrado para o seu curso e período.', 'erro'); redirect('painel.php'); }
} else {
    $ofertaId = 0;
}
$porDisc = add_por_disciplina();
$jaFeita = $qid === 'ADD' && !$porDisc // modo antigo (CPA 26.2): uma avaliação por professor na turma
    ? q("SELECT p.situacao FROM participacoes p JOIN ofertas o ON o.id = p.oferta_id WHERE p.questionario = 'ADD' AND p.sujeito = ? AND o.docente_id = ?", [$p['sujeito'], $oferta['docente_id']])->fetchColumn()
    : q('SELECT situacao FROM participacoes WHERE questionario = ? AND sujeito = ? AND oferta_id = ?', [$qid, $p['sujeito'], $ofertaId])->fetchColumn();
if ($jaFeita) { flash('Esta avaliação já foi registrada. Obrigado!', 'info'); redirect('painel.php'); }

$questoes = questoes($qid);
$cursos = q('SELECT id, nome FROM cursos ORDER BY nome')->fetchAll(PDO::FETCH_KEY_PAIR);
$erros = [];
$val = $_POST['r'] ?? [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_ok();
    if (situacao_coleta() !== 'aberto') { flash('O período de avaliação não está aberto.', 'erro'); redirect('painel.php'); }

    $acao = $_POST['acao'] ?? 'enviar';
    $itens = [];
    $extra = null;

    if ($acao === 'nao_cursa' && $qid === 'ADD') {
        // registra só a participação, sem resposta
    } else {
        foreach ($questoes as $cod => [$tipo]) {
            $v = isset($val[$cod]) ? trim((string)$val[$cod]) : '';
            if ($tipo === 'likert') {
                if ($v === 'nsa') $itens[$cod] = [null, 1, null];
                elseif (ctype_digit($v) && $v >= 1 && $v <= 5) $itens[$cod] = [(int)$v, 0, null];
                else $erros[$cod] = true;
            } elseif ($tipo === 'nps') {
                if ($v !== '' && ctype_digit($v) && $v <= 10) $itens[$cod] = [(int)$v, 0, null];
                else $erros[$cod] = true;
            } else {
                $v = mb_substr($v, 0, 2000);
                if ($v !== '') $itens[$cod] = [null, 0, $v];
            }
        }
        if (($Q['identificacao'] ?? '') === 'cursos') {
            $sel = array_values(array_intersect(array_map('intval', (array)($_POST['cursos'] ?? [])), array_keys($cursos)));
            if (!$sel) $erros['_cursos'] = true;
            else $extra = implode(', ', array_map(fn($id) => $cursos[$id], $sel));
        } elseif (($Q['identificacao'] ?? '') === 'setor') {
            $s = (string)($_POST['setor'] ?? '');
            if (!in_array($s, SETORES, true)) $erros['_setor'] = true; else $extra = $s;
        }
    }

    if (!$erros) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            q('INSERT INTO participacoes (questionario, sujeito, oferta_id, curso_id, periodo, situacao, criado_em) VALUES (?,?,?,?,?,?,NOW())', [
                $qid, $p['sujeito'], $ofertaId, $p['curso_id'] ?? null, $p['periodo'] ?? null,
                $acao === 'nao_cursa' ? 'nao_cursa' : 'respondida',
            ]);
            if ($acao !== 'nao_cursa') {
                $rid = bin2hex(random_bytes(16));
                q('INSERT INTO respostas (id, questionario, curso_id, periodo, oferta_id, docente_id, extra) VALUES (?,?,?,?,?,?,?)', [
                    $rid, $qid, $p['curso_id'] ?? null, $p['periodo'] ?? null, $oferta['id'] ?? null, $oferta['docente_id'] ?? null, $extra,
                ]);
                $ins = $pdo->prepare('INSERT INTO respostas_itens (resposta_id, questao, valor, nsa, texto) VALUES (?,?,?,?,?)');
                foreach ($itens as $cod => [$v, $nsa, $txt]) $ins->execute([$rid, $cod, $v, $nsa, $txt]);
            }
            $pdo->commit();
        } catch (PDOException $e) {
            $pdo->rollBack();
            if (($e->errorInfo[1] ?? 0) === 1062) { flash('Esta avaliação já havia sido registrada.', 'info'); redirect('painel.php'); }
            throw $e;
        }
        $restam = count(array_filter(tarefas($p), fn($x) => !$x['situacao']));
        flash(($acao === 'nao_cursa' ? 'Registrado: você não tem aula ' . ($porDisc ? 'nesta disciplina com este(a) professor(a).' : 'com este(a) professor(a).') : 'Avaliação enviada com sucesso. Obrigado!') .
              ($restam ? " Faltam $restam." : ' Você concluiu todas as avaliações!'));
        redirect('painel.php');
    }
}

cabecalho($Q['titulo']);
topo('<div class="topo-acoes"><a class="botao secundario pequeno" href="' . url('painel.php') . '"><i class="fa-solid fa-arrow-left"></i> Voltar</a></div>');
$likert = array_filter($questoes, fn($x) => $x[0] !== 'aberta');
?>
<main class="estreito">
  <?php mensagens(); ?>
  <div class="sobretitulo" style="color:var(--vermelho)"><?= h($Q['sigla']) ?> <?= h($CFG['semestre']) ?> · VI Ciclo Avaliativo 2025–2027</div>
  <h1><?= h($Q['titulo']) ?></h1>
  <p class="mudo"><?= h($Q['apresentacao']) ?></p>

  <dl class="ficha">
    <?php if ($p['perfil'] === 'discente'): ?>
      <dt>Curso</dt><dd><?= h($p['curso']) ?></dd>
      <dt>Período</dt><dd><?= (int)$p['periodo'] ?>º</dd>
    <?php endif; ?>
    <?php if ($oferta): ?>
      <dt>Docente</dt><dd><?= h($oferta['docente']) ?></dd>
      <?php if ($porDisc): ?><dt>Disciplina</dt><dd><?= h($oferta['componente']) ?></dd><?php endif; ?>
    <?php endif; ?>
    <?php if ($p['perfil'] !== 'discente'): ?>
      <dt>Público</dt><dd><?= $p['perfil'] === 'docente' ? 'Docente' : 'Técnico-administrativo' ?></dd>
    <?php endif; ?>
  </dl>

  <?php if ($erros): ?><div class="aviso aviso-erro" role="alert">Responda às questões destacadas em vermelho. Se não souber avaliar, marque <b>NSA</b>.</div><?php endif; ?>

  <div class="aviso aviso-info pequeno">
    <b>Escala:</b> 1 Discordo totalmente · 2 Discordo parcialmente · 3 Nem concordo nem discordo · 4 Concordo parcialmente · 5 Concordo totalmente · <b>NSA</b> Não sei avaliar / Não se aplica
  </div>

  <form method="post" id="form-q" novalidate>
    <?= csrf_campo() ?>
    <?php if (($Q['identificacao'] ?? '') === 'cursos'):
        $marcados = $_POST['cursos'] ?? q('SELECT DISTINCT curso_id FROM ofertas WHERE docente_id = ?', [$p['docente_id']])->fetchAll(PDO::FETCH_COLUMN); ?>
      <div class="bloco"><h2>Identificação funcional</h2>
        <div class="questao<?= isset($erros['_cursos']) ? ' faltando' : '' ?>" data-obrigatoria="cursos">
          <p>Curso(s) em que atua</p>
          <div class="chips">
            <?php foreach ($cursos as $id => $nome): ?>
              <label class="chip"><input type="checkbox" name="cursos[]" value="<?= $id ?>" <?= in_array((string)$id, array_map('strval', $marcados), true) ? 'checked' : '' ?>><span><?= h($nome) ?></span></label>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    <?php elseif (($Q['identificacao'] ?? '') === 'setor'): ?>
      <div class="bloco"><h2>Identificação funcional</h2>
        <div class="questao<?= isset($erros['_setor']) ? ' faltando' : '' ?>" data-obrigatoria="setor">
          <p><label for="setor">Setor/área de atuação</label></p>
          <select id="setor" name="setor">
            <option value="">Selecione…</option>
            <?php foreach (SETORES as $s): ?><option <?= ($_POST['setor'] ?? '') === $s ? 'selected' : '' ?>><?= h($s) ?></option><?php endforeach; ?>
          </select>
        </div>
      </div>
    <?php endif; ?>

    <?php foreach ($Q['blocos'] as $b): ?>
    <div class="bloco">
      <h2><?= h($b['titulo']) ?></h2>
      <?php foreach ($b['questoes'] as $cod => [$tipo, $texto]): $n = $questoes[$cod][2]; $atual = (string)($val[$cod] ?? ''); ?>
      <fieldset class="questao<?= isset($erros[$cod]) ? ' faltando' : '' ?>" <?= $tipo !== 'aberta' ? 'data-obrigatoria="' . $cod . '"' : '' ?> style="margin-inline:0">
        <legend class="sr"><?= $n ?>. <?= h($texto) ?></legend>
        <p aria-hidden="true"><span class="num"><?= $n ?>.</span><?= h($texto) ?></p>
        <?php if ($tipo === 'likert'): ?>
          <div class="escala">
            <?php foreach (ESCALA_LIKERT as $v => $rot): ?>
              <label class="opcao" title="<?= h($rot) ?>"><input type="radio" name="r[<?= $cod ?>]" value="<?= $v ?>" <?= $atual === (string)$v ? 'checked' : '' ?>><span><?= $v ?><small><?= h($rot) ?></small></span></label>
            <?php endforeach; ?>
            <label class="opcao nsa" title="Não sei avaliar / Não se aplica"><input type="radio" name="r[<?= $cod ?>]" value="nsa" <?= $atual === 'nsa' ? 'checked' : '' ?>><span>NSA<small>Não sei avaliar</small></span></label>
          </div>
        <?php elseif ($tipo === 'nps'): ?>
          <div class="escala nps">
            <?php for ($v = 0; $v <= 10; $v++): ?>
              <label class="opcao"><input type="radio" name="r[<?= $cod ?>]" value="<?= $v ?>" <?= $atual === (string)$v ? 'checked' : '' ?>><span><?= $v ?></span></label>
            <?php endfor; ?>
          </div>
          <div class="legenda-escala"><span>0 = nada provável</span><span>10 = extremamente provável</span></div>
        <?php else: ?>
          <textarea name="r[<?= $cod ?>]" maxlength="2000" placeholder="Opcional. Evite citar nomes de colegas ou dados pessoais."><?= h($atual) ?></textarea>
        <?php endif; ?>
      </fieldset>
      <?php endforeach; ?>
    </div>
    <?php endforeach; ?>

    <div class="acoes-form">
      <span class="contador" id="contador" aria-live="polite"></span>
      <button class="botao vermelho" type="submit" name="acao" value="enviar"><i class="fa-solid fa-paper-plane"></i> Enviar avaliação</button>
    </div>
    <p class="mudo pequeno"><?= h($Q['rodape']) ?></p>
  </form>

  <?php if ($qid === 'ADD'): ?>
  <?php $semAula = $porDisc ? 'nesta disciplina com este(a) professor(a)' : 'com este(a) professor(a)'; ?>
  <form method="post" class="cartao" style="margin-top:22px;padding:16px" onsubmit="return confirm('Confirmar que você NÃO tem aula <?= $semAula ?>?')">
    <?= csrf_campo() ?>
    <p style="margin:0 0 10px"><b>Não tem aula <?= $semAula ?>?</b><br><span class="mudo pequeno">Ex.: dependência, dispensa ou turma/grupo diferente. Assim <?= $porDisc ? 'ela' : 'ele' ?> sai da sua lista.</span></p>
    <button class="botao secundario pequeno" type="submit" name="acao" value="nao_cursa">Não tenho aula <?= $semAula ?></button>
  </form>
  <?php endif; ?>
</main>
<script>
(function () {
  var form = document.getElementById('form-q'), cont = document.getElementById('contador');
  var obrig = [].slice.call(form.querySelectorAll('[data-obrigatoria]'));
  function respondida(el) {
    var k = el.getAttribute('data-obrigatoria');
    if (k === 'cursos') return !!form.querySelector('input[name="cursos[]"]:checked');
    if (k === 'setor') return form.setor.value !== '';
    return !!form.querySelector('input[name="r[' + k + ']"]:checked');
  }
  function atualiza() {
    var ok = obrig.filter(respondida).length;
    cont.textContent = ok + ' de ' + obrig.length + ' respondidas';
    obrig.forEach(function (el) { if (respondida(el)) el.classList.remove('faltando'); });
  }
  form.addEventListener('change', atualiza);
  form.addEventListener('submit', function (e) {
    var falta = obrig.filter(function (el) { return !respondida(el); });
    if (falta.length) {
      e.preventDefault();
      falta.forEach(function (el) { el.classList.add('faltando'); });
      falta[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
      cont.textContent = 'Faltam ' + falta.length + ' questão(ões). Se não souber avaliar, marque NSA.';
    }
  });
  atualiza();
})();
</script>
<?php rodape();
