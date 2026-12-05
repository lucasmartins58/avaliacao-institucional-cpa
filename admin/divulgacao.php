<?php
require __DIR__ . '/../app/admin.php';
exige_admin('divulgacao');

$raiz = url_publica();
$perfis = [
    'discente' => ['Discente', 'Estudantes', 'fa-user-graduate'],
    'docente' => ['Docente', 'Professores', 'fa-chalkboard-user'],
    'colaborador' => ['Colaboradores', 'Corpo técnico-administrativo', 'fa-users-gear'],
];
$local = (bool)preg_match('/localhost|127\.0\.0\.1/', $raiz);

adm_cabecalho('QR Codes e site'); ?>
<h1>Divulgação</h1>
<?php if ($local): ?>
  <div class="aviso aviso-alerta"><b>Atenção:</b> os links abaixo apontam para <code><?= h($raiz) ?></code> (este computador). Defina o endereço definitivo em <a href="<?= url('admin/flyer.php') ?>">Flyer para impressão</a> antes de imprimir qualquer QR Code.</div>
<?php endif; ?>

<section class="painel" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
  <div><h2 style="margin:0">Flyer para impressão</h2><p class="sub" style="margin:0">Cartaz A4, folha por perfil ou filipetas para recortar — com os QR Codes.</p></div>
  <a class="botao" href="<?= url('admin/flyer.php') ?>"><i class="fa-solid fa-print"></i> Montar flyer</a>
</section>

<section class="painel">
  <h2>QR Codes de acesso</h2>
  <p class="sub">Cada QR leva direto à tela de acesso do perfil. Baixe em PNG para cartazes e slides.</p>
  <div class="qr-grade">
    <?php foreach ($perfis as $k => [$tit, $sub]): $link = link_perfil($k); ?>
    <div class="qr-caixa cartao">
      <h3><?= h($tit) ?></h3>
      <canvas class="qr" data-url="<?= h($link) ?>" data-nome="qr-cpa-<?= $k ?>" width="220" height="220" aria-label="QR Code <?= h($tit) ?>"></canvas>
      <p class="pequeno" style="word-break:break-all"><a href="<?= h($link) ?>" target="_blank" rel="noopener"><?= h($link) ?></a></p>
      <button class="botao pequeno baixar-qr" type="button"><i class="fa-solid fa-download"></i> Baixar PNG</button>
    </div>
    <?php endforeach; ?>
  </div>
</section>

<section class="painel">
  <h2>Trecho para o site (avaliacao-institucional.html)</h2>
  <p class="sub">Substitui o bloco <code>&lt;div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-6"&gt;</code> da seção <b>#responder</b>: os três cartões ficam clicáveis e com QR Code embutido (SVG, não precisa enviar imagens).</p>
  <textarea id="trecho" readonly style="font-family:ui-monospace,Consolas,monospace;font-size:.78rem;min-height:240px"></textarea>
  <div style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap">
    <button class="botao pequeno" type="button" id="copiar"><i class="fa-regular fa-copy"></i> Copiar trecho</button>
    <span id="copiado" class="mudo pequeno" aria-live="polite"></span>
  </div>
</section>

