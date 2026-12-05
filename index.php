<?php
require __DIR__ . '/app/bootstrap.php';

const PERFIS = [
    'discente' => ['titulo' => 'Discente', 'sub' => 'Estudantes', 'icone' => 'fa-user-graduate',
        'texto' => 'Avalie seus professores e a instituição.', 'campo' => 'Matrícula', 'exemplo' => 'Ex.: 26.2.V.A.000',
        'ajuda' => 'Use a matrícula que aparece no seu cadastro acadêmico.'],
    'docente' => ['titulo' => 'Docente', 'sub' => 'Professores', 'icone' => 'fa-chalkboard-user',
        'texto' => 'Avalie a instituição e os cursos em que atua.', 'campo' => 'E-mail institucional', 'exemplo' => 'nome.sobrenome@exemplo.edu.br',
        'ajuda' => 'Somente e-mails institucionais de docentes cadastrados pela CPA.'],
    'colaborador' => ['titulo' => 'Colaboradores', 'sub' => 'Corpo técnico-administrativo', 'icone' => 'fa-users-gear',
        'texto' => 'Avalie a instituição e as condições de trabalho.', 'campo' => 'CPF', 'exemplo' => '000.000.000-00',
        'ajuda' => 'Digite apenas o seu CPF (com ou sem pontuação).'],
];

$perfil = $_GET['p'] ?? '';
if (!isset(PERFIS[$perfil])) $perfil = '';
$erro = null;
$coleta = situacao_coleta();

if ($perfil && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_ok();
    $valor = trim((string)($_POST['acesso'] ?? ''));
    if ($coleta !== 'aberto') {
        $erro = 'A avaliação não está aberta no momento.';
    } elseif (bloqueado()) {
        $erro = 'Muitas tentativas sem sucesso. Aguarde alguns minutos e tente novamente.';
    } elseif ($valor === '') {
        $erro = 'Preencha o campo para continuar.';
    } else {
        $p = null;
        $t = conta_teste($perfil, $valor);
        if ($t === false) {
            $erro = 'Esta é uma conta de teste e só funciona com o modo de teste ligado.';
        } elseif ($t) {
            $p = $t;
        } elseif ($perfil === 'discente') {
            $a = q('SELECT a.matricula, a.nome, a.curso_id, a.periodo, c.nome AS curso FROM alunos a JOIN cursos c ON c.id = a.curso_id WHERE a.chave = ?', [chave_matricula($valor)])->fetch();
            if ($a) $p = ['perfil' => 'discente', 'sujeito' => sujeito_id('aluno:' . $a['matricula']), 'nome' => $a['nome'], 'curso_id' => (int)$a['curso_id'], 'curso' => $a['curso'], 'periodo' => (int)$a['periodo']];
            else $erro = 'Matrícula não encontrada. Confira os números e pontos (ex.: 26.2.V.A.000). Se o problema continuar, procure a secretaria acadêmica.';
        } elseif ($perfil === 'docente') {
            $email = strtolower($valor);
            $email = preg_replace('/@antigo\.exemplo\.edu\.br$/', '@exemplo.edu.br', $email);
            if (!preg_match('/^[a-z0-9._%+-]+@exemplo\.edu\.br$/', $email)) {
                $erro = 'Informe seu e-mail institucional completo (@exemplo.edu.br).';
            } else {
                $d = q('SELECT id, nome, cpf FROM docentes WHERE email = ? AND acesso = 1', [$email])->fetch();
                if ($d) $p = ['perfil' => 'docente', 'sujeito' => sujeito_id('doc:' . $d['id']), 'nome' => $d['nome'], 'docente_id' => (int)$d['id'],
                              'duplo' => $d['cpf'] && q('SELECT 1 FROM colaboradores WHERE cpf = ?', [$d['cpf']])->fetchColumn()];
                else $erro = 'Este e-mail não está habilitado para a avaliação docente. Estudantes acessam pelo cartão Discente, com a matrícula.';
            }
        } else {
            $cpf = so_digitos($valor);
            if (strlen($cpf) !== 11) {
                $erro = 'CPF inválido: informe os 11 dígitos.';
            } else {
                $c = q('SELECT id, nome FROM colaboradores WHERE cpf = ? ORDER BY id LIMIT 1', [$cpf])->fetch();
                if ($c) $p = ['perfil' => 'colaborador', 'sujeito' => sujeito_id('cpf:' . $cpf), 'nome' => $c['nome']];
                elseif (q('SELECT 1 FROM docentes WHERE cpf = ?', [$cpf])->fetchColumn())
                    $erro = 'Este CPF pertence a um(a) docente. Acesse pelo cartão Docente, com seu e-mail institucional.';
                else $erro = 'CPF não encontrado na lista de colaboradores. Procure a CPA ou o setor de Recursos Humanos.';
            }
        }
        if ($p) {
            session_regenerate_id(true);
            $_SESSION['participante'] = $p;
            redirect('painel.php');
        }
        registrar_falha();
    }
}

