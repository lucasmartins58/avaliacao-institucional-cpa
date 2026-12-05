<?php
require __DIR__ . '/../app/admin.php';
exige_admin('cadastros');
$aba = in_array($_GET['aba'] ?? '', ['ofertas', 'cursos', 'docentes', 'colaboradores', 'alunos'], true) ? $_GET['aba'] : 'ofertas';
$f = filtros();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_ok();
    $a = $_POST['acao'] ?? '';
    $volta = 'admin/cadastros.php?' . http_build_query(['aba' => $aba, 'curso' => $f['curso'], 'periodo' => $f['periodo'], 'busca' => $_GET['busca'] ?? '']);
    try {
        switch ($a) {
        case 'oferta_add':
            $doc = (int)($_POST['docente_id'] ?? 0);
            $novo = trim((string)($_POST['docente_novo'] ?? ''));
            if (!$doc && $novo !== '') { q('INSERT INTO docentes (nome, email, acesso) VALUES (?, NULL, 0)', [$novo]); $doc = (int)db()->lastInsertId(); }
            $comp = mb_strtoupper(trim((string)$_POST['componente']));
            if (!$doc || $comp === '' || !(int)$_POST['curso_id'] || !(int)$_POST['periodo']) { flash('Preencha curso, período, componente e docente.', 'erro'); break; }
            if (!periodo_valido((int)$_POST['curso_id'], (int)$_POST['periodo'])) break;
            q('INSERT INTO ofertas (curso_id, periodo, componente, docente_id) VALUES (?,?,?,?)', [(int)$_POST['curso_id'], (int)$_POST['periodo'], $comp, $doc]);
            flash('Componente/docente incluído.');
            break;
        case 'oferta_del':
            $id = (int)$_POST['id'];
            $o = q('SELECT * FROM ofertas WHERE id = ?', [$id])->fetch();
            if (!$o) break;
            $nAval = (int)q("SELECT COUNT(*) FROM participacoes WHERE questionario = 'ADD' AND oferta_id = ?", [$id])->fetchColumn();
            if ($nAval && empty($_POST['descartar'])) { flash('Confirme o descarte das avaliações já feitas para remover este item.', 'erro'); break; }
            // Modo antigo (CPA 26.2, uma avaliação por professor na turma): se ele continua na turma por outro componente, as avaliações passam para ele.
            // Por disciplina, a avaliação é desta disciplina e sai junto.
            $outra = add_por_disciplina() ? false : q('SELECT MIN(id) FROM ofertas WHERE curso_id = ? AND periodo = ? AND docente_id = ? AND id <> ?', [$o['curso_id'], $o['periodo'], $o['docente_id'], $id])->fetchColumn();
            $pdo = db(); $pdo->beginTransaction();
            if ($outra) {
                q("UPDATE IGNORE participacoes SET oferta_id = ? WHERE questionario = 'ADD' AND oferta_id = ?", [$outra, $id]);
                q("DELETE FROM participacoes WHERE questionario = 'ADD' AND oferta_id = ?", [$id]); // duplicadas (já tinham avaliado pelo outro componente)
                q("UPDATE respostas SET oferta_id = ? WHERE questionario = 'ADD' AND oferta_id = ?", [$outra, $id]);
            } else {
                q("DELETE FROM respostas WHERE questionario = 'ADD' AND oferta_id = ?", [$id]); // itens saem junto (ON DELETE CASCADE)
                q("DELETE FROM participacoes WHERE questionario = 'ADD' AND oferta_id = ?", [$id]);
            }
            q('DELETE FROM ofertas WHERE id = ?', [$id]);
            $pdo->commit();
            flash('Item removido' . ($nAval ? ($outra ? '; as avaliações já feitas continuam valendo para este professor na turma.' : "; $nAval avaliação(ões) já feita(s) para este item foram descartadas.") : '.'));
            break;
        case 'curso_periodos':
            $l = lista_periodos(implode(',', (array)($_POST['per'] ?? [])));
            if (!$l) { flash('Marque pelo menos um período.', 'erro'); break; }
            q('UPDATE cursos SET periodos = ? WHERE id = ?', [implode(',', $l), (int)$_POST['id']]);
            flash('Períodos de ' . q('SELECT nome FROM cursos WHERE id = ?', [(int)$_POST['id']])->fetchColumn() . ' salvos: ' . implode('º, ', $l) . 'º.');
            break;
        case 'docente_salvar':
            $email = strtolower(trim((string)$_POST['email']));
            $email = $email === '' ? null : preg_replace('/@antigo\.exemplo\.edu\.br$/', '@exemplo.edu.br', $email);
            if ($email !== null && !preg_match('/^[a-z0-9._%+-]+@exemplo\.edu\.br$/', $email)) { flash('Use um e-mail @exemplo.edu.br.', 'erro'); break; }
            $cpf = so_digitos((string)($_POST['cpf'] ?? '')) ?: null;
            $acesso = $email ? (int)!empty($_POST['acesso']) : 0;
            if ((int)($_POST['id'] ?? 0)) q('UPDATE docentes SET nome = ?, email = ?, cpf = ?, acesso = ? WHERE id = ?', [trim($_POST['nome']), $email, $cpf, $acesso, (int)$_POST['id']]);
            else q('INSERT INTO docentes (nome, email, cpf, acesso) VALUES (?,?,?,?)', [trim($_POST['nome']), $email, $cpf, $email ? 1 : 0]);
            flash('Docente salvo.');
            break;
        case 'docente_del':
            $id = (int)$_POST['id'];
            $nome = q('SELECT nome FROM docentes WHERE id = ?', [$id])->fetchColumn();
            if ($nome === false) break;
            $pdo = db(); $pdo->beginTransaction();
            [$nOf, $nAval] = excluir_docente($id);
            $pdo->commit();
            flash("Docente $nome excluído" . ($nOf ? " (saiu de $nOf componente(s)" . ($nAval ? " e $nAval avaliação(ões) dos alunos foram descartadas" : '') . ')' : '') . '.');
            break;
        case 'colab_add':
            $cpf = so_digitos((string)$_POST['cpf']);
            if (strlen($cpf) !== 11 || trim($_POST['nome']) === '') { flash('Informe nome e CPF com 11 dígitos.', 'erro'); break; }
            q('INSERT INTO colaboradores (nome, cpf) VALUES (?, ?)', [trim($_POST['nome']), $cpf]);
            flash('Colaborador incluído.');
            break;
        case 'colab_del':
            q('DELETE FROM colaboradores WHERE id = ?', [(int)$_POST['id']]);
            flash('Colaborador removido da lista de acesso.');
            break;
        case 'aluno_del':
            $m = (string)($_POST['matricula'] ?? '');
            if (!q('DELETE FROM alunos WHERE matricula = ?', [$m])->rowCount()) break;
            q('DELETE FROM participacoes WHERE sujeito = ?', [sujeito_id('aluno:' . $m)]); // respostas já enviadas são anônimas e continuam nos resultados
            flash("Aluno $m excluído.");
            break;
        case 'aluno_add':
            $m = strtoupper(trim((string)$_POST['matricula']));
            if ($m === '' || trim($_POST['nome']) === '' || !(int)$_POST['curso_id'] || !(int)$_POST['periodo']) { flash('Preencha todos os campos.', 'erro'); break; }
            if (!periodo_valido((int)$_POST['curso_id'], (int)$_POST['periodo'])) break;
            q('INSERT INTO alunos (matricula, chave, nome, curso_id, periodo, turma) VALUES (?,?,?,?,?,?)
               ON DUPLICATE KEY UPDATE nome = VALUES(nome), curso_id = VALUES(curso_id), periodo = VALUES(periodo), turma = VALUES(turma)',
               [$m, chave_matricula($m), trim($_POST['nome']), (int)$_POST['curso_id'], (int)$_POST['periodo'], trim((string)($_POST['turma'] ?? '')) ?: 'manual']);
            flash('Aluno salvo.');
            break;
        }
    } catch (PDOException $e) {
        flash(($e->errorInfo[1] ?? 0) === 1062 ? 'Registro duplicado (já existe).' : 'Erro ao salvar: ' . $e->getMessage(), 'erro');
    }
    redirect($volta);
}

