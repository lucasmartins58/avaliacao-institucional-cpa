<?php
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/publico.php';

$itens = q('SELECT * FROM publicacoes WHERE publicado = 1 ORDER BY ordem, id')->fetchAll();
cabecalho('Resultados da Avaliação Institucional');
topo('<div class="topo-acoes"><a class="botao secundario pequeno" href="' . url('index.php') . '">Responder à avaliação</a></div>'); ?>
<section class="hero" style="padding-bottom:70px">
  <img class="selo-hero" src="<?= url('assets/img/logo-cpa.svg?v=2') ?>" alt="Selo CPA IES">
  <div class="sobretitulo">Transparência</div>
  <h1>Resultados da Avaliação Institucional <?= h($CFG['semestre']) ?></h1>
  <p>A Comissão Própria de Avaliação divulga aqui os resultados da autoavaliação. Os dados são apresentados de forma agregada, preservando a identidade de quem respondeu.</p>
</section>
<main class="sobe">
  <?php if (!$itens): ?>
    <div class="cartao" style="text-align:center"><p class="mudo" style="margin:0">Os resultados ainda não foram divulgados pela CPA. Volte em breve.</p></div>
  <?php endif; ?>
  <?php foreach ($itens as $it) echo pub_render($it); ?>
</main>
<?= script_dica() ?>
<?php rodape();
