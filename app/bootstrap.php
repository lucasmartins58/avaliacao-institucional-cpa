<?php
declare(strict_types=1);

require __DIR__ . '/questionarios.php';

if (!is_file(__DIR__ . '/config.php')) {
    http_response_code(500);
    exit('Sistema não configurado: copie app/config.example.php para app/config.php e rode tools/install.php.');
}
$CFG = require __DIR__ . '/config.php';
date_default_timezone_set($CFG['fuso'] ?? 'America/Sao_Paulo');
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');

// Caminho web da raiz do sistema (funciona em subpasta, ex.: /cpa)
$script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
$dir = rtrim(dirname($script), '/');
if (basename($dir) === 'admin') $dir = rtrim(dirname($dir), '/');
define('BASE', $dir);

/**
 * Falha grave: grava o detalhe técnico em app/data/erros.log (protegido) e mostra uma página simples,
 * com o tipo do problema, sem expor senhas nem caminhos do servidor.
 */
function falha(Throwable $e): void {
    $msg = $e->getMessage();
    $cod = $e instanceof PDOException ? (string)($e->errorInfo[1] ?? $e->getCode()) : '';
    $dica = match (true) {
        in_array($cod, ['1045', '1044', '1698'], true) => 'O banco recusou o usuário ou a senha. Confira "usuario" e "senha" em cpa/app/config.php.',
        $cod === '1049' => 'O banco informado não existe. Confira "nome" em cpa/app/config.php.',
        in_array($cod, ['2002', '2005', '2006'], true) => 'Não foi possível alcançar o servidor do banco. Confira "host" em cpa/app/config.php (na Hostinger é localhost).',
        $cod === '1146' => 'O banco está vazio: importe o arquivo cpa_instalacao.sql pelo phpMyAdmin.',
        default => 'Erro interno. O detalhe foi registrado em cpa/app/data/erros.log.',
    };
    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    @file_put_contents("$dir/erros.log", date('Y-m-d H:i:s') . ' [' . get_class($e) . " $cod] " . $msg . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n", FILE_APPEND | LOCK_EX);
    if (!headers_sent()) { http_response_code(503); header('Content-Type: text/html; charset=UTF-8'); }
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>CPA IES — indisponível</title>'
       . '<div style="font:16px/1.5 system-ui,sans-serif;max-width:560px;margin:12vh auto;padding:0 16px;color:#1e293b">'
       . '<h1 style="color:#333674;font-size:1.4rem">Avaliação temporariamente indisponível</h1>'
       . '<p>Estamos ajustando o sistema. Tente novamente em alguns minutos.</p>'
       . '<p style="color:#64748b;font-size:.85rem;border-top:1px solid #e2e8f0;padding-top:12px">Para a equipe de TI: ' . htmlspecialchars($dica) . ($cod !== '' ? ' (código ' . htmlspecialchars($cod) . ')' : '') . '</p></div>';
    exit;
}
set_exception_handler('falha');

function db(): PDO {
    static $pdo;
    global $CFG;
    if (!$pdo) {
        $c = $CFG['db'];
        $pdo = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['nome']};charset=utf8mb4", $c['usuario'], $c['senha'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    }
    return $pdo;
}
function q(string $sql, array $p = []): PDOStatement { $st = db()->prepare($sql); $st->execute($p); return $st; }

/* ---------- sessão ---------- */
session_name('cpa_ies');
session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off'),
    'path' => BASE . '/',
]);
session_start();

header('Content-Type: text/html; charset=UTF-8');
header('X-Frame-Options: DENY');