$cursos = q('SELECT id, nome FROM cursos ORDER BY nome')->fetchAll(PDO::FETCH_KEY_PAIR);
$docentes = q('SELECT id, nome FROM docentes ORDER BY nome')->fetchAll(PDO::FETCH_KEY_PAIR);
$busca = trim((string)($_GET['busca'] ?? ''));

adm_cabecalho('Cadastros'); ?>
<h1>Cadastros</h1>
<p class="mudo">Ajustes feitos aqui valem na hora. Para recarregar tudo a partir das planilhas, use <code>tools/build_data.php</code> + <code>tools/install.php</code> (não apaga respostas).</p>
<div class="chips" style="margin-bottom:16px">
  <?php foreach (['ofertas' => 'Componentes × docentes (ADD)', 'cursos' => 'Cursos e períodos', 'docentes' => 'Docentes', 'colaboradores' => 'Colaboradores', 'alunos' => 'Alunos'] as $k => $rot): ?>
    <a class="botao pequeno <?= $aba === $k ? '' : 'secundario' ?>" href="?aba=<?= $k ?>"><?= $rot ?></a>
  <?php endforeach; ?>
</div>

<?php if ($aba === 'ofertas'):
    $w = ['1=1']; $p = [];
    if ($f['curso']) { $w[] = 'o.curso_id = ?'; $p[] = $f['curso']; }
    if ($f['periodo']) { $w[] = 'o.periodo = ?'; $p[] = $f['periodo']; }
    $lista = q('SELECT o.id, c.nome curso, o.periodo, o.componente, d.nome docente, d.email,
        (SELECT COUNT(*) FROM participacoes p WHERE p.questionario = \'ADD\' AND p.oferta_id = o.id) aval
        FROM ofertas o JOIN cursos c ON c.id = o.curso_id JOIN docentes d ON d.id = o.docente_id WHERE ' . implode(' AND ', $w) . '
        ORDER BY c.nome, o.periodo, o.componente, d.nome', $p)->fetchAll(); ?>
<section class="painel">
  <h2>Incluir componente/docente</h2>
  <form method="post" class="filtros" style="margin:0">
    <?= csrf_campo() ?><input type="hidden" name="acao" value="oferta_add">
    <div class="campo"><label class="rotulo pequeno">Curso</label><select name="curso_id" required><?php foreach ($cursos as $id => $nm): ?><option value="<?= $id ?>" <?= $f['curso'] === $id ? 'selected' : '' ?>><?= h($nm) ?></option><?php endforeach; ?></select></div>
    <div class="campo" style="min-width:90px"><label class="rotulo pequeno">Período</label><select name="periodo" data-curso="curso_id" required><?= opcoes_periodo($f['curso'] ?: (int)array_key_first($cursos), $f['periodo']) ?></select></div>
    <div class="campo" style="flex:1;min-width:220px"><label class="rotulo pequeno">Componente curricular</label><input type="text" name="componente" required></div>
    <div class="campo" style="min-width:240px"><label class="rotulo pequeno">Docente</label><select name="docente_id"><option value="0">— novo docente (digite ao lado) —</option><?php foreach ($docentes as $id => $nm): ?><option value="<?= $id ?>"><?= h($nm) ?></option><?php endforeach; ?></select></div>
    <div class="campo"><label class="rotulo pequeno">ou nome do novo docente</label><input type="text" name="docente_novo"></div>
    <button class="botao pequeno" type="submit">Incluir</button>
  </form>
</section>
<section class="painel">
  <form class="filtros" method="get"><input type="hidden" name="aba" value="ofertas">
    <div class="campo"><label class="rotulo pequeno" for="curso">Curso</label><select id="curso" name="curso" onchange="this.form.submit()"><?= select_cursos($f['curso']) ?></select></div>
    <div class="campo"><label class="rotulo pequeno" for="periodo">Período</label><select id="periodo" name="periodo" onchange="this.form.submit()"><?= select_periodos($f['periodo'], $f['curso']) ?></select></div>
    <span class="mudo pequeno"><?= count($lista) ?> itens</span>
  </form>
  <div class="tabela-rolagem"><table class="tab">
    <thead><tr><th>Curso</th><th class="num">Per.</th><th>Componente</th><th>Docente</th><th class="num">Avaliações</th><th></th></tr></thead>
    <tbody><?php foreach ($lista as $o): ?>
      <tr><td><?= h($o['curso']) ?></td><td class="num"><?= $o['periodo'] ?>º</td><td><?= h($o['componente']) ?></td>
        <td><?= h($o['docente']) ?><?= $o['email'] ? '' : ' <span class="status pulado" data-dica="Sem e-mail: é avaliado(a), mas não acessa a AIG docente">sem e-mail</span>' ?></td>
        <td class="num"><?= n($o['aval']) ?></td>
        <td><form method="post" onsubmit="return confirm(<?= h(json_encode($o['aval']
            ? "Remover {$o['docente']} de {$o['curso']} {$o['periodo']}º? As {$o['aval']} avaliação(ões) já feitas para este professor nesta turma serão descartadas (se ele não tiver outro componente na turma). Não pode ser desfeito."
            : "Remover {$o['docente']} de {$o['curso']} {$o['periodo']}º ({$o['componente']})?")) ?>)"><?= csrf_campo() ?><input type="hidden" name="acao" value="oferta_del"><input type="hidden" name="id" value="<?= $o['id'] ?>"><?php if ($o['aval']): ?><input type="hidden" name="descartar" value="1"><?php endif; ?><button class="link-botao pequeno" type="submit">remover</button></form></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