<section class="painel">
  <h2>Logo CPA IES</h2>
  <p class="sub">Selo da CPA nas cores da instituição (azul #333674, vermelho #C8102E).</p>
  <div style="display:flex;gap:24px;align-items:center;flex-wrap:wrap">
    <img src="<?= url('assets/img/logo-cpa.svg?v=2') ?>" alt="Logo CPA IES" width="180" height="180">
    <div style="display:flex;flex-direction:column;gap:8px">
      <a class="botao pequeno secundario" href="<?= url('assets/img/logo-cpa.svg?v=2') ?>" download>Logo em SVG (vetorial)</a>
      <button class="botao pequeno secundario" type="button" id="logo-png" data-src="<?= url('assets/img/logo-cpa.svg?v=2') ?>">Logo em PNG 2048px (fundo transparente)</button>    </div>
  </div>
</section>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcode-generator/1.4.4/qrcode.min.js"></script>
<script>
(function () {
  var AZUL = '#333674';
  function gera(url) { var q = qrcode(0, 'M'); q.addData(url); q.make(); return q; }
  function desenha(canvas, q, px) {
    var n = q.getModuleCount(), m = 4, cel = Math.floor(px / (n + 2 * m));
    canvas.width = canvas.height = cel * (n + 2 * m);
    var c = canvas.getContext('2d'); c.fillStyle = '#fff'; c.fillRect(0, 0, canvas.width, canvas.height); c.fillStyle = AZUL;
    for (var r = 0; r < n; r++) for (var k = 0; k < n; k++) if (q.isDark(r, k)) c.fillRect((k + m) * cel, (r + m) * cel, cel, cel);
  }
  function baixa(canvas, nome) { var a = document.createElement('a'); a.download = nome + '.png'; a.href = canvas.toDataURL('image/png'); a.click(); }
  function svg(q) {
    var n = q.getModuleCount(), d = '';
    for (var r = 0; r < n; r++) for (var k = 0; k < n; k++) if (q.isDark(r, k)) d += 'M' + k + ' ' + r + 'h1v1h-1z';
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="-2 -2 ' + (n + 4) + ' ' + (n + 4) + '" class="w-44 h-44 mx-auto" role="img" aria-label="QR Code"><rect x="-2" y="-2" width="' + (n + 4) + '" height="' + (n + 4) + '" fill="#fff"/><path fill="' + AZUL + '" d="' + d + '"/></svg>';
  }

  var cards = <?= json_encode(array_map(fn($k, $v) => ['k' => $k, 't' => $v[0], 's' => $v[1], 'i' => $v[2], 'u' => link_perfil($k)], array_keys($perfis), $perfis)) ?>;
  [].forEach.call(document.querySelectorAll('canvas.qr'), function (cv) {
    var q = gera(cv.dataset.url); desenha(cv, q, 220);
    cv.parentNode.querySelector('.baixar-qr').addEventListener('click', function () {
      var big = document.createElement('canvas'); desenha(big, q, 1200); baixa(big, cv.dataset.nome);
    });
  });

  var html = '<div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-6">\n';
  cards.forEach(function (c, i) {
    html += '\n    <!-- ===== ' + c.t.toUpperCase() + ' ===== -->\n' +
      '    <div class="bg-white rounded-3xl border-t-4 border-marca-azul shadow-md overflow-hidden flex flex-col text-center" data-aos="fade-up"' + (i ? ' data-aos-delay="' + (i * 80) + '"' : '') + '>\n' +
      '        <a href="' + c.u + '" target="_blank" rel="noopener" class="p-6 pb-3 block">\n' +
      '            <div class="w-16 h-16 rounded-2xl bg-marca-azul/10 text-marca-azul flex items-center justify-center text-3xl mx-auto mb-4"><i class="fa-solid ' + c.i + '"></i></div>\n' +
      '            <h3 class="font-display text-2xl font-black text-marca-azul">' + c.t + '</h3>\n' +
      '            <p class="text-slate-500 text-sm mt-1">' + c.s + '</p>\n' +
      '        </a>\n' +
      '        <div class="px-6">\n            ' + svg(gera(c.u)) + '\n' +
      '            <p class="text-slate-400 text-xs mt-3"><i class="fa-solid fa-mobile-screen-button mr-1"></i>Aponte a câmera do celular</p>\n        </div>\n' +
      '        <div class="p-6 mt-auto">\n' +
      '            <a href="' + c.u + '" target="_blank" rel="noopener noreferrer" class="inline-flex items-center justify-center gap-2 w-full bg-marca-azul hover:bg-marca-marinho text-white font-bold py-3 px-6 rounded-full transition-all">Responder <i class="fa-solid fa-arrow-right"></i></a>\n' +
      '        </div>\n    </div>\n';
  });
  html += '\n</div>';
  var ta = document.getElementById('trecho'); ta.value = html;
  document.getElementById('copiar').addEventListener('click', function () {
    ta.select();
    (navigator.clipboard ? navigator.clipboard.writeText(html) : Promise.resolve(document.execCommand('copy')))
      .then(function () { document.getElementById('copiado').textContent = 'Copiado!'; });
  });

  document.getElementById('logo-png').addEventListener('click', function () {
    var img = new Image(); img.onload = function () {
      var cv = document.createElement('canvas'); cv.width = cv.height = 2048;
      cv.getContext('2d').drawImage(img, 0, 0, 2048, 2048); baixa(cv, 'logo-cpa');
    }; img.src = this.dataset.src;
  });
})();
</script>
<?php adm_rodape();
