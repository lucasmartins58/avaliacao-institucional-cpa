<?php
/**
 * Instala/atualiza o banco da CPA a partir de app/data/*.csv
 *
 *   php tools/install.php            cria tabelas (se faltarem) e importa/atualiza cadastros
 *   php tools/install.php --zerar    APAGA TUDO (inclusive respostas) e reinstala
 *
 * Nunca apaga respostas sem --zerar. Ofertas e pessoas são inseridas/atualizadas, não removidas.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = dirname(__DIR__);
if (!is_file("$root/app/config.php")) copy("$root/app/config.example.php", "$root/app/config.php");
$CFG = require "$root/app/config.php";
$c = $CFG['db'];
$pdo = new PDO("mysql:host={$c['host']};port={$c['port']};charset=utf8mb4", $c['usuario'], $c['senha'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$zerar = in_array('--zerar', $argv, true);
if ($zerar) $pdo->exec("DROP DATABASE IF EXISTS `{$c['nome']}`");
$pdo->exec("CREATE DATABASE IF NOT EXISTS `{$c['nome']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `{$c['nome']}`");
foreach (array_filter(array_map('trim', explode(';', preg_replace('/--.*$/m', '', file_get_contents("$root/app/schema.sql"))))) as $sql) $pdo->exec($sql);

function ler(string $f): array {
    if (!is_file($f)) return []; // sem planilhas importadas: os cadastros são feitos pelo painel
    // Aceita CSV salvo pelo Excel em ANSI (Windows-1252) ou UTF-8 com/sem BOM
    $txt = file_get_contents($f);
    $txt = preg_replace('/^﻿/', '', $txt);
    if (!mb_check_encoding($txt, 'UTF-8')) $txt = mb_convert_encoding($txt, 'UTF-8', 'Windows-1252');
    $h = fopen('php://memory', 'r+'); fwrite($h, $txt); rewind($h); $cab = fgetcsv($h, 0, ';'); $out = [];
    while (($r = fgetcsv($h, 0, ';')) !== false) if (count($r) === count($cab)) $out[] = array_combine($cab, $r);
    fclose($h); return $out;
}
function norm(string $s): string {
    $s = mb_strtolower(trim($s));
    $s = strtr($s, ['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','é'=>'e','ê'=>'e','í'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ú'=>'u','ü'=>'u','ç'=>'c','\''=>'','´'=>'','`'=>'']);
    return trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z ]+/', ' ', $s)));
}
$d = "$root/app/data";
$pdo->beginTransaction();

// cursos
$cursos = [];
foreach (array_merge(ler("$d/alunos.csv"), ler("$d/ofertas.csv")) as $r) $cursos[$r['curso']] = 1;
$ins = $pdo->prepare('INSERT IGNORE INTO cursos (nome) VALUES (?)');
foreach (array_keys($cursos) as $nome) $ins->execute([$nome]);
$cursoId = $pdo->query('SELECT nome, id FROM cursos')->fetchAll(PDO::FETCH_KEY_PAIR);

// alunos
$ins = $pdo->prepare('INSERT INTO alunos (matricula, chave, nome, curso_id, periodo, turma) VALUES (?,?,?,?,?,?)
  ON DUPLICATE KEY UPDATE nome=VALUES(nome), curso_id=VALUES(curso_id), periodo=VALUES(periodo), turma=VALUES(turma)');
$na = 0;
foreach (ler("$d/alunos.csv") as $r) {
    $ins->execute([$r['matricula'], strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $r['matricula'])), $r['nome'], $cursoId[$r['curso']], (int)$r['periodo'], $r['turma']]);
    $na++;
}

// docentes (atualiza pelo nome normalizado)
$exist = [];
foreach ($pdo->query('SELECT id, nome FROM docentes') as $r) $exist[norm($r['nome'])] = (int)$r['id'];
$up = $pdo->prepare('UPDATE docentes SET nome=?, email=?, cpf=?, acesso=? WHERE id=?');
$ins = $pdo->prepare('INSERT INTO docentes (nome, email, cpf, acesso) VALUES (?,?,?,?)');
$nd = 0;
foreach (ler("$d/docentes.csv") as $r) {
    $v = [$r['nome'], $r['email'] ?: null, $r['cpf'] ?: null, (int)$r['login']];
    if (isset($exist[norm($r['nome'])])) $up->execute([...$v, $exist[norm($r['nome'])]]);
    else { $ins->execute($v); $exist[norm($r['nome'])] = (int)$pdo->lastInsertId(); }
    $nd++;
}

// colaboradores (lista substituída inteira: não há vínculo por id)
$pdo->exec('DELETE FROM colaboradores');
$ins = $pdo->prepare('INSERT INTO colaboradores (nome, cpf) VALUES (?, ?)');
$nc = 0;
foreach (ler("$d/colaboradores.csv") as $r) if ($r['cpf'] !== '') { $ins->execute([$r['nome'], $r['cpf']]); $nc++; }

// ofertas
$ins = $pdo->prepare('INSERT IGNORE INTO ofertas (curso_id, periodo, componente, docente_id) VALUES (?,?,?,?)');
$no = 0;
foreach (ler("$d/ofertas.csv") as $r) {
    $doc = $exist[norm($r['docente'])] ?? null;
    if (!$doc) { fwrite(STDERR, "Oferta sem docente cadastrado: {$r['docente']}\n"); continue; }
    $ins->execute([$cursoId[$r['curso']], (int)$r['periodo'], $r['componente'], $doc]);
    $no++;
}

// configuração padrão do período de coleta
$pdo->exec("INSERT IGNORE INTO config (chave, valor) VALUES ('inicio', '2026-10-19 00:00:00'), ('fim', '2026-10-28 23:59:59')");

// usuário inicial da comissão
$msgAdmin = '';
if (!$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn()) {
    $senha = substr(strtr(base64_encode(random_bytes(12)), '+/=', 'xyz'), 0, 14);
    $pdo->prepare('INSERT INTO admins (usuario, nome, senha_hash, criado_em) VALUES (?,?,?,NOW())')
        ->execute(['cpa@exemplo.edu.br', 'Coordenação CPA', password_hash($senha, PASSWORD_DEFAULT)]);
    if (!is_dir($d)) mkdir($d, 0750, true);
    file_put_contents("$d/acesso_comissao_inicial.txt", "Usuário: cpa@exemplo.edu.br\nSenha: $senha\n\nTroque a senha em Configurações > Minha senha após o primeiro acesso (este arquivo é apagado sozinho).\n");
    $msgAdmin = "Usuário da comissão criado. Credenciais em app/data/acesso_comissao_inicial.txt\n";
}
$pdo->commit();
echo "OK: $na alunos, $nd docentes, $nc colaboradores, $no ofertas.\n$msgAdmin";
