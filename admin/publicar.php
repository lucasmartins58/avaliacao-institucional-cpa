<?php
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/publico.php';
exige_admin('publicar');
$cursos = q('SELECT id, nome FROM cursos ORDER BY nome')->fetchAll(PDO::FETCH_KEY_PAIR);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_ok();
    $id = (int)($_POST['id'] ?? 0);
    switch ($_POST['acao'] ?? '') {
    case 'criar':
        $tipo = (string)($_POST['tipo'] ?? '');
        if (!isset(TIPOS_PUB[$tipo])) { flash('Escolha o tipo de resultado.', 'erro'); break; }
        $p = [];
        if ($tipo === 'questoes') $p['q'] = (string)($_POST['q'] ?? '');
        if ($tipo === 'nps') { [$p['q'], $p['cod']] = array_pad(explode('|', (string)($_POST['nps'] ?? '')), 2, 'nps'); }
        if ($tipo === 'questoes' && in_array($p['q'], ['ADD', 'AIG_DISC'], true) && ($c = (int)($_POST['curso'] ?? 0)) && isset($cursos[$c])) { $p['curso'] = $c; $p['curso_nome'] = $cursos[$c]; }
        $s = pub_snapshot($tipo, $p);
        if (isset($s['erro'])) { flash($s['erro'], 'erro'); break; }
        $titulo = trim((string)($_POST['titulo'] ?? ''));
        if ($titulo === '') $titulo = match ($tipo) {
            'questoes' => (QUESTIONARIOS[$p['q']]['titulo'] ?? '') . (isset($p['curso_nome']) ? ' — ' . $p['curso_nome'] : ''),
            'nps' => ($p['cod'] === 'nps_curso' ? 'NPS do curso — ' : 'NPS institucional — ') . (PUBLICOS[$p['q']] ?? ''),
            'texto' => 'Comunicado da CPA',
            default => TIPOS_PUB[$tipo],
        };
        $ordem = (int)q('SELECT COALESCE(MAX(ordem), 0) + 1 FROM publicacoes')->fetchColumn();
        q('INSERT INTO publicacoes (tipo, params, titulo, texto, dados, publicado, ordem, atualizado_em) VALUES (?,?,?,?,?,0,?,NOW())',
            [$tipo, json_encode($p, JSON_UNESCAPED_UNICODE), $titulo, trim((string)($_POST['texto'] ?? '')), json_encode($s['dados'], JSON_UNESCAPED_UNICODE), $ordem]);
        flash('Item criado como rascunho. Revise e clique em “Publicar” para torná-lo público.');
        break;
    case 'publicar':
        q('UPDATE publicacoes SET publicado = 1 - publicado WHERE id = ?', [$id]);
        flash(q('SELECT publicado FROM publicacoes WHERE id = ?', [$id])->fetchColumn() ? 'Item publicado: já aparece na página pública.' : 'Item ocultado da página pública.');
        break;
    case 'atualizar':
        $it = q('SELECT * FROM publicacoes WHERE id = ?', [$id])->fetch();
        $s = pub_snapshot($it['tipo'], json_decode($it['params'], true) ?: []);
        if (isset($s['erro'])) { flash($s['erro'], 'erro'); break; }
        q('UPDATE publicacoes SET dados = ?, atualizado_em = NOW() WHERE id = ?', [json_encode($s['dados'], JSON_UNESCAPED_UNICODE), $id]);
        flash('Números atualizados' . ($it['publicado'] ? ' (já visíveis na página pública).' : '.'));
        break;
    case 'editar':
        q('UPDATE publicacoes SET titulo = ?, texto = ? WHERE id = ?', [trim((string)$_POST['titulo']) ?: 'Sem título', trim((string)$_POST['texto']), $id]);
        flash('Texto salvo.');
        break;
    case 'subir': case 'descer':
        $lista = q('SELECT id FROM publicacoes ORDER BY ordem, id')->fetchAll(PDO::FETCH_COLUMN);
        $i = array_search($id, array_map('intval', $lista), true);
        $j = $_POST['acao'] === 'subir' ? $i - 1 : $i + 1;
        if ($i !== false && isset($lista[$j])) { [$lista[$i], $lista[$j]] = [$lista[$j], $lista[$i]]; foreach ($lista as $o => $pid) q('UPDATE publicacoes SET ordem = ? WHERE id = ?', [$o, $pid]); }
        break;
    case 'excluir':
        q('DELETE FROM publicacoes WHERE id = ?', [$id]);
        flash('Item excluído.');
        break;
    }
    redirect('admin/publicar.php' . ($id ? '#item-' . $id : ''));
}

$itens = q('SELECT * FROM publicacoes ORDER BY ordem, id')->fetchAll();
$nPub = count(array_filter($itens, fn($i) => $i['publicado']));
adm_cabecalho('Divulgar resultados'); ?>
<div class="saudacao">
  <div><h1>Divulgar resultados</h1>
  <p class="mudo" style="margin:0">Só aparece na página pública o que você <b>publicar</b>. Os números ficam congelados até você clicar em “Atualizar números”. Resultados por docente e comentários nunca são públicos.</p></div>
  <a class="botao secundario pequeno" href="<?= url('resultados.php') ?>" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> Ver página pública (<?= $nPub ?>)</a>
</div>