</section>

<?php elseif ($aba === 'cursos'):
    $alunos = $ofertas = [];
    foreach (q('SELECT curso_id, periodo, COUNT(*) n FROM alunos GROUP BY curso_id, periodo') as $r) $alunos[$r['curso_id']][$r['periodo']] = (int)$r['n'];
    foreach (q('SELECT curso_id, periodo, COUNT(DISTINCT docente_id) n FROM ofertas GROUP BY curso_id, periodo') as $r) $ofertas[$r['curso_id']][$r['periodo']] = (int)$r['n']; ?>
<section class="painel">
  <h2>Períodos de cada curso</h2>
  <p class="sub">Só os períodos marcados aparecem nos filtros, nas tabelas de acompanhamento e nos formulários de inclusão. Embaixo de cada período: alunos · professores cadastrados.</p>
  <div class="tabela-rolagem"><table class="tab">
    <thead><tr><th>Curso</th><?php for ($i = 1; $i <= 10; $i++): ?><th class="num" style="text-align:center"><?= $i ?>º</th><?php endfor; ?><th></th></tr></thead>
    <tbody><?php foreach ($cursos as $id => $nm): $tem = periodos_de($id); $fid = 'c' . $id; ?>
      <tr><td><b><?= h($nm) ?></b></td>
        <?php for ($i = 1; $i <= 10; $i++): $na = $alunos[$id][$i] ?? 0; $nd = $ofertas[$id][$i] ?? 0; $marcado = in_array($i, $tem, true); ?>
          <td style="text-align:center;white-space:nowrap"><input form="<?= $fid ?>" type="checkbox" name="per[]" value="<?= $i ?>" aria-label="<?= h("$nm {$i}º período") ?>" <?= $marcado ? 'checked' : '' ?>>
            <?php if ($na || $nd): ?><div class="mudo pequeno"<?= $marcado ? '' : ' style="color:#b0122c" data-dica="Há cadastros neste período, mas ele não está marcado: não aparece no acompanhamento"' ?>><?= $na ?> · <?= $nd ?></div><?php endif; ?></td>
        <?php endfor; ?>
        <td><form id="<?= $fid ?>" method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="curso_periodos"><input type="hidden" name="id" value="<?= $id ?>"><button class="botao pequeno secundario" type="submit">Salvar</button></form></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <p class="ajuda">Números em vermelho: há alunos ou professores num período que não está marcado (provável erro de cadastro). Corrija o aluno na aba Alunos ou marque o período.</p>
