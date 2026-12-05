<?php
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/graficos.php';

/* ---------- permissões da comissão ---------- */
// Áreas que podem ser liberadas por usuário. "Administrador" tem todas + gerencia usuários.
const PERMISSOES = [
    'painel' => 'Painel geral (acompanhamento da adesão)',
    'participacao' => 'Participação por curso e período',
    'resultados' => 'Resultados por questão (inclui exportar respostas)',
    'docentes' => 'ADD por docente (resultados individuais dos professores)',
    'comentarios' => 'Comentários abertos',
    'publicar' => 'Divulgar resultados na página pública',
    'cadastros' => 'Cadastros (alunos, docentes, colaboradores, disciplinas)',
    'divulgacao' => 'QR Codes, flyer e trecho do site',
    'configuracoes' => 'Período de coleta, modo de teste e resetar avaliações',
];

/** Cria as colunas de perfil/permissões se o banco ainda não tiver (servidor se atualiza sozinho). */
function migrar_admins(): void {
    static $feito = false;
    if ($feito) return;
    $feito = true;
    $cols = q('SHOW COLUMNS FROM admins')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('nivel', $cols, true)) db()->exec("ALTER TABLE admins ADD COLUMN nivel VARCHAR(10) NOT NULL DEFAULT 'admin' AFTER senha_hash");
    if (!in_array('permissoes', $cols, true)) db()->exec("ALTER TABLE admins ADD COLUMN permissoes VARCHAR(255) NOT NULL DEFAULT '' AFTER nivel");
}

/** Usuário logado, sempre relido do banco (mudanças de acesso valem na hora). */
function admin(): ?array {
    static $a = false;
    if ($a !== false) return $a;
    if (empty($_SESSION['admin']['id'])) return $a = null;
    migrar_admins();
    $r = q('SELECT id, usuario, nome, nivel, permissoes FROM admins WHERE id = ?', [$_SESSION['admin']['id']])->fetch();
    if (!$r) { unset($_SESSION['admin']); return $a = null; }
    $r['id'] = (int)$r['id'];
    $r['perms'] = $r['nivel'] === 'admin' ? array_keys(PERMISSOES) : array_values(array_intersect(explode(',', $r['permissoes']), array_keys(PERMISSOES)));
    return $a = $r;
}
function eh_administrador(): bool { return (admin()['nivel'] ?? '') === 'admin'; }
function pode(string $perm): bool { return in_array($perm, admin()['perms'] ?? [], true); }

const ABAS = [
    'index.php' => ['fa-chart-pie', 'Painel', 'painel'],
    'participacao.php' => ['fa-list-check', 'Participação', 'participacao'],
    'resultados.php' => ['fa-square-poll-horizontal', 'Resultados', 'resultados'],
    'docentes.php' => ['fa-chalkboard-user', 'ADD por docente', 'docentes'],
    'comentarios.php' => ['fa-comments', 'Comentários', 'comentarios'],
    'publicar.php' => ['fa-bullhorn', 'Divulgar resultados', 'publicar'],
    'cadastros.php' => ['fa-database', 'Cadastros', 'cadastros'],
    'divulgacao.php' => ['fa-qrcode', 'QR Codes e site', 'divulgacao'],
    'config.php' => ['fa-gear', 'Configurações', null], // todos (senha e login próprios); seções restritas dentro
];
/** Primeira aba que o usuário pode abrir. */
function primeira_aba(): string {
    foreach (ABAS as $arq => [, , $perm]) if ($perm === null || pode($perm)) return $arq;
    return 'config.php';
}

/** Exige login e, se informado, a permissão da área. Sem permissão: volta para uma área liberada. */
function exige_admin(?string $perm = null): array {
    $a = admin();
    if (!$a) redirect('admin/index.php');
    if ($perm !== null && !pode($perm)) {
        flash('Você não tem acesso a essa área. Fale com um administrador da CPA.', 'erro');
        redirect('admin/' . primeira_aba());
    }
    return $a;
}