<section class="painel">
  <h2>Novo item</h2>
  <form method="post" id="novo">
    <?= csrf_campo() ?><input type="hidden" name="acao" value="criar">
    <div class="filtros" style="margin-bottom:10px">
      <div class="campo"><label class="rotulo pequeno" for="tipo">Tipo</label>
        <select id="tipo" name="tipo"><?php foreach (TIPOS_PUB as $k => $rot): ?><option value="<?= $k ?>"><?= h($rot) ?></option><?php endforeach; ?></select></div>
      <div class="campo" data-para="nps"><label class="rotulo pequeno" for="nps">Qual NPS</label>
        <select id="nps" name="nps"><?php foreach (QUESTIONARIOS as $k => $qq) foreach (questoes($k) as $cod => $x) if ($x[0] === 'nps'): ?><option value="<?= $k . '|' . $cod ?>"><?= h((PUBLICOS[$k] ?? $k) . ' — ' . ($cod === 'nps_curso' ? 'NPS do curso' : 'NPS institucional')) ?></option><?php endif; ?></select></div>
      <div class="campo" data-para="questoes"><label class="rotulo pequeno" for="q">Instrumento</label>
        <select id="q" name="q"><?php foreach (QUESTIONARIOS as $k => $qq): ?><option value="<?= $k ?>" data-nps="<?= isset(questoes($k)['nps']) ? 1 : 0 ?>"><?= h($qq['titulo']) ?></option><?php endforeach; ?></select></div>
      <div class="campo" data-para="questoes" data-q="ADD AIG_DISC"><label class="rotulo pequeno" for="curso">Curso (opcional)</label>
        <select id="curso" name="curso"><option value="0">Todos os cursos</option><?php foreach ($cursos as $id => $nm): ?><option value="<?= $id ?>"><?= h($nm) ?></option><?php endforeach; ?></select></div>
      <div class="campo" style="flex:1;min-width:240px"><label class="rotulo pequeno" for="titulo">Título (opcional)</label><input id="titulo" name="titulo" type="text" placeholder="Gerado automaticamente se ficar vazio"></div>
    </div>
    <div class="campo"><label class="rotulo pequeno" for="texto">Texto de apresentação (opcional)</label>
      <textarea id="texto" name="texto" style="min-height:70px" placeholder="Ex.: o que esses resultados mostram e quais ações a instituição vai tomar."></textarea></div>
    <button class="botao pequeno" type="submit"><i class="fa-solid fa-plus"></i> Criar rascunho</button>
    <span class="ajuda" style="margin-left:8px">Recortes com menos de <?= MIN_PUBLICAR ?> respostas não podem ser publicados.</span>
  </form>
</section>

<?php if (!$itens): ?><div class="painel"><p class="mudo">Nenhum item criado ainda.</p></div><?php endif; ?>
<?php foreach ($itens as $k => $it): ?>
<div id="item-<?= $it['id'] ?>" style="scroll-margin-top:90px">
  <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin:6px 0">
    <?= $it['publicado'] ? '<span class="status feito"><i class="fa-solid fa-eye"></i> Publicado</span>' : '<span class="status pendente"><i class="fa-solid fa-eye-slash"></i> Rascunho</span>' ?>
    <span class="mudo pequeno"><?= h(TIPOS_PUB[$it['tipo']] ?? $it['tipo']) ?></span>
    <span style="flex:1"></span>
    <?php foreach ([['publicar', $it['publicado'] ? 'Ocultar' : 'Publicar', $it['publicado'] ? 'secundario' : 'vermelho'], ['atualizar', 'Atualizar números', 'secundario'], ['subir', '↑', 'secundario'], ['descer', '↓', 'secundario'], ['excluir', 'Excluir', 'secundario']] as [$ac, $rot, $cl]):
        if ($ac === 'atualizar' && $it['tipo'] === 'texto') continue;
        if ($ac === 'subir' && $k === 0 || $ac === 'descer' && $k === count($itens) - 1) continue; ?>
      <form method="post" <?= $ac === 'excluir' ? 'onsubmit="return confirm(\'Excluir este item?\')"' : '' ?>><?= csrf_campo() ?><input type="hidden" name="acao" value="<?= $ac ?>"><input type="hidden" name="id" value="<?= $it['id'] ?>">
        <button class="botao pequeno <?= $cl ?>" type="submit"><?= $rot ?></button></form>
    <?php endforeach; ?>
  </div>
  <details style="margin-bottom:6px"><summary class="pequeno" style="cursor:pointer;color:var(--azul)">Editar título e texto</summary>
    <form method="post" class="painel" style="margin-top:6px"><?= csrf_campo() ?><input type="hidden" name="acao" value="editar"><input type="hidden" name="id" value="<?= $it['id'] ?>">
      <div class="campo"><label class="rotulo pequeno">Título</label><input type="text" name="titulo" value="<?= h($it['titulo']) ?>"></div>
      <div class="campo"><label class="rotulo pequeno">Texto</label><textarea name="texto" style="min-height:80px"><?= h($it['texto']) ?></textarea></div>
      <button class="botao pequeno" type="submit">Salvar</button></form>
  </details>
  <div style="<?= $it['publicado'] ? '' : 'opacity:.75' ?>"><?= pub_render($it) ?></div>
</div>
<?php endforeach; ?>

<script>
(function () {
  var tipo = document.getElementById('tipo'), q = document.getElementById('q');
  function sync() {
    [].forEach.call(document.querySelectorAll('#novo [data-para]'), function (el) {
      var ok = el.dataset.para.split(' ').indexOf(tipo.value) >= 0;
      if (ok && el.dataset.q) ok = el.dataset.q.split(' ').indexOf(q.value) >= 0;
      el.style.display = ok ? '' : 'none';
    });
  }
  tipo.addEventListener('change', sync); q.addEventListener('change', sync); sync();
})();
</script>
<?php adm_rodape();
