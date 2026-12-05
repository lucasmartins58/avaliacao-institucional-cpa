<?php
/**
 * Gera um .sql para importar no phpMyAdmin do servidor (Hostinger), no banco da CPA:
 * estrutura + cadastros (cursos, alunos, docentes, colaboradores, ofertas) + configuração + usuários da comissão.
 * NÃO inclui respostas nem participações.
 *
 *   php tools/exportar_sql.php "C:/caminho/saida.sql"
 *
 * O arquivo contém dados pessoais (nomes, CPFs, matrículas): não envie para o Git nem por e-mail.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$_SERVER['SCRIPT_NAME'] = '/cpa/x.php';
require __DIR__ . '/../app/bootstrap.php';

$saida = $argv[1] ?? (__DIR__ . '/../app/data/cpa_instalacao.sql');
$pdo = db();
$sql = "-- CPA IES — instalação (gerado em " . date('d/m/Y H:i') . ")\n"
     . "-- Importe no phpMyAdmin com o banco da CPA selecionado. Contém dados pessoais: não compartilhe.\n"
     . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n";
$sql .= preg_replace('/^--.*$/m', '', file_get_contents(__DIR__ . '/../app/schema.sql')) . "\n";

$v = fn($x) => $x === null ? 'NULL' : $pdo->quote((string)$x);
$tabelas = [
    'cursos' => 'SELECT id, nome FROM cursos ORDER BY id',
    'docentes' => 'SELECT id, nome, email, cpf, acesso FROM docentes ORDER BY id',
    'alunos' => 'SELECT matricula, chave, nome, curso_id, periodo, turma FROM alunos ORDER BY matricula',
    'colaboradores' => 'SELECT id, nome, cpf FROM colaboradores ORDER BY id',
    'ofertas' => 'SELECT id, curso_id, periodo, componente, docente_id FROM ofertas ORDER BY id',
    'admins' => 'SELECT id, usuario, nome, senha_hash, criado_em FROM admins ORDER BY id',
    'config' => "SELECT chave, valor FROM config WHERE chave IN ('inicio','fim','url_publica','teste_curso','teste_periodo')",
];
foreach ($tabelas as $t => $q) {
    $linhas = $pdo->query($q)->fetchAll(PDO::FETCH_ASSOC);
    if (!$linhas) continue;
    $cols = '`' . implode('`, `', array_keys($linhas[0])) . '`';
    $sql .= "-- $t (" . count($linhas) . ")\nDELETE FROM `$t`;\n";
    foreach (array_chunk($linhas, 200) as $bloco)
        $sql .= "INSERT INTO `$t` ($cols) VALUES\n" . implode(",\n", array_map(fn($l) => '(' . implode(', ', array_map($v, $l)) . ')', $bloco)) . ";\n";
    $sql .= "\n";
}
$sql .= "INSERT INTO `config` (`chave`, `valor`) VALUES ('modo_teste', '0') ON DUPLICATE KEY UPDATE `valor` = '0';\n";
$sql .= "SET FOREIGN_KEY_CHECKS = 1;\n";
file_put_contents($saida, $sql);
echo "Gerado: $saida (" . round(strlen($sql) / 1024) . " KB)\n";