function adm_cabecalho(string $titulo, bool $graficos = false): void {
    $a = admin();
    cabecalho($titulo . ' — Comissão', 'adm');
    topo('<div class="topo-acoes"><div class="quem"><b>' . h($a['nome']) . '</b>' . ($a['nivel'] === 'admin' ? 'Administrador(a) da CPA' : 'Comissão Própria de Avaliação') . '</div><a class="botao secundario pequeno" href="' . url('admin/sair.php') . '">Sair</a></div>');
    $atual = basename($_SERVER['SCRIPT_NAME']);
    echo '<nav class="abas" aria-label="Seções"><div class="abas-in">';
    foreach (ABAS as $arq => [$ic, $rot, $perm])
        if ($perm === null || pode($perm))
            echo '<a href="' . url('admin/' . $arq) . '"' . ($arq === $atual ? ' class="ativa" aria-current="page"' : '') . '><i class="fa-solid ' . $ic . '"></i> ' . $rot . '</a>';
    echo '</div></nav>';
    if ($graficos) echo '<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>';
    echo '<main>';
    mensagens();
}
function adm_rodape(): void { echo '</main>'; ?>
<div id="dica" role="tooltip" style="position:fixed;z-index:50;pointer-events:none;background:#0f172a;color:#fff;font-size:.82rem;padding:6px 10px;border-radius:8px;display:none;max-width:280px"></div>
<script>
// Dica ao passar o mouse/tocar em qualquer elemento com data-dica
(function () {
  var d = document.getElementById('dica');
  function mostra(e) { var t = e.target.closest('[data-dica]'); if (!t) { d.style.display = 'none'; return; }
    d.textContent = t.getAttribute('data-dica'); d.style.display = 'block';
    var x = (e.touches ? e.touches[0].clientX : e.clientX) + 14, y = (e.touches ? e.touches[0].clientY : e.clientY) + 14;
    d.style.left = Math.min(x, innerWidth - d.offsetWidth - 8) + 'px'; d.style.top = Math.min(y, innerHeight - d.offsetHeight - 8) + 'px'; }
  document.addEventListener('mousemove', mostra); document.addEventListener('touchstart', mostra, { passive: true });
  document.addEventListener('mouseleave', function () { d.style.display = 'none'; });
})();
// Selects de período com data-curso: mostram só os períodos que o curso escolhido tem
(function () {
  var mapa = <?= json_encode(periodos_cursos()) ?>;
  document.querySelectorAll('select[data-curso]').forEach(function (s) {
    var c = s.form && s.form.elements[s.getAttribute('data-curso')];
    if (!c) return;
    c.addEventListener('change', function () {
      var atual = s.value; s.innerHTML = '';
      (mapa[c.value] || []).forEach(function (p) { var o = new Option(p + 'º', p); o.selected = String(p) === atual; s.add(o); });
    });
  });
})();
</script>
<?php rodape(); }


/* ---------- períodos de cada curso ---------- */
/** Períodos ofertados por curso: [curso_id => [2, 4, 6, ...]] (coluna cursos.periodos, editável em Cadastros → Cursos e períodos).
 *  Curso ainda sem períodos definidos recebe os das disciplinas cadastradas (ou, sem elas, os dos alunos). */
function periodos_cursos(): array {
    static $m = null;
    if ($m !== null) return $m;
    if (!in_array('periodos', q('SHOW COLUMNS FROM cursos')->fetchAll(PDO::FETCH_COLUMN), true))
        db()->exec("ALTER TABLE cursos ADD COLUMN periodos VARCHAR(40) NOT NULL DEFAULT '' AFTER nome");
    db()->exec("UPDATE cursos c SET periodos = COALESCE(
        (SELECT GROUP_CONCAT(DISTINCT o.periodo ORDER BY o.periodo) FROM ofertas o WHERE o.curso_id = c.id),
        (SELECT GROUP_CONCAT(DISTINCT a.periodo ORDER BY a.periodo) FROM alunos a WHERE a.curso_id = c.id), '') WHERE c.periodos = ''");
    $m = [];
    foreach (q('SELECT id, periodos FROM cursos') as $c) $m[(int)$c['id']] = lista_periodos($c['periodos']);
    return $m;
}
/** "2,4,x,4,12" → [2, 4] (só 1 a 10, sem repetir, em ordem). */
function lista_periodos(string $csv): array {
    $l = array_unique(array_filter(array_map('intval', explode(',', $csv)), fn($i) => $i >= 1 && $i <= 10));
    sort($l);
    return $l;
}
/** Períodos de um curso; sem curso, todos os que existem em algum curso. */
function periodos_de(int $curso): array {
    $m = periodos_cursos();
    if ($curso) return $m[$curso] ?? [];
    $l = $m ? array_unique(array_merge(...array_values($m))) : [];
    sort($l);
    return $l;
}

/** O curso tem esse período? Se não, avisa (flash) e devolve false. */
function periodo_valido(int $curso, int $per): bool {
    if (in_array($per, periodos_de($curso), true)) return true;
    flash("Este curso não tem {$per}º período. Se ele passou a existir, marque-o em Cadastros → Cursos e períodos.", 'erro');
    return false;
}