/** Garante UTF-8 em tudo que chega de formulários/URL (converte se vier em Windows-1252/Latin-1). */
function utf8($v) {
    if (is_array($v)) return array_map('utf8', $v);
    if (!is_string($v)) return $v;
    if (!mb_check_encoding($v, 'UTF-8')) $v = mb_convert_encoding($v, 'UTF-8', 'Windows-1252');
    return $v;
}
$_POST = utf8($_POST);
$_GET = utf8($_GET);
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function url(string $p = ''): string { return BASE . '/' . ltrim($p, '/'); }
function redirect(string $p): void { header('Location: ' . url($p)); exit; }
function flash(?string $msg = null, string $tipo = 'ok'): ?array {
    if ($msg !== null) { $_SESSION['flash'] = [$tipo, $msg]; return null; }
    $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f;
}
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function csrf_campo(): string { return '<input type="hidden" name="csrf" value="' . csrf() . '">'; }
function csrf_ok(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Sessão expirada. Volte e tente novamente.');
    }
}
function ip(): string { return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'; }

/* ---------- configuração em banco ---------- */
function &cfg_cache(): array {
    static $cache;
    $cache ??= q('SELECT chave, valor FROM config')->fetchAll(PDO::FETCH_KEY_PAIR);
    return $cache;
}
function cfg(string $k, ?string $padrao = null): ?string { return cfg_cache()[$k] ?? $padrao; }
function cfg_set(string $k, string $v): void {
    q('INSERT INTO config (chave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)', [$k, $v]);
    $c = &cfg_cache(); $c[$k] = $v; // a mesma requisição já enxerga o valor novo
}
/** 'antes' | 'aberto' | 'encerrado' */
function situacao_coleta(): string {
    $agora = date('Y-m-d H:i:s');
    if ($agora < cfg('inicio', '2000-01-01 00:00:00')) return modo_teste() ? 'aberto' : 'antes';
    if ($agora > cfg('fim', '2100-01-01 00:00:00')) return 'encerrado';
    return 'aberto';
}
/** Texto mostrado no portal e no login (QR Codes) depois do prazo. */
const MSG_ENCERRADA = 'O prazo para responder à Avaliação Institucional (CPA 26.2) se encerrou. Obrigado a todos que participaram! Fique atento(a) à divulgação dos resultados pela CPA no site da instituição.';
/** Modo de teste: libera o acesso antes da abertura oficial (sem efeito depois que a coleta começa). */
function modo_teste(): bool { return cfg('modo_teste') === '1' && date('Y-m-d H:i:s') < cfg('inicio', '2000-01-01'); }
function data_br(string $dt, bool $hora = false): string { return date($hora ? 'd/m/Y H:i' : 'd/m/Y', strtotime($dt)); }

/* ---------- limite de tentativas ---------- */
function bloqueado(): bool {
    global $CFG;
    q('DELETE FROM tentativas_login WHERE criado_em < NOW() - INTERVAL 1 DAY');
    $n = (int)q('SELECT COUNT(*) FROM tentativas_login WHERE ip = ? AND criado_em > NOW() - INTERVAL 10 MINUTE', [ip()])->fetchColumn();
    return $n >= ($CFG['limite_tentativas'] ?? 40);
}
function registrar_falha(): void { q('INSERT INTO tentativas_login (ip, criado_em) VALUES (?, NOW())', [ip()]); }

/* ---------- normalizações ---------- */
function so_digitos(string $s): string { return preg_replace('/\D/', '', $s); }
function chave_matricula(string $s): string { return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $s)); }

/* ---------- participante logado ---------- */
function participante(): ?array { return $_SESSION['participante'] ?? null; }
function exige_participante(): array {
    $p = participante();
    if (!$p) redirect('index.php');
    return $p;
}

/* ---------- layout ---------- */
function cabecalho(string $titulo, string $classe = ''): void {
    $base = BASE; ?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($titulo) ?> · CPA IES</title>
<link rel="icon" href="<?= $base ?>/assets/img/favicon.svg?v=2" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=PT+Sans:ital,wght@0,400;0,700;1,400&family=PT+Serif:wght@700&display=swap">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="<?= $base ?>/assets/css/app.css?v=5">
</head>
<body class="<?= h($classe) ?>">
<?php }

function topo(?string $direita = null): void {
    if (modo_teste()) echo '<div style="background:#fbbf24;color:#422006;text-align:center;font-weight:700;font-size:.85rem;padding:6px 12px"><i class="fa-solid fa-flask"></i> MODO DE TESTE — respostas enviadas agora serão apagadas antes da abertura oficial</div>'; ?>
<header class="topo">
  <div class="topo-in">
    <a class="marca" href="<?= url('index.php') ?>">
      <img src="<?= url('assets/img/logo-cpa.svg?v=2') ?>" alt="" width="44" height="44">
      <span><strong>CPA</strong> IES<small>Comissão Própria de Avaliação</small></span>
    </a>
    <?php if ($direita) echo $direita; ?>
  </div>
</header>
<?php }