$logado = participante();
cabecalho($perfil ? 'Acesso ' . PERFIS[$perfil]['titulo'] : 'Avaliação Institucional');
topo($logado ? '<div class="topo-acoes"><a class="botao pequeno" href="' . url('painel.php') . '">Continuar minha avaliação</a></div>' : null);

$periodo = 'Período: ' . data_br(cfg('inicio')) . ' a ' . data_br(cfg('fim'));

if (!$perfil): ?>
<section class="hero">
  <img class="selo-hero" src="<?= url('assets/img/logo-cpa.svg?v=2') ?>" alt="Selo CPA IES">
  <div class="sobretitulo">Sua voz importa</div>
  <h1>Avaliação Institucional <?= h($CFG['semestre']) ?></h1>
  <?php if ($coleta === 'encerrado'): ?>
  <p><?= MSG_ENCERRADA ?></p>
  <?php else: ?>
  <p>Transformar a Instituição é um ato de protagonismo — e começa falando de como está sendo a sua jornada. Escolha o seu perfil para responder. A sua participação é <strong>sigilosa</strong>.</p>
  <?php endif; ?>
  <span class="pilula"><i class="fa-regular fa-calendar-days"></i> <?= h($periodo) ?></span>
</section>
<main class="sobe">
  <?php mensagens(); ?>
  <?php if ($coleta === 'antes'): ?>
    <div class="aviso aviso-alerta">A avaliação ainda não começou. Ela estará disponível a partir de <?= h(data_br(cfg('inicio'), true)) ?>.</div>
  <?php elseif ($coleta === 'encerrado'): ?>
    <div class="aviso aviso-alerta" role="status"><i class="fa-solid fa-circle-check"></i> <b>Avaliação encerrada.</b> O prazo terminou em <?= h(data_br(cfg('fim'))) ?>.</div>
  <?php endif; ?>
  <?php if ($coleta !== 'encerrado'): ?>
  <div class="grade">
    <?php foreach (PERFIS as $k => $pf): ?>
    <a class="cartao cartao-perfil" href="<?= url('index.php?p=' . $k) ?>">
      <div class="icone"><i class="fa-solid <?= $pf['icone'] ?>"></i></div>
      <h2><?= h($pf['titulo']) ?></h2>
      <p><strong><?= h($pf['sub']) ?></strong><br><?= h($pf['texto']) ?></p>
      <span class="botao">Responder <i class="fa-solid fa-arrow-right"></i></span>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <?php if (q('SELECT 1 FROM publicacoes WHERE publicado = 1 LIMIT 1')->fetchColumn()): ?>
  <p style="text-align:center;margin-top:22px"><a class="botao secundario" href="<?= url('resultados.php') ?>"><i class="fa-solid fa-chart-column"></i> Ver resultados divulgados pela CPA</a></p>
  <?php endif; ?>
  <p class="mudo pequeno" style="text-align:center;margin-top:22px">Membro da comissão? <a href="<?= url('admin/') ?>">Acesso da CPA</a></p>
</main>
<?php else: $pf = PERFIS[$perfil]; ?>
<main class="estreito">
  <?php mensagens(); ?>
  <div class="login">
    <a class="voltar" href="<?= url('index.php') ?>"><i class="fa-solid fa-arrow-left"></i> Escolher outro perfil</a>
    <div class="cartao">
      <div class="icone"><i class="fa-solid <?= $pf['icone'] ?>"></i></div>
      <h1><?= h($pf['titulo']) ?></h1>
      <p class="sub"><?= h($pf['sub']) ?> · <?= h($periodo) ?></p>
      <?php if ($erro): ?><div class="aviso aviso-erro" role="alert"><?= h($erro) ?></div><?php endif; ?>
      <?php if ($coleta !== 'aberto'): ?>
        <div class="aviso aviso-alerta"><?= $coleta === 'antes' ? 'A avaliação abre em ' . h(data_br(cfg('inicio'), true)) . '.' : '<b>Avaliação encerrada.</b> ' . MSG_ENCERRADA ?></div>
      <?php else: ?>
      <form method="post" autocomplete="off" novalidate>
        <?= csrf_campo() ?>
        <div class="campo">
          <label class="rotulo" for="acesso"><?= h($pf['campo']) ?></label>
          <input class="grande" id="acesso" name="acesso" required autofocus
            type="<?= $perfil === 'docente' ? 'email' : 'text' ?>"
            inputmode="<?= $perfil === 'colaborador' ? 'numeric' : ($perfil === 'docente' ? 'email' : 'text') ?>"
            <?= $perfil === 'discente' ? 'autocapitalize="characters"' : '' ?>
            placeholder="<?= h($pf['exemplo']) ?>" value="<?= h($_POST['acesso'] ?? '') ?>">
          <div class="ajuda"><?= h($pf['ajuda']) ?></div>
        </div>
        <button class="botao largo" type="submit">Entrar <i class="fa-solid fa-arrow-right"></i></button>
      </form>
      <?php endif; ?>
    </div>
    <p class="mudo pequeno" style="text-align:center;margin-top:16px"><i class="fa-solid fa-lock"></i> O acesso serve apenas para evitar respostas duplicadas. Suas respostas não ficam ligadas à sua identificação.</p>
  </div>
</main>
<?php endif;
rodape();