/** Filtros comuns vindos da URL. */
function filtros(): array {
    $curso = (int)($_GET['curso'] ?? 0);
    $per = (int)($_GET['periodo'] ?? 0);
    return [
        'q' => array_key_exists($_GET['q'] ?? '', QUESTIONARIOS) ? $_GET['q'] : 'ADD',
        'curso' => $curso,
        'periodo' => in_array($per, periodos_de($curso), true) ? $per : 0, // período que o curso não tem volta para "Todos"
        'docente' => (int)($_GET['docente'] ?? 0),
    ];
}

/** Selects de filtro (curso/período/docente) */
function select_cursos(int $sel): string {
    $h = '<option value="0">Todos os cursos</option>';
    foreach (q('SELECT id, nome FROM cursos ORDER BY nome') as $c) $h .= '<option value="' . $c['id'] . '"' . ($sel === (int)$c['id'] ? ' selected' : '') . '>' . h($c['nome']) . '</option>';
    return $h;
}
function select_periodos(int $sel, int $curso = 0): string {
    $h = '<option value="0">Todos</option>';
    foreach (periodos_de($curso) as $i) $h .= "<option value=\"$i\"" . ($sel === $i ? ' selected' : '') . ">{$i}º</option>";
    return $h;
}
/** Opções de período de formulário (sem "Todos"). Com data-curso="nome do select de curso", a lista acompanha o curso escolhido. */
function opcoes_periodo(int $curso, int $sel = 0): string {
    $h = '';
    foreach (periodos_de($curso) as $i) $h .= "<option value=\"$i\"" . ($sel === $i ? ' selected' : '') . ">{$i}º</option>";
    return $h;
}


/* ---------- adesão dos docentes por curso ---------- */
const MIN_GRUPO = 5; // LGPD: grupos menores têm os números ocultos

/** Cursos de cada docente: os cursos em cujo horário (disciplinas cadastradas) ele aparece. [docente_id => ['Direito', ...]] */
function cursos_docentes(): array {
    $m = [];
    foreach (q('SELECT DISTINCT o.docente_id, c.nome FROM ofertas o JOIN cursos c ON c.id = o.curso_id ORDER BY c.nome') as $r) $m[(int)$r['docente_id']][] = $r['nome'];
    return $m;
}

/** Por curso: [curso => [professores, responderam]] + total geral (cada professor uma vez).
 *  Só números: cada professor é comparado pelo código pseudônimo (o mesmo do login), nunca se guarda ou mostra quem respondeu.
 *  Quem dá aula em mais de um curso conta em cada um deles. */
function adesao_docentes(): array {
    $feitos = array_flip(q("SELECT sujeito FROM participacoes WHERE questionario = 'AIG_DOC'")->fetchAll(PDO::FETCH_COLUMN));
    $cursos = cursos_docentes();
    $porCurso = []; $tot = $resp = 0;
    foreach (q('SELECT id FROM docentes WHERE acesso = 1 AND email IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN) as $id) {
        if (!isset($cursos[(int)$id])) continue; // fora dos horários do semestre: não entra na contagem
        $ok = (int)isset($feitos[sujeito_id('doc:' . $id)]);
        $tot++; $resp += $ok;
        foreach ($cursos[(int)$id] as $c) {
            $porCurso[$c] ??= [0, 0];
            $porCurso[$c][0]++; $porCurso[$c][1] += $ok;
        }
    }
    ksort($porCurso);
    return ['cursos' => $porCurso, 'total' => [$tot, $resp]];
}

function tabela_adesao_docentes(): string {
    $a = adesao_docentes(); [$tot, $resp] = $a['total'];
    $h = '<section class="painel"><h2>Docentes que responderam, por curso</h2>'
       . '<p class="sub">Professores com acesso à AIG Docente, contados em cada curso em cujo horário de aulas do semestre aparecem. Quem leciona em mais de um curso conta em cada um deles; por isso o total geral conta cada professor uma vez só. Somente números — o sistema não mostra quem respondeu.</p>'
       . '<div class="tabela-rolagem"><table class="tab"><thead><tr><th>Curso</th><th class="num">Professores</th><th>Responderam</th><th class="num">Faltam</th></tr></thead><tbody>';
    foreach ($a['cursos'] as $c => [$t, $ok]) {
        $h .= '<tr><td>' . h($c) . '</td><td class="num">' . n($t) . '</td>';
        $h .= $t < MIN_GRUPO
            ? '<td colspan="2" class="mudo pequeno">Menos de ' . MIN_GRUPO . ' professores — números ocultos</td>'
            : '<td class="num" style="text-align:left"><span class="barra-mini"><i style="width:' . round(100 * $ok / $t) . '%"></i></span>' . n($ok) . ' · ' . pct($ok, $t) . '</td><td class="num">' . n($t - $ok) . '</td>';
        $h .= '</tr>';
    }
    return $h . '</tbody><tfoot><tr><th>Total geral (cada professor uma vez)</th><th class="num">' . n($tot) . '</th><th class="num" style="text-align:left">' . n($resp) . ' · ' . pct($resp, $tot) . '</th><th class="num">' . n($tot - $resp) . '</th></tr></tfoot></table></div></section>';
}

/* ---------- CSV ---------- */
function csv_saida(string $nome, array $cab, iterable $linhas): void {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $nome . '"');
    $f = fopen('php://output', 'w');
    fwrite($f, "\xEF\xBB\xBF"); // BOM para o Excel abrir acentos corretamente
    fputcsv($f, $cab, ';');
    foreach ($linhas as $l) fputcsv($f, $l, ';');
    fclose($f);
    exit;
}

