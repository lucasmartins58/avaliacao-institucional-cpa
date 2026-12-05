<?php
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/tarefas.php';
$p = exige_participante();
$t = tarefas($p);
$feitas = count(array_filter($t, fn($x) => $x['situacao']));
$pct = $t ? round(100 * $feitas / count($t)) : 0;

cabecalho('Minhas avaliações');
topo('<div class="topo-acoes"><div class="quem"><b>' . h($p['nome']) . '</b>' .
     h($p['perfil'] === 'discente' ? $p['curso'] . ' · ' . $p['periodo'] . 'º período' : ($p['perfil'] === 'docente' ? 'Docente' : 'Colaborador(a)')) .
     '</div><a class="botao secundario pequeno" href="' . url('sair.php') . '">Sair</a></div>');
?>
<main class="estreito">
  <?php mensagens(); ?>
  <div class="saudacao">
    <div>
      <h1>Olá, <?= h(mb_convert_case(explode(' ', trim($p['nome']))[0], MB_CASE_TITLE)) ?>!</h1>
      <p class="mudo" style="margin:0"><?= $feitas === count($t) ? 'Você concluiu todas as suas avaliações. Muito obrigado!' : 'Responda às avaliações abaixo. Leva poucos minutos.' ?></p>
    </div>
    <div style="min-width:180px;flex:0 1 240px">
      <div class="pequeno mudo" style="display:flex;justify-content:space-between"><span>Progresso</span><b><?= $feitas ?>/<?= count($t) ?></b></div>
      <div class="progresso" role="progressbar" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100"><i style="width:<?= $pct ?>%"></i></div>
    </div>
  </div>

  <?php if (situacao_coleta() !== 'aberto'): ?>
    <div class="aviso aviso-alerta">O período de avaliação não está aberto. Não é possível enviar respostas agora.</div>
  <?php endif; ?>

  <?php
  $grupos = $p['perfil'] === 'discente'
      ? ['AIG_DISC' => ['AIG', 'Avaliação da instituição', 'Sua percepção sobre a IES e o seu curso.'],
         'ADD' => ['ADD', 'Avaliação dos professores', add_por_disciplina() ? 'Avalie cada professor em cada disciplina que ele dá para você neste semestre.' : 'Avalie cada professor que dá aula para você neste semestre.']]
      : [$t[0]['q'] => ['AIG', 'Avaliação institucional', QUESTIONARIOS[$t[0]['q']]['titulo']]];
  foreach ($grupos as $qq => [$tag, $tit, $desc]):
      $itens = array_filter($t, fn($x) => $x['q'] === $qq); ?>
  <div class="secao-titulo"><span class="tag"><?= $tag ?></span><h2 style="margin:0"><?= h($tit) ?></h2></div>
  <p class="mudo" style="margin-top:-4px"><?= h($desc) ?></p>
  <div class="cartao" style="padding:6px 20px">
    <?php if (!$itens): ?>
      <p class="mudo">Não encontramos professores cadastrados para <?= h($p['curso'] ?? '') ?> — <?= (int)($p['periodo'] ?? 0) ?>º período. Avise a CPA.</p>
    <?php endif; ?>
    <ul class="lista">
      <?php foreach ($itens as $i): $lnk = url('responder.php?q=' . $i['q'] . ($i['oferta'] ? '&o=' . $i['oferta'] : '')); ?>
      <li class="item">
        <div class="info"><b><?= h($i['titulo']) ?></b><?php if ($i['sub'] !== ''): ?><span><?= h($i['sub']) ?></span><?php endif; ?></div>
        <?php if ($i['situacao'] === 'respondida'): ?>
          <span class="status feito"><i class="fa-solid fa-check"></i> Respondida</span>
        <?php elseif ($i['situacao'] === 'nao_cursa'): ?>
          <span class="status pulado">Sem aula</span>
        <?php else: ?>
          <a class="botao pequeno" href="<?= $lnk ?>">Avaliar <i class="fa-solid fa-arrow-right"></i></a>
        <?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ul>
  </div>
  <?php endforeach; ?>

  <?php if ($p['perfil'] === 'docente' && !empty($p['duplo'])): ?>
    <div class="aviso aviso-info" style="margin-top:20px"><i class="fa-solid fa-circle-info"></i> Você também atua como colaborador(a) técnico-administrativo(a). Depois desta, responda também pelo cartão <a href="<?= url('index.php?p=colaborador') ?>">Colaboradores</a>, usando o seu CPF.</div>
  <?php endif; ?>
</main>
<?php rodape();
