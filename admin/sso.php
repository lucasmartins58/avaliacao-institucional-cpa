<?php
// Entrada da comissão pelo Q-Painel (login único): recebe o token, confere e entra com o login de mesmo e-mail.
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/sso_painel.php';

$sso = $CFG['sso'] ?? [];
$painel = rtrim((string)($sso['painel'] ?? ''), '/');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('admin/index.php');

try {
    $p = sso_painel_validar((string)($_POST['token'] ?? ''), (string)($sso['chave'] ?? ''));
} catch (RuntimeException $e) {
    sso_painel_erro('painel da CPA', $e->getMessage(), $painel, url('admin/index.php'));
}
$u = q('SELECT id, nome, usuario FROM admins WHERE usuario = ?', [$p['email']])->fetch();
if (!$u) sso_painel_erro('painel da CPA', 'O e-mail ' . $p['email'] . ' não tem acesso ao painel da comissão. Peça a um administrador da CPA para cadastrar este e-mail como login.', $painel, url('admin/index.php'));

session_regenerate_id(true);
$_SESSION['admin'] = ['id' => (int)$u['id'], 'nome' => $u['nome'], 'usuario' => $u['usuario']];
redirect('admin/index.php');
