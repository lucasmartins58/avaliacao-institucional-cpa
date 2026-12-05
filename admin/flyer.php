<?php
require __DIR__ . '/../app/admin.php';
exige_admin('divulgacao');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_ok();
    $u = rtrim(trim((string)($_POST['url'] ?? '')), '/');
    if (!preg_match('#^https?://[^\s/]+(/[^\s]*)?$#', $u)) flash('Endereço inválido. Use algo como https://exemplo.edu.br/cpa', 'erro');
    else { cfg_set('url_publica', $u); flash('Endereço salvo. Os QR Codes já usam o novo endereço.'); }
    redirect('admin/flyer.php?' . http_build_query(['modelo' => $_GET['modelo'] ?? 'cartaz', 'perfil' => $_GET['perfil'] ?? 'discente']));
}

$modelo = in_array($_GET['modelo'] ?? '', ['cartaz', 'perfil', 'filipetas'], true) ? $_GET['modelo'] : 'cartaz';
const FLYER_PERFIS = [
    'discente' => ['Discente', 'Estudantes', 'fa-user-graduate', 'Entre com a sua <b>matrícula</b>', 'Avalie seus professores e a instituição.'],
    'docente' => ['Docente', 'Professores', 'fa-chalkboard-user', 'Entre com o seu <b>e-mail institucional</b>', 'Avalie a instituição e os cursos em que atua.'],
    'colaborador' => ['Colaboradores', 'Corpo técnico-administrativo', 'fa-users-gear', 'Entre com o seu <b>CPF</b>', 'Avalie a instituição e as condições de trabalho.'],
];
$perfil = array_key_exists($_GET['perfil'] ?? '', FLYER_PERFIS) ? $_GET['perfil'] : 'discente';
$raiz = url_publica();
$local = (bool)preg_match('/localhost|127\.0\.0\.1/', $raiz);
$periodo = data_br(cfg('inicio')) . ' a ' . data_br(cfg('fim'));
$logo = url('assets/img/logo-cpa.svg?v=2');
$curto = preg_replace('#^https?://#', '', $raiz);

