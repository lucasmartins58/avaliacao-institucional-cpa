<?php
require __DIR__ . '/../app/admin.php';
$eu = exige_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_ok();
    $acao = (string)($_POST['acao'] ?? '');
    if (in_array($acao, ['periodo', 'modo_teste', 'teste_aluno', 'liberar_teste', 'zerar'], true) && !pode('configuracoes')) { flash('Sem permissão para essa ação.', 'erro'); redirect('admin/config.php'); }
    if (in_array($acao, ['usuario_add', 'usuario_del', 'usuario_acesso'], true) && !eh_administrador()) { flash('Só administradores gerenciam usuários.', 'erro'); redirect('admin/config.php'); }
    switch ($acao) {
    case 'periodo':
        $i = strtotime((string)$_POST['inicio']); $f = strtotime((string)$_POST['fim']);
        if (!$i || !$f || $f <= $i) { flash('Datas inválidas: o fim deve ser depois do início.', 'erro'); break; }
        cfg_set('inicio', date('Y-m-d H:i:00', $i)); cfg_set('fim', date('Y-m-d H:i:59', $f));
        flash('Período de coleta atualizado.');
        break;
    case 'senha':
        $u = q('SELECT senha_hash FROM admins WHERE id = ?', [$eu['id']])->fetch();
        if (!password_verify((string)$_POST['atual'], $u['senha_hash'])) { flash('Senha atual incorreta.', 'erro'); break; }
        if (strlen((string)$_POST['nova']) < 10) { flash('A nova senha precisa ter pelo menos 10 caracteres.', 'erro'); break; }
        q('UPDATE admins SET senha_hash = ? WHERE id = ?', [password_hash((string)$_POST['nova'], PASSWORD_DEFAULT), $eu['id']]);
        $arq = __DIR__ . '/../app/data/acesso_comissao_inicial.txt';
        if ($eu['id'] === (int)q('SELECT MIN(id) FROM admins')->fetchColumn() && is_file($arq)) @unlink($arq); // usuário inicial trocou a senha
        flash('Senha alterada.');
        break;
    case 'meu_usuario':
        $usr = strtolower(trim((string)$_POST['usuario']));
        $u = q('SELECT senha_hash FROM admins WHERE id = ?', [$eu['id']])->fetch();
        if (!password_verify((string)$_POST['atual'], $u['senha_hash'])) { flash('Senha atual incorreta.', 'erro'); break; }
        if (!preg_match(USUARIO_VALIDO, $usr)) { flash('Usuário inválido: use um e-mail ou letras/números (3 a 60 caracteres).', 'erro'); break; }
        try {
            q('UPDATE admins SET usuario = ? WHERE id = ?', [$usr, $eu['id']]);
            $_SESSION['admin']['usuario'] = $usr;
            flash("Login alterado. A partir de agora, entre com: $usr");
        } catch (PDOException $e) { flash('Este usuário já está em uso.', 'erro'); }
        break;
    case 'usuario_add':
        $usr = strtolower(trim((string)$_POST['usuario']));
        if (!preg_match(USUARIO_VALIDO, $usr) || trim((string)$_POST['nome']) === '' || strlen((string)$_POST['senha']) < 10) {
            flash('Usuário (e-mail ou letras/números), nome e senha de 10+ caracteres são obrigatórios.', 'erro'); break;
        }
        [$nivel, $perms] = acesso_do_post();
        if ($nivel === 'padrao' && $perms === '') { flash('Marque ao menos uma área que o usuário pode acessar (ou escolha Administrador).', 'erro'); break; }
        try {
            q('INSERT INTO admins (usuario, nome, senha_hash, nivel, permissoes, criado_em) VALUES (?,?,?,?,?,NOW())', [$usr, trim($_POST['nome']), password_hash((string)$_POST['senha'], PASSWORD_DEFAULT), $nivel, $perms]);
            flash('Membro da comissão incluído.');
        } catch (PDOException $e) { flash('Este usuário já existe.', 'erro'); }
        break;
    case 'usuario_acesso':
        $id = (int)$_POST['id'];
        [$nivel, $perms] = acesso_do_post();
        if ($nivel === 'padrao' && $perms === '') { flash('Marque ao menos uma área (ou escolha Administrador).', 'erro'); break; }
        if ($nivel !== 'admin' && $id === $eu['id']) { flash('Você não pode tirar o seu próprio perfil de administrador. Peça a outro administrador.', 'erro'); break; }
        q('UPDATE admins SET nivel = ?, permissoes = ? WHERE id = ?', [$nivel, $perms, $id]);
        flash('Acessos atualizados. Valem a partir da próxima página que a pessoa abrir.');
        break;
    case 'usuario_del':
        if ((int)$_POST['id'] === $eu['id']) { flash('Você não pode remover o próprio usuário.', 'erro'); break; }
        q('DELETE FROM admins WHERE id = ?', [(int)$_POST['id']]);
        flash('Usuário removido.');
        break;
    case 'modo_teste':
        cfg_set('modo_teste', empty($_POST['ligar']) ? '0' : '1');
        flash(empty($_POST['ligar']) ? 'Modo de teste desligado.' : 'Modo de teste ligado: já é possível entrar e responder antes da abertura.');
        break;
    case 'teste_aluno':
        cfg_set('teste_curso', (string)(int)$_POST['curso']); cfg_set('teste_periodo', (string)(in_array((int)$_POST['periodo'], periodos_de((int)$_POST['curso']), true) ? (int)$_POST['periodo'] : (periodos_de((int)$_POST['curso'])[0] ?? 1)));
        flash('Curso/período do estudante de teste atualizados. Saia e entre de novo com a matrícula de teste.');
        break;
    case 'liberar_teste':
        $n = q("DELETE FROM participacoes WHERE sujeito LIKE 'teste:%'")->rowCount();
        flash("Contas de teste liberadas para responder de novo ($n registro(s) de participação removidos). As respostas já enviadas continuam até você resetar.");
        break;
    case 'zerar':
        if (strtoupper(trim((string)($_POST['confirma'] ?? ''))) !== 'RESETAR') { flash('Digite RESETAR para confirmar.', 'erro'); break; }
        db()->exec('DELETE FROM respostas_itens'); db()->exec('DELETE FROM respostas'); db()->exec('DELETE FROM participacoes'); db()->exec('DELETE FROM publicacoes');
        cfg_set('add_modo', 'disciplina'); // nova edição: a avaliação dos professores passa a ser uma por disciplina
        flash('Avaliações resetadas: respostas, participações e itens de divulgação foram apagados.');
        break;
    }
    redirect('admin/config.php');
}