/** Endereço público do sistema (usado nos QR Codes). Prioridade: definido no painel > app/config.php > endereço atual. */
function url_publica(): string {
    global $CFG;
    $u = cfg('url_publica') ?: ($CFG['url_publica'] ?? '');
    if (!$u) {
        $https = ($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off';
        $u = ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . BASE;
    }
    return rtrim($u, '/');
}
const ATALHOS = ['discente' => 'discentes', 'docente' => 'docentes', 'colaborador' => 'colaboradores'];
/** Endereço curto de cada perfil (pastas discentes/, docentes/, colaboradores/ redirecionam para o login). */
function link_perfil(string $perfil): string { return url_publica() . '/' . ATALHOS[$perfil]; }

/** Login da comissão: e-mail ou letras/números/ponto/hífen, 3 a 60 caracteres (minúsculas). */
const USUARIO_VALIDO = '/^[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}$|^[a-z0-9._-]{3,60}$/';

/** Nome curto de cada área (lista de usuários). */
const ROTULO_CURTO = [
    'painel' => 'Painel', 'participacao' => 'Participação', 'resultados' => 'Resultados', 'docentes' => 'ADD por docente',
    'comentarios' => 'Comentários', 'publicar' => 'Divulgar resultados', 'cadastros' => 'Cadastros',
    'divulgacao' => 'QR Codes e site', 'configuracoes' => 'Período/testes',
];

/** Lê perfil e áreas marcadas no formulário: ['admin'|'padrao', 'perm1,perm2']. */
function acesso_do_post(): array {
    $nivel = ($_POST['nivel'] ?? '') === 'admin' ? 'admin' : 'padrao';
    $perms = $nivel === 'admin' ? [] : array_values(array_intersect(array_keys(PERMISSOES), (array)($_POST['perms'] ?? [])));
    return [$nivel, implode(',', $perms)];
}

/** Escolha de perfil + caixinhas de áreas (criar e editar usuário). */
function campos_acesso(string $pref, string $nivel, array $marcadas): string {
    $h = '<div class="campo"><span class="rotulo pequeno">Perfil</span><div class="chips">';
    foreach (['padrao' => 'Acesso personalizado', 'admin' => 'Administrador (acesso total)'] as $v => $rot)
        $h .= '<label class="chip"><input type="radio" name="nivel" value="' . $v . '"' . ($nivel === $v ? ' checked' : '') . '><span>' . $rot . '</span></label>';
    $h .= '</div></div><fieldset class="perms campo" style="border:1px solid var(--linha);border-radius:12px;padding:10px 14px' . ($nivel === 'admin' ? ';display:none' : '') . '">'
        . '<legend class="rotulo pequeno" style="padding:0 6px">Pode acessar</legend>'
        . '<div style="display:grid;gap:6px;grid-template-columns:repeat(auto-fit,minmax(280px,1fr))">';
    foreach (PERMISSOES as $k => $rot)
        $h .= '<label class="pequeno" style="display:flex;gap:8px;align-items:flex-start"><input type="checkbox" name="perms[]" value="' . $k . '"' . (in_array($k, $marcadas, true) ? ' checked' : '') . ' id="' . h($pref . '_' . $k) . '"> <span>' . h($rot) . '</span></label>';
    return $h . '</div></fieldset>';
}