function qr_bloco(string $k, string $tam): string {
    [$tit, $sub, $ic, $como] = FLYER_PERFIS[$k];
    return '<div class="qrb">'
        . '<div class="qrb-tit"><i class="fa-solid ' . $ic . '"></i> ' . $tit . '</div><div class="qrb-sub">' . $sub . '</div>'
        . '<div class="qr" data-url="' . h(link_perfil($k)) . '" style="width:' . $tam . ';height:' . $tam . '"></div>'
        . '<div class="qrb-como">' . $como . '</div></div>';
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Flyer · CPA IES</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=PT+Sans:wght@400;700&family=PT+Serif:wght@700&display=swap">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="<?= url('assets/css/app.css?v=5') ?>">
<style>
  @page { size: A4 portrait; margin: 0; }
  body { background: #cbd5e1; display: block; }
  * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  .controles { background: #fff; border-bottom: 1px solid var(--linha); padding: 14px 16px; position: sticky; top: 0; z-index: 5; }
  .controles .in { max-width: 1100px; margin: 0 auto; display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; }
  .controles .campo { margin: 0; }
  .controles select, .controles input { padding: 9px 12px; }
  .folha { width: 210mm; height: 297mm; margin: 18px auto; background: #fff; box-shadow: 0 10px 30px rgba(0,0,0,.18); overflow: hidden; position: relative; color: var(--tinta); }
  .qr svg { width: 100%; height: 100%; display: block; }
  .qrb { text-align: center; }
  .qrb-tit { font: 700 1.35rem "PT Serif", serif; color: var(--azul); }
  .qrb-tit i { color: var(--vermelho); margin-right: 4px; }
  .qrb-sub { color: var(--suave); font-size: .9rem; margin-bottom: 8px; }
  .qr { margin: 0 auto; }
  .qrb-como { margin-top: 8px; font-size: .95rem; }
  /* faixa superior */
  .faixa { background: linear-gradient(135deg, var(--azul), var(--navy)); color: #fff; text-align: center; }
  .faixa h1 { color: #fff; margin: 0; }
  .faixa .sv { color: #ffd2d9; text-transform: uppercase; letter-spacing: .16em; font-weight: 700; }
  .faixa .per { display: inline-block; border: 1.5px solid rgba(255,255,255,.4); border-radius: 999px; font-weight: 700; }
  .rodape-f { position: absolute; left: 0; right: 0; bottom: 0; background: var(--claro); text-align: center; color: var(--suave); border-top: 3px solid var(--vermelho); }
  .rodape-f b { color: var(--azul); }
  /* cartaz */
  .cartaz .faixa { padding: 14mm 12mm 12mm; }
  .cartaz .faixa img { width: 34mm; height: 34mm; }
  .cartaz .faixa h1 { font-size: 30pt; margin-top: 3mm; }
  .cartaz .faixa .sv { font-size: 11pt; margin-top: 3mm; }
  .cartaz .faixa p { font-size: 12.5pt; margin: 3mm auto 0; max-width: 160mm; opacity: .92; }
  .cartaz .faixa .per { padding: 2mm 6mm; margin-top: 4mm; font-size: 12pt; }
  .cartaz .grade3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6mm; padding: 14mm 10mm 0; }
  .cartaz .qrb { border: 1.5px solid var(--linha); border-top: 5px solid var(--azul); border-radius: 5mm; padding: 6mm 3mm 5mm; }
  .cartaz .passos { margin: 12mm 14mm 0; display: grid; grid-template-columns: repeat(3, 1fr); gap: 5mm; font-size: 10.5pt; }
  .cartaz .passos div { display: flex; gap: 3mm; align-items: flex-start; }
  .cartaz .passos span { flex: none; width: 8mm; height: 8mm; border-radius: 50%; background: var(--vermelho); color: #fff; font-weight: 700; display: grid; place-items: center; }
  .cartaz .rodape-f, .perfil .rodape-f { padding: 5mm 10mm; font-size: 11pt; }
  /* perfil (1 por folha) */
  .perfil .faixa { padding: 16mm 12mm 14mm; }
  .perfil .faixa img { width: 38mm; height: 38mm; }
  .perfil .faixa h1 { font-size: 30pt; margin-top: 3mm; }
  .perfil .faixa .sv { font-size: 11pt; margin-top: 3mm; }
  .perfil .faixa .per { padding: 2mm 6mm; margin-top: 4mm; font-size: 12pt; }
  .perfil .corpo { padding: 12mm 20mm 0; text-align: center; }
  .perfil .qrb-tit { font-size: 28pt; }
  .perfil .qrb-sub { font-size: 14pt; }
  .perfil .qrb-como { font-size: 15pt; margin-top: 5mm; }
  .perfil .txt { font-size: 13pt; color: var(--suave); margin-top: 3mm; }
  /* filipetas: 4 por folha (A6), para recortar */
  .filipetas { display: grid; grid-template-columns: 1fr 1fr; grid-template-rows: 1fr 1fr; }
  .filipeta { border: 0.3mm dashed #94a3b8; display: flex; flex-direction: column; position: relative; overflow: hidden; }
  .filipeta .faixa { padding: 5mm 4mm 4mm; }
  .filipeta .faixa .topo-f { display: flex; align-items: center; justify-content: center; gap: 3mm; }
  .filipeta .faixa img { width: 15mm; height: 15mm; }
  .filipeta .faixa h1 { font-size: 15pt; text-align: left; line-height: 1.1; }
  .filipeta .faixa .sv { font-size: 7.5pt; text-align: left; }
  .filipeta .faixa .per { padding: 1mm 3.5mm; margin-top: 2.5mm; font-size: 8.5pt; }
  .filipeta .meio { flex: 1; display: flex; flex-direction: column; justify-content: center; padding: 3mm 6mm; }
  .filipeta .qrb-tit { font-size: 14pt; }
  .filipeta .qrb-sub { font-size: 8.5pt; margin-bottom: 2mm; }
  .filipeta .qrb-como { font-size: 9.5pt; margin-top: 2mm; }
  .filipeta .rod { background: var(--claro); border-top: 2px solid var(--vermelho); text-align: center; font-size: 8pt; color: var(--suave); padding: 2mm; }
  .filipeta .rod b { color: var(--azul); }
  .tesoura { position: absolute; color: #94a3b8; font-size: 9pt; }
  @media print {
    body { background: #fff; }
    .controles, .nao-imprime { display: none !important; }
    .folha { margin: 0; box-shadow: none; page-break-after: always; break-after: page; }
  }
</style>
</head>
<body>
<div class="controles nao-imprime">
  <div class="in">
    <a class="botao secundario pequeno" href="<?= url('admin/divulgacao.php') ?>"><i class="fa-solid fa-arrow-left"></i> Voltar</a>
    <form method="get" style="display:contents">
      <div class="campo"><label class="rotulo pequeno" for="modelo">Modelo</label>
        <select id="modelo" name="modelo" onchange="this.form.submit()">
          <option value="cartaz" <?= $modelo === 'cartaz' ? 'selected' : '' ?>>Cartaz A4 — os 3 perfis</option>
          <option value="perfil" <?= $modelo === 'perfil' ? 'selected' : '' ?>>A4 — um perfil (QR grande)</option>
          <option value="filipetas" <?= $modelo === 'filipetas' ? 'selected' : '' ?>>Filipetas — 4 por folha A4 (recortar)</option>
        </select></div>
      <?php if ($modelo !== 'cartaz'): ?>
      <div class="campo"><label class="rotulo pequeno" for="perfil">Perfil</label>
        <select id="perfil" name="perfil" onchange="this.form.submit()">
          <?php foreach (FLYER_PERFIS as $k => $pf): ?><option value="<?= $k ?>" <?= $k === $perfil ? 'selected' : '' ?>><?= $pf[0] ?></option><?php endforeach; ?>
        </select></div>
      <?php endif; ?>
    </form>
    <form method="post" style="display:flex;gap:8px;align-items:flex-end;flex:1;min-width:300px">
      <?= csrf_campo() ?>
      <div class="campo" style="flex:1"><label class="rotulo pequeno" for="url">Endereço definitivo do sistema (vai dentro do QR)</label>
        <input id="url" name="url" type="text" value="<?= h($raiz) ?>" placeholder="https://exemplo.edu.br/cpa"></div>
      <button class="botao pequeno secundario" type="submit">Salvar endereço</button>
    </form>
    <button class="botao pequeno" type="button" onclick="window.print()"><i class="fa-solid fa-print"></i> Imprimir / salvar PDF</button>
  </div>
  <div class="in" style="margin-top:8px">
    <?php if ($f = flash()): ?><div class="aviso aviso-<?= h($f[0]) ?>" style="margin:0;flex:1"><?= h($f[1]) ?></div><?php endif; ?>
    <?php if ($local): ?><div class="aviso aviso-erro" style="margin:0;flex:1"><b>Não imprima ainda:</b> o QR está apontando para <code><?= h($raiz) ?></code>, que só funciona neste computador. Informe acima o endereço onde o sistema ficará no ar.</div>
    <?php else: ?><div class="aviso aviso-info pequeno" style="margin:0;flex:1">Cada QR leva direto ao login do seu perfil: <b><?= h($raiz) ?>/discentes</b>, <b>/docentes</b> e <b>/colaboradores</b>. Confirme com quem administra o site que o sistema será publicado <b>exatamente</b> nesse endereço. Na impressão, escolha papel A4 e margens “Nenhuma”.</div><?php endif; ?>
  </div>
</div>

<?php if ($modelo === 'cartaz'): ?>
<div class="folha cartaz">
  <div class="faixa">
    <img src="<?= $logo ?>" alt="CPA IES">
    <div class="sv">Sua voz importa</div>
    <h1>Avaliação Institucional <?= h($CFG['semestre']) ?></h1>
    <p>Transformar a Instituição é um ato de protagonismo — e começa falando de como está sendo a sua jornada.</p>
    <div class="per"><i class="fa-regular fa-calendar-days"></i> <?= h($periodo) ?></div>
  </div>
  <div class="grade3"><?php foreach (FLYER_PERFIS as $k => $_) echo qr_bloco($k, '50mm'); ?></div>
  <div class="passos">
    <div><span>1</span><p style="margin:0">Aponte a câmera do celular para o QR Code do seu perfil.</p></div>
    <div><span>2</span><p style="margin:0">Entre com sua matrícula, e-mail institucional ou CPF.</p></div>
    <div><span>3</span><p style="margin:0">Responda — leva poucos minutos e é <b>sigiloso</b>.</p></div>
  </div>
  <div class="rodape-f"><i class="fa-solid fa-lock"></i> Participação sigilosa · Ou acesse <b><?= h($curto) ?></b> · Comissão Própria de Avaliação — IES</div>
</div>

<?php elseif ($modelo === 'perfil'): [$tit, $sub, $ic, $como, $txt] = FLYER_PERFIS[$perfil]; ?>
<div class="folha perfil">
  <div class="faixa">
    <img src="<?= $logo ?>" alt="CPA IES">
    <div class="sv">Sua voz importa</div>
    <h1>Avaliação Institucional <?= h($CFG['semestre']) ?></h1>
    <div class="per"><i class="fa-regular fa-calendar-days"></i> <?= h($periodo) ?></div>
  </div>
  <div class="corpo">
    <?= qr_bloco($perfil, '95mm') ?>
    <div class="txt"><?= h($txt) ?> Aponte a câmera do celular para o QR Code.</div>
  </div>
  <div class="rodape-f"><i class="fa-solid fa-lock"></i> Participação sigilosa · Ou acesse <b><?= h($curto) ?></b> · Comissão Própria de Avaliação — IES</div>
</div>

<?php else: [$tit, $sub, $ic, $como] = FLYER_PERFIS[$perfil]; ?>
<div class="folha filipetas">
  <?php for ($i = 0; $i < 4; $i++): ?>
  <div class="filipeta">
    <div class="faixa">
      <div class="topo-f"><img src="<?= $logo ?>" alt=""><div><div class="sv">Sua voz importa</div><h1>Avaliação<br>Institucional <?= h($CFG['semestre']) ?></h1></div></div>
      <div class="per"><i class="fa-regular fa-calendar-days"></i> <?= h($periodo) ?></div>
    </div>
    <div class="meio"><?= qr_bloco($perfil, '52mm') ?></div>
    <div class="rod"><i class="fa-solid fa-lock"></i> Sigilosa · <b><?= h($curto) ?></b></div>
  </div>
  <?php endfor; ?>
  <i class="fa-solid fa-scissors tesoura nao-imprime" style="left:2mm;top:calc(50% - 6px)"></i>
</div>
<?php endif; ?>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcode-generator/1.4.4/qrcode.min.js"></script>
<script>
// QR em SVG vetorial (nítido em qualquer tamanho de impressão), correção de erro M, azul da marca
[].forEach.call(document.querySelectorAll('.qr'), function (el) {
  var q = qrcode(0, 'M'); q.addData(el.dataset.url); q.make();
  var n = q.getModuleCount(), d = '';
  for (var r = 0; r < n; r++) for (var c = 0; c < n; c++) if (q.isDark(r, c)) d += 'M' + c + ' ' + r + 'h1v1h-1z';
  el.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="-2 -2 ' + (n + 4) + ' ' + (n + 4) + '" shape-rendering="crispEdges" role="img" aria-label="QR Code: ' + el.dataset.url + '"><rect x="-2" y="-2" width="' + (n + 4) + '" height="' + (n + 4) + '" fill="#fff"/><path fill="#333674" d="' + d + '"/></svg>';
});
</script>
</body>
</html>