$admins = eh_administrador() ? q('SELECT id, usuario, nome, nivel, permissoes, criado_em FROM admins ORDER BY nome')->fetchAll() : [];
$nPart = (int)q('SELECT COUNT(*) FROM participacoes')->fetchColumn();
adm_cabecalho('Configurações'); ?>
<h1>Configurações</h1>
<div class="duas">
  <?php if (pode('configuracoes')): ?>
  <section class="painel">
    <h2>Período de coleta</h2>
    <p class="sub">Fora deste intervalo ninguém consegue entrar para responder. Situação agora: <b><?= ['antes' => 'não iniciada', 'aberto' => 'aberta', 'encerrado' => 'encerrada'][situacao_coleta()] ?></b>.</p>
    <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="periodo">
      <div class="campo"><label class="rotulo" for="inicio">Início</label><input id="inicio" type="datetime-local" name="inicio" value="<?= date('Y-m-d\TH:i', strtotime(cfg('inicio'))) ?>" required></div>
      <div class="campo"><label class="rotulo" for="fim">Fim</label><input id="fim" type="datetime-local" name="fim" value="<?= date('Y-m-d\TH:i', strtotime(cfg('fim'))) ?>" required></div>
      <button class="botao pequeno" type="submit">Salvar período</button>
    </form>
  </section>
  <?php endif; ?>
  <section class="painel">
    <h2>Minha senha</h2>
    <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="senha">
      <div class="campo"><label class="rotulo" for="atual">Senha atual</label><input id="atual" type="password" name="atual" autocomplete="current-password" required></div>
      <div class="campo"><label class="rotulo" for="nova">Nova senha (mín. 10 caracteres)</label><input id="nova" type="password" name="nova" autocomplete="new-password" minlength="10" required></div>
      <button class="botao pequeno" type="submit">Alterar senha</button>
    </form>
  </section>
  <section class="painel">
    <h2>Meu login</h2>
    <p class="sub">Hoje você entra com <b><?= h(q('SELECT usuario FROM admins WHERE id = ?', [$eu['id']])->fetchColumn()) ?></b>. Pode ser um e-mail.</p>
    <form method="post" autocomplete="off"><?= csrf_campo() ?><input type="hidden" name="acao" value="meu_usuario">
      <div class="campo"><label class="rotulo" for="novo_usuario">Novo login</label><input id="novo_usuario" type="text" name="usuario" placeholder="ex.: cpa@exemplo.edu.br" required></div>
      <div class="campo"><label class="rotulo" for="atual2">Senha atual (para confirmar)</label><input id="atual2" type="password" name="atual" autocomplete="current-password" required></div>
      <button class="botao pequeno" type="submit">Alterar login</button>
    </form>
  </section>