function mensagens(): void {
    if ($f = flash()) echo '<div class="aviso aviso-' . h($f[0]) . '" role="status">' . h($f[1]) . '</div>';
}

function rodape(): void { ?>
<footer class="rodape">
  <p>Instituição de Ensino Superior (IES) · Comissão Própria de Avaliação · <?= h($GLOBALS['CFG']['semestre'] ?? '') ?></p>
  <p class="rodape-sigilo"><i class="fa-solid fa-lock"></i> Suas respostas são armazenadas sem identificação e analisadas apenas de forma agregada.</p>
</footer>
</body>
</html>
<?php }

/* ---------- contas de teste ---------- */
// Identificadores fictícios (não existem nas listas). Só entram com o modo de teste ligado.
const CONTAS_TESTE = [
    'discente' => 'TESTE.CPA',
    'docente' => 'teste.docente@exemplo.edu.br',
    'colaborador' => '000.000.000-00',
];
/** null = não é conta de teste; false = é, mas o modo de teste está desligado; array = sessão do participante de teste. */
function conta_teste(string $perfil, string $valor) {
    $ok = match ($perfil) {
        'discente' => chave_matricula($valor) === chave_matricula(CONTAS_TESTE['discente']),
        'docente' => strtolower(trim($valor)) === CONTAS_TESTE['docente'],
        default => so_digitos($valor) === so_digitos(CONTAS_TESTE['colaborador']),
    };
    if (!$ok) return null;
    if (!modo_teste()) return false;
    if ($perfil === 'discente') {
        $curso = q('SELECT id, nome FROM cursos WHERE id = ?', [(int)cfg('teste_curso', '0')])->fetch()
              ?: q("SELECT id, nome FROM cursos WHERE nome = 'Direito'")->fetch();
        return ['perfil' => 'discente', 'sujeito' => 'teste:discente', 'nome' => 'Estudante Teste', 'teste' => true,
                'curso_id' => (int)$curso['id'], 'curso' => $curso['nome'], 'periodo' => (int)cfg('teste_periodo', '2')];
    }
    if ($perfil === 'docente') return ['perfil' => 'docente', 'sujeito' => 'teste:docente', 'nome' => 'Docente Teste', 'docente_id' => 0, 'duplo' => false, 'teste' => true];
    return ['perfil' => 'colaborador', 'sujeito' => 'teste:colaborador', 'nome' => 'Colaborador Teste', 'teste' => true];
}

/* ---------- LGPD: pseudonimização de quem participou ---------- */
/** Chave secreta (arquivo protegido em app/data). Sem ela não é possível ligar o código à pessoa. */
function chave_sigilo(): string {
    static $k;
    if ($k) return $k;
    $arq = __DIR__ . '/data/.chave_sigilo';
    if (!is_dir(dirname($arq))) mkdir(dirname($arq), 0750, true);
    if (!is_file($arq)) file_put_contents($arq, bin2hex(random_bytes(32)), LOCK_EX);
    return $k = trim((string)file_get_contents($arq));
}
/** Código guardado em `participacoes` no lugar da matrícula / e-mail / CPF (HMAC-SHA256, irreversível). */
function sujeito_id(string $identificador): string {
    if (str_starts_with($identificador, 'teste:')) return $identificador; // contas fictícias de teste
    return 'h:' . substr(hash_hmac('sha256', $identificador, chave_sigilo()), 0, 32);
}

/* ---------- correções de cadastro pedidas pela CPA (cada etapa roda uma única vez em cada banco) ---------- */
// Professores que estavam só como colaboradores passam a responder SÓ como docentes
// (e-mail institucional na AIG Docente) e saem da lista de colaboradores.
const CORRECOES_DOCENTES = [
    // 'correcao_docentes_2010' => ['Fulano de Tal' => 'fulano.tal@exemplo.edu.br'],
];
function aplicar_correcoes(): void {
    foreach (CORRECOES_DOCENTES as $marca => $lista) {
        try {
            if (cfg($marca) === '1') continue;
            $pdo = db();
            $pdo->beginTransaction();
            foreach ($lista as $nome => $email) {
                $d = q('SELECT id, cpf FROM docentes WHERE nome = ?', [$nome])->fetch();
                if (!$d) continue;
                q('UPDATE docentes SET email = ?, acesso = 1 WHERE id = ?', [$email, $d['id']]);
                if ($d['cpf']) q('DELETE FROM colaboradores WHERE cpf = ?', [$d['cpf']]);
            }
            cfg_set($marca, '1');
            $pdo->commit();
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            @file_put_contents(__DIR__ . '/data/erros.log', date('Y-m-d H:i:s') . " [$marca] " . $e->getMessage() . "\n", FILE_APPEND);
        }
    }
}
if (is_file(__DIR__ . '/config.php')) aplicar_correcoes();