</section>

<?php elseif ($aba === 'docentes'):
    $lista = q('SELECT d.*, (SELECT COUNT(*) FROM ofertas o WHERE o.docente_id = d.id) nof, (SELECT COUNT(*) FROM respostas r WHERE r.questionario = \'ADD\' AND r.docente_id = d.id) aval,
        (d.email IS NOT NULL AND d.acesso = 1 AND EXISTS(SELECT 1 FROM colaboradores c WHERE c.cpf = d.cpf)) duplo,
        (d.email IS NULL OR d.acesso = 0) AND EXISTS(SELECT 1 FROM colaboradores c WHERE c.cpf = d.cpf) so_colab FROM docentes d ORDER BY d.nome')->fetchAll();
    $cursosDoc = cursos_docentes(); ?>
<section class="painel">
  <h2>Docentes (<?= count($lista) ?>)</h2>
  <p class="sub">Os cursos de cada professor vêm das disciplinas em que ele aparece nos horários (aba Componentes × docentes): incluir o professor numa disciplina já o liga ao curso. Somente e-mails desta lista com “acesso” marcado entram na AIG Docente. “Duplo acesso” = o CPF também está na lista de colaboradores.</p>
  <div class="tabela-rolagem"><table class="tab">
    <thead><tr><th>Nome</th><th>E-mail institucional</th><th>CPF</th><th>Acesso AIG</th><th>Cursos (pelos horários)</th><th class="num">Comp.</th><th></th><th></th></tr></thead>
    <tbody>
    <?php foreach (array_merge($lista, [['id' => 0, 'nome' => '', 'email' => '', 'cpf' => '', 'acesso' => 1, 'nof' => '', 'aval' => 0, 'duplo' => 0, 'so_colab' => 0]]) as $d): $fid = 'd' . $d['id']; ?>
      <tr>
        <td><input form="<?= $fid ?>" type="text" name="nome" value="<?= h($d['nome']) ?>" placeholder="<?= $d['id'] ? '' : 'Novo docente' ?>" required style="padding:6px 8px"></td>
        <td><input form="<?= $fid ?>" type="email" name="email" value="<?= h($d['email']) ?>" style="padding:6px 8px"></td>
        <td><input form="<?= $fid ?>" type="text" name="cpf" value="<?= h($d['cpf']) ?>" style="padding:6px 8px;width:130px" inputmode="numeric"></td>
        <td><label><input form="<?= $fid ?>" type="checkbox" name="acesso" value="1" <?= $d['acesso'] ? 'checked' : '' ?>> sim</label><?= $d['duplo'] ? ' <span class="status feito" data-dica="Responde as duas: AIG Docente (e-mail) e AIG Técnico-administrativo (CPF)">duplo acesso</span>' : ($d['so_colab'] ? ' <span class="status pendente" data-dica="Sem e-mail habilitado: só é avaliado(a) pelos alunos e responde a AIG como colaborador(a), pelo CPF">responde como colaborador</span>' : '') ?></td>
        <td class="pequeno"><?= $d['id'] ? (h(implode(', ', $cursosDoc[(int)$d['id']] ?? [])) ?: '<span class="mudo">nenhum</span>') : '' ?></td>
        <td class="num"><?= h((string)$d['nof']) ?></td>
        <td><form id="<?= $fid ?>" method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="docente_salvar"><input type="hidden" name="id" value="<?= $d['id'] ?>"><button class="botao pequeno secundario" type="submit"><?= $d['id'] ? 'Salvar' : 'Incluir' ?></button></form></td>
        <td><?php if ($d['id']): ?><form method="post" onsubmit="return confirm(<?= h(json_encode("Excluir o(a) docente {$d['nome']}?" . ($d['nof'] ? " Ele(a) sai de {$d['nof']} componente(s)" . ($d['aval'] ? " e as {$d['aval']} avaliação(ões) feitas pelos alunos serão descartadas" : '') . '.' : '') . ' Não pode ser desfeito.')) ?>)"><?= csrf_campo() ?><input type="hidden" name="acao" value="docente_del"><input type="hidden" name="id" value="<?= $d['id'] ?>"><button class="link-botao pequeno" type="submit">excluir</button></form><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>

<?php elseif ($aba === 'colaboradores'):
    $lista = q('SELECT c.*, EXISTS(SELECT 1 FROM docentes d WHERE d.cpf = c.cpf AND d.email IS NOT NULL AND d.acesso = 1) docente FROM colaboradores c ORDER BY c.nome')->fetchAll(); ?>
<section class="painel">
  <h2>Incluir colaborador</h2>
  <form method="post" class="filtros" style="margin:0"><?= csrf_campo() ?><input type="hidden" name="acao" value="colab_add">
    <div class="campo" style="flex:1"><label class="rotulo pequeno">Nome</label><input type="text" name="nome" required></div>
    <div class="campo"><label class="rotulo pequeno">CPF</label><input type="text" name="cpf" inputmode="numeric" required></div>
    <button class="botao pequeno" type="submit">Incluir</button></form>
  <p class="ajuda">Atenção: docentes só devem estar aqui se tiverem duplo acesso autorizado.</p>
</section>
<section class="painel">
  <h2>Colaboradores com acesso por CPF (<?= count($lista) ?>)</h2>
  <div class="tabela-rolagem"><table class="tab"><thead><tr><th>Nome</th><th>CPF</th><th></th><th></th></tr></thead><tbody>
    <?php foreach ($lista as $c): ?>
      <tr><td><?= h($c['nome']) ?></td><td><?= h(substr($c['cpf'], 0, 3) . '.***.***-' . substr($c['cpf'], -2)) ?></td><td><?= $c['docente'] ? '<span class="status feito">duplo acesso</span>' : '' ?></td>
        <td><form method="post" onsubmit="return confirm('Remover o acesso de <?= h(addslashes($c['nome'])) ?>?')"><?= csrf_campo() ?><input type="hidden" name="acao" value="colab_del"><input type="hidden" name="id" value="<?= $c['id'] ?>"><button class="link-botao pequeno">remover</button></form></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
</section>

<?php else:
    $lista = $busca === '' ? [] : q('SELECT a.*, c.nome curso FROM alunos a JOIN cursos c ON c.id = a.curso_id WHERE a.chave LIKE ? OR a.nome LIKE ? ORDER BY a.nome LIMIT 50',
        ['%' . chave_matricula($busca) . '%', '%' . $busca . '%'])->fetchAll(); ?>
<section class="painel">
  <h2>Buscar aluno</h2>
  <form class="filtros" method="get"><input type="hidden" name="aba" value="alunos">
    <div class="campo" style="flex:1"><input type="search" name="busca" value="<?= h($busca) ?>" placeholder="Matrícula ou nome"></div><button class="botao pequeno">Buscar</button></form>
  <?php if ($busca !== ''): ?>
  <div class="tabela-rolagem"><table class="tab"><thead><tr><th>Matrícula</th><th>Nome</th><th>Curso</th><th class="num">Período</th><th>Turma</th><th></th></tr></thead><tbody>
    <?php foreach ($lista as $a): ?><tr><td><?= h($a['matricula']) ?></td><td><?= h($a['nome']) ?></td><td><?= h($a['curso']) ?></td><td class="num"><?= $a['periodo'] ?>º</td><td><?= h($a['turma']) ?></td>
      <td><form method="post" onsubmit="return confirm(<?= h(json_encode("Excluir o(a) aluno(a) {$a['matricula']} ({$a['nome']})? Ele(a) deixa de conseguir entrar na avaliação. Respostas já enviadas são anônimas e continuam nos resultados.")) ?>)"><?= csrf_campo() ?><input type="hidden" name="acao" value="aluno_del"><input type="hidden" name="matricula" value="<?= h($a['matricula']) ?>"><button class="link-botao pequeno" type="submit">excluir</button></form></td></tr><?php endforeach; ?>
    <?php if (!$lista): ?><tr><td colspan="6" class="mudo">Nenhum aluno encontrado.</td></tr><?php endif; ?>
  </tbody></table></div>
  <?php endif; ?>
</section>
<section class="painel">
  <h2>Incluir ou corrigir aluno</h2>
  <p class="sub">Se a matrícula já existir, curso/período/nome são atualizados.</p>
  <form method="post" class="filtros" style="margin:0"><?= csrf_campo() ?><input type="hidden" name="acao" value="aluno_add">
    <div class="campo"><label class="rotulo pequeno">Matrícula</label><input type="text" name="matricula" required></div>
    <div class="campo" style="flex:1"><label class="rotulo pequeno">Nome</label><input type="text" name="nome" required></div>
    <div class="campo"><label class="rotulo pequeno">Curso</label><select name="curso_id"><?php foreach ($cursos as $id => $nm): ?><option value="<?= $id ?>"><?= h($nm) ?></option><?php endforeach; ?></select></div>
    <div class="campo" style="min-width:90px"><label class="rotulo pequeno">Período</label><select name="periodo" data-curso="curso_id"><?= opcoes_periodo((int)array_key_first($cursos)) ?></select></div>
    <div class="campo"><label class="rotulo pequeno">Turma</label><input type="text" name="turma" placeholder="opcional"></div>
    <button class="botao pequeno" type="submit">Salvar</button></form>
</section>
<?php endif;
adm_rodape();