</div>
<?php if (eh_administrador()): ?>
<section class="painel" id="usuarios">
  <h2>Membros da comissão e o que cada um acessa</h2>
  <p class="sub"><b>Administrador</b> acessa tudo e gerencia usuários. <b>Acesso personalizado</b> vê só as áreas marcadas. “Minha senha” e “Meu login” ficam liberados para todos.</p>
  <div class="tabela-rolagem"><table class="tab"><thead><tr><th>Nome</th><th>Login</th><th>Acesso</th><th></th></tr></thead><tbody>
    <?php foreach ($admins as $a): $pa = array_values(array_filter(explode(',', $a['permissoes']))); ?>
    <tr>
      <td><?= h($a['nome']) ?><?= (int)$a['id'] === $eu['id'] ? ' <span class="mudo pequeno">(você)</span>' : '' ?></td>
      <td><?= h($a['usuario']) ?></td>
      <td><?= $a['nivel'] === 'admin' ? '<span class="status feito">Administrador</span>' : '<span class="pequeno">' . h(implode(' · ', array_map(fn($p) => ROTULO_CURTO[$p] ?? $p, $pa)) ?: '—') . '</span>' ?>
        <details style="margin-top:6px"><summary class="pequeno" style="cursor:pointer;color:var(--azul)">Editar acesso</summary>
          <form method="post" style="margin-top:8px"><?= csrf_campo() ?><input type="hidden" name="acao" value="usuario_acesso"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
            <?= campos_acesso('u' . $a['id'], $a['nivel'], $pa) ?>
            <button class="botao pequeno" type="submit">Salvar acesso</button>
          </form>
        </details></td>
      <td><?php if ((int)$a['id'] !== $eu['id']): ?><form method="post" onsubmit="return confirm('Remover acesso de <?= h(addslashes($a['nome'])) ?>?')"><?= csrf_campo() ?><input type="hidden" name="acao" value="usuario_del"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="link-botao pequeno">remover</button></form><?php endif; ?></td>
    </tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <h3 style="margin-top:18px">Incluir membro</h3>
  <form method="post" autocomplete="off"><?= csrf_campo() ?><input type="hidden" name="acao" value="usuario_add">
    <div class="filtros" style="margin-bottom:8px">
      <div class="campo" style="flex:1"><label class="rotulo pequeno" for="n_nome">Nome</label><input id="n_nome" type="text" name="nome" required></div>
      <div class="campo"><label class="rotulo pequeno" for="n_login">Login (e-mail)</label><input id="n_login" type="text" name="usuario" placeholder="nome@exemplo.edu.br" required></div>
      <div class="campo"><label class="rotulo pequeno" for="n_senha">Senha inicial</label><input id="n_senha" type="password" name="senha" autocomplete="new-password" minlength="10" required></div>
    </div>
    <?= campos_acesso('novo', 'padrao', []) ?>
    <button class="botao pequeno" type="submit">Incluir</button>
  </form>
