<?php
require __DIR__ . '/../app/admin.php';
exige_admin('comentarios');
$f = filtros();
if (!pode('docentes')) $f['docente'] = 0;
$busca = trim((string)($_GET['busca'] ?? ''));
[$w, $p] = where_respostas($f);
if ($busca !== '') { $w .= ' AND i.texto LIKE ?'; $p[] = '%' . $busca . '%'; }
$pag = max(1, (int)($_GET['pag'] ?? 1));
$total = (int)q("SELECT COUNT(*) FROM respostas r JOIN respostas_itens i ON i.resposta_id = r.id WHERE $w AND i.texto IS NOT NULL", $p)->fetchColumn();
$lista = q("SELECT i.texto, r.extra, r.periodo, c.nome curso, d.nome docente, o.componente
    FROM respostas r JOIN respostas_itens i ON i.resposta_id = r.id
    LEFT JOIN cursos c ON c.id = r.curso_id LEFT JOIN docentes d ON d.id = r.docente_id LEFT JOIN ofertas o ON o.id = r.oferta_id
    WHERE $w AND i.texto IS NOT NULL ORDER BY c.nome, r.periodo, d.nome, o.componente LIMIT 100 OFFSET " . (($pag - 1) * 100), $p)->fetchAll();
$porCurso = in_array($f['q'], ['ADD', 'AIG_DISC'], true);

adm_cabecalho('Comentários'); ?>
<h1>Contribuições abertas</h1>
<form class="filtros" method="get">
  <div class="campo"><label class="rotulo pequeno" for="q">Instrumento</label>
    <select id="q" name="q" onchange="this.form.submit()">
      <?php foreach (QUESTIONARIOS as $k => $qq): ?><option value="<?= $k ?>" <?= $k === $f['q'] ? 'selected' : '' ?>><?= h($qq['titulo']) ?></option><?php endforeach; ?>
    </select></div>
  <?php if ($porCurso): ?>
  <div class="campo"><label class="rotulo pequeno" for="curso">Curso</label><select id="curso" name="curso" onchange="this.form.submit()"><?= select_cursos($f['curso']) ?></select></div>
  <div class="campo"><label class="rotulo pequeno" for="periodo">Período</label><select id="periodo" name="periodo" onchange="this.form.submit()"><?= select_periodos($f['periodo'], $f['curso']) ?></select></div>
  <?php endif; ?>
  <?php if ($f['docente']): ?><input type="hidden" name="docente" value="<?= $f['docente'] ?>"><?php endif; ?>
  <div class="campo"><label class="rotulo pequeno" for="busca">Buscar no texto</label><input id="busca" name="busca" type="search" value="<?= h($busca) ?>" placeholder="ex.: biblioteca"></div>
  <button class="botao pequeno" type="submit">Filtrar</button>
</form>
<section class="painel">
  <p class="sub"><?= n($total) ?> comentário(s)<?= $total > 100 ? ' · página ' . $pag : '' ?>. Textos exibidos como foram escritos; nenhum dado de quem escreveu é armazenado.</p>
  <?php if (!$lista): ?><p class="mudo">Nenhum comentário para este filtro.</p><?php endif; ?>
  <?php foreach ($lista as $c): ?>
    <div class="comentario"><?= nl2br(h($c['texto'])) ?>
      <small><?php
        if ($f['q'] === 'ADD') echo h((pode('docentes') ? $c['docente'] . ' · ' : '') . $c['curso'] . ' ' . $c['periodo'] . 'º'); // nome do professor só para quem tem acesso à ADD por docente
        elseif ($f['q'] === 'AIG_DISC') echo h($c['curso'] . ' · ' . $c['periodo'] . 'º período');
        else echo h($c['extra'] ?: 'Não informado'); ?></small>
    </div>
  <?php endforeach; ?>
  <?php if ($total > 100): $base = $_GET; ?>
    <div style="display:flex;gap:8px;margin-top:12px">
      <?php if ($pag > 1): $base['pag'] = $pag - 1; ?><a class="botao secundario pequeno" href="?<?= h(http_build_query($base)) ?>">← Anteriores</a><?php endif; ?>
      <?php if ($pag * 100 < $total): $base['pag'] = $pag + 1; ?><a class="botao secundario pequeno" href="?<?= h(http_build_query($base)) ?>">Próximos →</a><?php endif; ?>
    </div>
  <?php endif; ?>
</section>
<?php adm_rodape();