// Trocas de professor por horário atualizado: [curso, período, componente, professor que sai, professor que entra].
// As avaliações já feitas continuam com o professor que saiu; quem avaliou volta a ter o novo professor pendente.
const CORRECOES_OFERTAS = [
    // 'correcao_psico_0309' => [['Psicologia', 4, 'NOME DO COMPONENTE', 'Professor que sai', 'Professor que entra']],
];
function aplicar_trocas(): void {
    foreach (CORRECOES_OFERTAS as $marca => $lista) {
        try {
            if (cfg($marca) === '1') continue;
            $pdo = db();
            $pdo->beginTransaction();
            foreach ($lista as [$curso, $per, $comp, $de, $para]) {
                $o = q('SELECT o.id FROM ofertas o JOIN cursos c ON c.id = o.curso_id JOIN docentes d ON d.id = o.docente_id
                        WHERE c.nome = ? AND o.periodo = ? AND o.componente = ? AND d.nome = ?', [$curso, $per, $comp, $de])->fetchColumn();
                $novo = q('SELECT id FROM docentes WHERE nome = ?', [$para])->fetchColumn();
                if (!$o || !$novo) continue;
                q("DELETE FROM participacoes WHERE questionario = 'ADD' AND oferta_id = ?", [$o]); // respostas mantêm o docente_id antigo
                q('UPDATE ofertas SET docente_id = ? WHERE id = ?', [$novo, $o]);
            }
            cfg_set($marca, '1');
            $pdo->commit();
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            @file_put_contents(__DIR__ . '/data/erros.log', date('Y-m-d H:i:s') . " [$marca] " . $e->getMessage() . "\n", FILE_APPEND);
        }
    }
}
if (is_file(__DIR__ . '/config.php')) aplicar_trocas();

// Alunos em período errado na planilha: matrícula => [período certo, turma certa].
const CORRECOES_ALUNOS = [
    // 'correcao_biomed_1p' => ['26.2.V.X.000' => [2, 'X.2P00']],
];
function aplicar_alunos(): void {
    foreach (CORRECOES_ALUNOS as $marca => $lista) {
        try {
            if (cfg($marca) === '1') continue;
            foreach ($lista as $mat => [$per, $turma]) q('UPDATE alunos SET periodo = ?, turma = ? WHERE matricula = ?', [$per, $turma, $mat]);
            cfg_set($marca, '1');
        } catch (Throwable $e) {
            @file_put_contents(__DIR__ . '/data/erros.log', date('Y-m-d H:i:s') . " [$marca] " . $e->getMessage() . "\n", FILE_APPEND);
        }
    }
}
if (is_file(__DIR__ . '/config.php')) aplicar_alunos();

// Ajustes de configuração pedidos pela CPA (uma vez em cada banco; depois vale o que for salvo no painel).
const CORRECOES_CONFIG = [
    'correcao_prazo_3010' => ['fim' => '2026-10-30 23:59:59'], // prazo da CPA 26.2 prorrogado de 28/10 para 30/10 (29/10/2026)
];
function aplicar_config(): void {
    foreach (CORRECOES_CONFIG as $marca => $lista) {
        try {
            if (cfg($marca) === '1') continue;
            foreach ($lista as $chave => $valor) cfg_set($chave, $valor);
            cfg_set($marca, '1');
        } catch (Throwable $e) {
            @file_put_contents(__DIR__ . '/data/erros.log', date('Y-m-d H:i:s') . " [$marca] " . $e->getMessage() . "\n", FILE_APPEND);
        }
    }
}
if (is_file(__DIR__ . '/config.php')) aplicar_config();

/* ---------- ADD: uma avaliação por disciplina ---------- */
// A CPA 26.2 foi coletada com uma avaliação por professor na turma (o aluno via só o nome).
// A partir da edição seguinte o aluno avalia cada disciplina do professor. O banco que já tem
// respostas da 26.2 continua no modo antigo até o "Resetar avaliações" da próxima edição.
function add_por_disciplina(): bool { return cfg('add_modo') !== 'professor'; }
/** Um item da ADD por linha (curso_id, periodo, docente_id, oferta_id, componentes): cada disciplina, ou cada professor na turma no modo antigo. */
function itens_add(): string {
    return add_por_disciplina() ? '(SELECT curso_id, periodo, docente_id, id AS oferta_id, componente AS componentes FROM ofertas)' : 'turma_docentes';
}
function definir_modo_add(): void {
    try {
        if (cfg('add_modo') !== null) return;
        cfg_set('add_modo', q("SELECT 1 FROM participacoes WHERE questionario = 'ADD' LIMIT 1")->fetchColumn() ? 'professor' : 'disciplina');
    } catch (Throwable $e) {
        @file_put_contents(__DIR__ . '/data/erros.log', date('Y-m-d H:i:s') . ' [add_modo] ' . $e->getMessage() . "\n", FILE_APPEND);
    }
}
if (is_file(__DIR__ . '/config.php')) definir_modo_add();

/** Exclui o(a) docente: sai das disciplinas, as avaliações ADD dele(a) são descartadas e o controle da AIG Docente some
 *  (a resposta da AIG, anônima, continua nos resultados). Devolve [disciplinas, avaliações ADD]. Quem chama abre a transação. */
function excluir_docente(int $id): array {
    q("DELETE p FROM participacoes p JOIN ofertas o ON o.id = p.oferta_id WHERE p.questionario = 'ADD' AND o.docente_id = ?", [$id]);
    $nAval = q("DELETE FROM respostas WHERE questionario = 'ADD' AND docente_id = ?", [$id])->rowCount(); // itens saem junto (ON DELETE CASCADE)
    $nOf = q('DELETE FROM ofertas WHERE docente_id = ?', [$id])->rowCount();
    q("DELETE FROM participacoes WHERE questionario = 'AIG_DOC' AND sujeito = ?", [sujeito_id('doc:' . $id)]);
    q('DELETE FROM docentes WHERE id = ?', [$id]);
    return [$nOf, $nAval];
}

// Limpeza da lista de docentes pedida pela CPA em 29/10/2026 (professores que não estão em nenhum horário de 2026.2).
const LIMPEZA_DOCENTES = [
    // 'limpeza_docentes_2910' => ['excluir' => ['Nome'], 'colaborador' => ['Nome'], 'se_nao_respondeu' => ['Nome']],
];
function aplicar_limpeza(): void {
    foreach (LIMPEZA_DOCENTES as $marca => $grupos) {
        try {
            if (cfg($marca) === '1') continue;
            $pdo = db();
            $pdo->beginTransaction();
            $ids = fn(string $nome) => q('SELECT id, cpf FROM docentes WHERE nome = ?', [$nome])->fetchAll();
            foreach ($grupos['excluir'] as $nome) foreach ($ids($nome) as $d) excluir_docente((int)$d['id']);
            foreach ($grupos['colaborador'] as $nome) foreach ($ids($nome) as $d) {
                if ($d['cpf'] && !q('SELECT 1 FROM colaboradores WHERE cpf = ?', [$d['cpf']])->fetchColumn())
                    q('INSERT INTO colaboradores (nome, cpf) VALUES (?, ?)', [$nome, $d['cpf']]);
                excluir_docente((int)$d['id']);
            }
            foreach ($grupos['se_nao_respondeu'] as $nome) foreach ($ids($nome) as $d)
                if (!q("SELECT 1 FROM participacoes WHERE questionario = 'AIG_DOC' AND sujeito = ?", [sujeito_id('doc:' . $d['id'])])->fetchColumn())
                    excluir_docente((int)$d['id']);
            cfg_set($marca, '1');
            $pdo->commit();
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            @file_put_contents(__DIR__ . '/data/erros.log', date('Y-m-d H:i:s') . " [$marca] " . $e->getMessage() . "\n", FILE_APPEND);
        }
    }
}
if (is_file(__DIR__ . '/config.php')) aplicar_limpeza();