</section>
<script>
// Ao escolher "Administrador", as caixinhas ficam desnecessárias (acesso total)
document.addEventListener('change', function (e) {
  if (e.target.name !== 'nivel') return;
  var box = e.target.closest('form').querySelector('.perms');
  if (box) box.style.display = e.target.value === 'admin' ? 'none' : '';
});
</script>
<?php endif; ?>
<?php if (pode('configuracoes')): ?>
<section class="painel" id="testes" style="border-color:#fde68a">
  <h2><i class="fa-solid fa-flask"></i> Testes</h2>
  <p class="sub">Com o <b>modo de teste</b> ligado, alunos, docentes e colaboradores já conseguem entrar e responder antes de <?= h(data_br(cfg("inicio"), true)) ?>. Uma faixa amarela avisa que é teste. Ele deixa de valer sozinho quando a coleta oficial começa.</p>
  <form method="post" style="margin-bottom:18px"><?= csrf_campo() ?><input type="hidden" name="acao" value="modo_teste">
    <?php if (cfg("modo_teste") === "1"): ?>
      <span class="status pendente"><i class="fa-solid fa-flask"></i> Modo de teste LIGADO</span>
      <button class="botao pequeno secundario" type="submit" name="ligar" value="">Desligar modo de teste</button>
    <?php else: ?>
      <span class="status pulado">Modo de teste desligado</span>
      <button class="botao pequeno" type="submit" name="ligar" value="1">Ligar modo de teste</button>
    <?php endif; ?>
  </form>
  <h3 style="margin-top:4px">Logins de teste</h3>
  <p class="sub">Dados fictícios, que não pertencem a ninguém das listas. <b>Só funcionam com o modo de teste ligado</b> e deixam de funcionar sozinhos na abertura oficial.</p>
  <div class="tabela-rolagem"><table class="tab" style="margin-bottom:12px">
    <thead><tr><th>Avaliação</th><th>Onde entrar</th><th>Digite</th></tr></thead>
    <tbody>
      <tr><td>Discente (Núcleo fixo + professores)</td><td><a href="<?= url('discentes') ?>" target="_blank">/discentes</a></td><td><code><?= h(CONTAS_TESTE['discente']) ?></code></td></tr>
      <tr><td>Docente (AIG Docente)</td><td><a href="<?= url('docentes') ?>" target="_blank">/docentes</a></td><td><code><?= h(CONTAS_TESTE['docente']) ?></code></td></tr>
      <tr><td>Colaborador (AIG Técnico-administrativo)</td><td><a href="<?= url('colaboradores') ?>" target="_blank">/colaboradores</a></td><td><code><?= h(CONTAS_TESTE['colaborador']) ?></code></td></tr>
    </tbody></table></div>
  <form method="post" class="filtros" style="margin-bottom:10px"><?= csrf_campo() ?><input type="hidden" name="acao" value="teste_aluno">
    <div class="campo"><label class="rotulo pequeno" for="tcurso">Estudante de teste: curso</label><select id="tcurso" name="curso"><?php $tc = (int)cfg('teste_curso', '0') ?: (int)q("SELECT id FROM cursos WHERE nome = 'Direito'")->fetchColumn(); foreach (q('SELECT id, nome FROM cursos ORDER BY nome') as $c): ?><option value="<?= $c['id'] ?>" <?= $tc === (int)$c['id'] ? 'selected' : '' ?>><?= h($c['nome']) ?></option><?php endforeach; ?></select></div>
    <div class="campo" style="min-width:110px"><label class="rotulo pequeno" for="tper">Período</label><select id="tper" name="periodo" data-curso="curso"><?= opcoes_periodo($tc, (int)cfg('teste_periodo', '2')) ?></select></div>
    <button class="botao pequeno secundario" type="submit">Salvar</button>
  </form>
  <form method="post" style="margin-bottom:18px"><?= csrf_campo() ?><input type="hidden" name="acao" value="liberar_teste">
    <button class="botao pequeno secundario" type="submit"><i class="fa-solid fa-unlock"></i> Liberar contas de teste para responder de novo</button>
    <span class="ajuda">Útil para repetir um teste sem apagar tudo.</span>
  </form>
  <h3 id="resetar" style="color:var(--vermelho)">Resetar avaliações</h3>
  <p class="sub">Apaga <b>todas</b> as respostas e participações (<?= n($nPart) ?> registro(s) agora) e todo mundo pode responder de novo. Também apaga os itens de <b>Divulgar resultados</b> (que teriam números de teste). Cadastros, ofertas e configurações não são afetados. <b>Faça isso antes da abertura oficial</b> — depois, apagaria respostas reais.</p>
  <p class="sub">Avaliação dos professores agora: <b><?= add_por_disciplina() ? 'uma por disciplina' : 'uma por professor na turma (como na CPA 26.2)' ?></b>.<?= add_por_disciplina() ? '' : ' Depois do reset, passa a ser uma por disciplina.' ?></p>
  <form method="post" class="filtros" style="margin:0" onsubmit="return confirm('Resetar TODAS as avaliações? Não pode ser desfeito.')"><?= csrf_campo() ?><input type="hidden" name="acao" value="zerar">
    <div class="campo"><label class="rotulo pequeno" for="confirma">Digite RESETAR</label><input id="confirma" type="text" name="confirma" autocomplete="off"></div>
    <button class="botao pequeno vermelho" type="submit"><i class="fa-solid fa-rotate-left"></i> Resetar avaliações</button></form>
</section>
<?php endif; ?>
<?php adm_rodape();
