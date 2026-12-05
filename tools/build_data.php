<?php
/**
 * Gera os CSVs em app/data/ a partir das planilhas da pasta de documentação.
 * Uso: php tools/build_data.php "C:/Users/.../cpa_IES"
 *
 * Saídas (UTF-8, separador ;):
 *   alunos.csv         matricula;nome;curso;periodo;turma
 *   docentes.csv       nome;email;cpf;login        (login=1 -> pode acessar AIG docente)
 *   colaboradores.csv  nome;cpf
 *   ofertas.csv        curso;periodo;componente;docente
 *   relatorio.txt      inconsistências encontradas
 */
require __DIR__ . '/xlsx.php';

$src = rtrim($argv[1] ?? dirname(__DIR__) . '/planilhas', '/\\');
$out = dirname(__DIR__) . '/app/data';
if (!is_dir($out)) mkdir($out, 0775, true);
$rel = [];

function norm(string $s): string {
    $s = mb_strtolower(trim($s));
    $s = strtr($s, ['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','ä'=>'a','é'=>'e','ê'=>'e','è'=>'e','í'=>'i','ì'=>'i','î'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ò'=>'o','ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c','ª'=>'a','´'=>'','\''=>'']);
    $s = preg_replace('/[^a-z ]+/', ' ', $s);
    return trim(preg_replace('/\s+/', ' ', $s));
}
function cpf(string $s): string { $d = preg_replace('/\D/', '', $s); return strlen($d) === 11 ? $d : ''; }
function email(string $s): string { $e = mb_strtolower(trim($s)); return str_replace('@antigo.exemplo.edu.br', '@exemplo.edu.br', $e); }
function nome(string $s): string { $s = preg_replace('/\s{2,}.*$/', '', trim($s)); return trim($s); }
function csv(string $file, array $head, array $rows): void {
    $f = fopen($file, 'w');
    fputcsv($f, $head, ';');
    foreach ($rows as $r) fputcsv($f, $r, ';');
    fclose($f);
}

/* ---------------- Colaboradores (lista bruta com CPF) ---------------- */
$colabRaw = [];
foreach (xlsx_read("$src/Colaboradores CPF.xlsx") as $rows)
    foreach ($rows as $n => $r) if ($n > 1 && trim($r[0] ?? '') !== '') {
        $c = cpf($r[1] ?? '');
        if ($c === '') $rel[] = "Colaborador sem CPF válido: {$r[0]} ({$r[1]})";
        $colabRaw[] = ['nome' => nome($r[0]), 'cpf' => $c];
    }

/* ---------------- Docentes (e-mail) ---------------- */
$doc = []; // chave: email
$addDoc = function (string $nomeD, string $em, string $origem) use (&$doc, &$rel) {
    $em = email($em);
    if ($em === '') return;
    if (isset($doc[$em])) {
        if (norm($doc[$em]['nome']) !== norm($nomeD) && $nomeD !== '') {
            // fica com o nome que combina com o e-mail (ex.: vinicius.rodrigues -> Vinicius Rodrigues)
            $loc = explode('.', explode('@', $em)[0]);
            $casa = fn($n) => count(array_intersect($loc, explode(' ', norm($n))));
            $perdeu = $doc[$em]['nome'];
            if ($casa($nomeD) > $casa($perdeu)) $doc[$em]['nome'] = $nomeD; else $perdeu = $nomeD;
            $rel[] = "E-mail $em aparece para dois nomes ('{$doc[$em]['nome']}' e '$perdeu'). Mantido para {$doc[$em]['nome']}; $perdeu ficou SEM acesso docente.";
        }
        return;
    }
    $doc[$em] = ['nome' => $nomeD, 'email' => $em, 'cpf' => ''];
};
// Correções informadas pela CPA (16/10/2026)
$emailCorreto = []; // ex.: ['fulano de tal' => 'fulano.tal@exemplo.edu.br']
foreach (xlsx_read("$src/Docentes.xlsx") as $rows)
    foreach ($rows as $n => $r) if ($n > 2 && trim($r[1] ?? '') !== '')
        $addDoc(nome($r[0]), $emailCorreto[norm(nome($r[0]))] ?? $r[1], 'Docentes.xlsx');
// 20/10/2026: professores que estavam só como colaboradores entram aqui, ex.: $addDoc('Fulano de Tal', 'fulano.tal@exemplo.edu.br', 'CPA');

// Docentes de Medicina: planilha só tem e-mail -> nome resolvido pelos colaboradores
$medNomes = [ // parte do e-mail => nome completo, ex.: 'fulano.tal' => 'Fulano de Tal'
];
foreach (xlsx_read("$src/Docentes medicina 2026_2.xlsx") as $rows)
    foreach ($rows as $n => $r) if ($n > 1 && str_contains($r[0] ?? '', '@')) {
        $loc = explode('@', mb_strtolower(trim($r[0])))[0];
        if (!isset($medNomes[$loc])) $rel[] = "Docente de Medicina sem nome conhecido: {$r[0]}";
        $addDoc($medNomes[$loc] ?? $loc, $r[0], 'Docentes medicina');
    }

// Duplo acesso
$duplo = []; // email => cpf
foreach (xlsx_read("$src/Duplo Acesso.xlsx") as $rows)
    foreach ($rows as $n => $r) if ($n > 4 && str_contains($r[2] ?? '', '@')) {
        $em = email($r[2]);
        $addDoc(nome($r[0]), $r[2], 'Duplo Acesso');
        $c = cpf($r[1] ?? '');
        if ($c === '') { // tenta achar o CPF na lista de colaboradores pelo nome
            foreach ($colabRaw as $cr) if (norm($cr['nome']) === norm($r[0])) $c = $cr['cpf'];
            $rel[] = "Duplo acesso sem CPF na planilha: {$r[0]} — CPF obtido da lista de colaboradores: " . ($c ?: 'NÃO ENCONTRADO');
        }
        $duplo[$em] = $c;
    }

// 29/10/2026 (CPA): fora da lista de docentes quem não está em nenhum horário de 2026.2.
// Os "só colaboradores" seguem na lista de colaboradores (CPF); os demais saem do sistema.
// (No servidor isso foi feito pela limpeza LIMPEZA_DOCENTES do bootstrap.)
$soColaborador = []; // nomes que são só técnico-administrativos
$semHorario = [];    // nomes que não estão em nenhum horário
$fora = array_flip(array_map('norm', array_merge($soColaborador, $semHorario)));
foreach ($doc as $em => $d) if (isset($fora[norm($d['nome'])])) { unset($doc[$em], $duplo[$em]); $rel[] = "Fora da lista de docentes (sem horário em 2026.2): {$d['nome']}"; }

/* ---------------- Separação docente x colaborador ---------------- */
function mesmaPessoa(string $a, string $b): bool {
    $a = norm($a); $b = norm($b);
    if ($a === $b) return true;
    $ta = array_values(array_filter(explode(' ', $a), fn($t) => strlen($t) > 2));
    $tb = array_values(array_filter(explode(' ', $b), fn($t) => strlen($t) > 2));
    if (!$ta || !$tb || $ta[0] !== $tb[0]) return false;
    $comuns = count(array_intersect($ta, $tb));
    return $comuns >= min(3, min(count($ta), count($tb)));
}
$colab = [];
foreach ($colabRaw as $c) {
    $match = null;
    foreach ($doc as $em => $d) if (mesmaPessoa($c['nome'], $d['nome'])) { $match = $em; break; }
    if ($match === null) { $colab[] = $c; continue; }
    if ($doc[$match]['cpf'] === '') $doc[$match]['cpf'] = $c['cpf'];
    if (isset($duplo[$match])) { $colab[] = $c; continue; } // duplo acesso: mantém nos dois
}
foreach ($duplo as $em => $c) if ($c && !in_array($c, array_column($colab, 'cpf'), true)) {
    $colab[] = ['nome' => $doc[$em]['nome'], 'cpf' => $c];
    $rel[] = "Duplo acesso {$doc[$em]['nome']} não estava na lista de colaboradores — incluído.";
}
// CPFs repetidos entre colaboradores
$cnt = array_count_values(array_filter(array_column($colab, 'cpf')));
foreach ($cnt as $c => $q) if ($q > 1) $rel[] = "CPF $c repetido em $q colaboradores — ambos aceitam o mesmo CPF.";

/* ---------------- Alunos ---------------- */
$cursos = ['ADMINISTRAÇÃO' => 'Administração', 'AGRONOMIA' => 'Agronomia', 'BIOMEDICINA' => 'Biomedicina', 'DIREITO' => 'Direito',
           'ENFERMAGEM' => 'Enfermagem', 'MEDICINA' => 'Medicina', 'ODONTOLOGIA' => 'Odontologia', 'PSICOLOGIA' => 'Psicologia'];
$alunos = []; $vistos = [];
$turmaCorreta = []; // matrícula => turma certa, quando a planilha vem errada
foreach (glob("$src/matrícula dos alunos/*.xlsx") as $f) {
    $curso = $cursos[mb_strtoupper(pathinfo($f, PATHINFO_FILENAME))] ?? pathinfo($f, PATHINFO_FILENAME);
    foreach (xlsx_read($f) as $rows) foreach ($rows as $n => $r) {
        if ($n < 3 || trim($r[0] ?? '') === '') continue;
        if (mb_strtolower(trim($r[4] ?? 'ativa')) !== 'ativa') continue;
        $r[3] = $turmaCorreta[strtoupper(trim($r[0]))] ?? ($r[3] ?? '');
        if (!preg_match('/\.(\d+)P/i', $r[3] ?? '', $m)) { $rel[] = "Aluno sem período reconhecível: {$r[0]} turma '{$r[3]}'"; continue; }
        $mat = strtoupper(trim($r[0]));
        if (isset($vistos[$mat])) { $rel[] = "Matrícula duplicada: $mat"; continue; }
        $vistos[$mat] = 1;
        $alunos[] = [$mat, trim($r[1]), $curso, (int)$m[1], trim($r[3])];
    }
}

/* ---------------- Ofertas (componente x docente x curso/período) ---------------- */
$ofertas = [];
$add = function (string $curso, int $per, string $comp, string $prof) use (&$ofertas) {
    $comp = trim(preg_replace('/\s+/', ' ', $comp));
    $comp = str_ireplace(['EXTENSIONSITA', 'QUALIDE ', 'MERCADOLOGICA', 'ADOLESCENCIA', 'METODOLOGIA CIENTIFICA'], ['EXTENSIONISTA', 'QUALIDADE ', 'MERCADOLÓGICA', 'ADOLESCÊNCIA', 'METODOLOGIA CIENTÍFICA'], $comp);
    $ofertas[] = [$curso, $per, $comp, trim($prof)];
};
// 1) Planilha geral (ADM, AGRO, ENF, ODONTO, PSICO)
$sheetCurso = ['ADMINISTRAÇÃO' => 'Administração', 'AGRONOMIA' => 'Agronomia', 'ENFERMAGEM' => 'Enfermagem',
               'ENFERMAGEM - TURMA 20231' => 'Enfermagem', 'ODONTOLOGIA' => 'Odontologia', 'PSICOLOGIA' => 'Psicologia'];
foreach (xlsx_read("$src/HORÁRIOS DE AULAS 2026.2.xlsx") as $sheet => $rows) {
    $curso = $sheetCurso[$sheet] ?? null;
    if (!$curso) continue;
    $hdr = [];
    foreach ($rows as $r) {
        $h = [];
        foreach ($r as $i => $v) if (preg_match('/^\s*(\d+)\s*º\s*PER[IÍ]ODO/iu', $v, $m)) $h[$i] = (int)$m[1];
        if ($h) { $hdr = $h; continue; }
        foreach ($hdr as $i => $per) {
            $v = trim(preg_replace('/\s+/', ' ', $r[$i] ?? ''));
            // professor = último parêntese da célula ("REABILITAÇÃO ORAL (PRÓTESE...) (Laís Azevedo)")
            $v = preg_replace('/\)[^()]*$/u', ')', $v);
            if (!preg_match('/^(.+)\(([^()]+)\)$/u', $v, $m)) continue;            $comp = $m[1];
            if ($sheet === 'ENFERMAGEM - TURMA 20231' && $per === 2) { $per = 10; $comp .= ' (turma especial 2023/1)'; }
            foreach (preg_split('/\s+e\s+/u', $m[2]) as $p) $add($curso, $per, $comp, $p);
        }
    }
}
// 2) Biomedicina (PDF)
foreach ([
    2 => ['BIOLOGIA MOLECULAR' => 'Docente 01', 'METODOLOGIA DA PESQUISA CIENTÍFICA' => 'Docente 02', 'HISTOLOGIA E EMBRIOLOGIA' => 'Docente 03',
          'ANATOMIA HUMANA II' => 'Docente 02', 'FISIOLOGIA HUMANA GERAL' => 'Docente 04', 'QUÍMICA ORGÂNICA' => 'Docente 05',
          'ATIVIDADE EXTENSIONISTA II' => 'Docente 04'],
    4 => ['ATIVIDADE EXTENSIONISTA IV' => 'Docente 06', 'GENÉTICA HUMANA' => 'Docente 01', 'BIOFÍSICA' => 'Docente 07',
          'DEONTOLOGIA E LEGISLAÇÃO' => 'Docente 08', 'PARASITOLOGIA GERAL' => 'Docente 09', 'LIBRAS' => 'Docente 10',
          'FARMACOLOGIA' => 'Docente 03'],
    6 => ['BIOQUÍMICA DO METABOLISMO' => 'Docente 11', 'BANCO DE SANGUE E HEMOTERAPIA' => 'Docente 08', 'MICROBIOLOGIA CLÍNICA' => 'Docente 12',
          'ATIVIDADE EXTENSIONISTA VI' => 'Docente 06', 'BROMATOLOGIA' => 'Docente 13', 'ANÁLISES DE LÍQUIDOS CORPORAIS' => 'Docente 14'],
    8 => ['COLETA, ARMAZ. E TRANSP. DE MAT. BIOL. E TÓX.' => 'Docente 14', 'TÓPICOS AVANÇADOS EM BIOMEDICINA' => 'Docente 03',
          'ATIVIDADE EXTENSIONISTA VIII' => 'Docente 04', 'VIGILÂNCIA E EPIDEMIOLOGIA GERAL' => 'Docente 15'],
] as $per => $l) foreach ($l as $c => $p) $add('Biomedicina', $per, $c, $p);
// 3) Direito (PDF)
foreach ([
    2 => [['DIREITO PENAL - TEORIA GERAL', 'Docente 16'], ['DIREITO CONSTITUCIONAL - TEORIA DA CONSTITUIÇÃO', 'Docente 17'],
          ['ARGUMENTAÇÃO JURÍDICA', 'Docente 18'], ['FILOSOFIA GERAL E DO DIREITO', 'Docente 19'], ['ATIVIDADE EXTENSIONISTA II', 'Docente 20'],
          ['HERMENÊUTICA JURÍDICA', 'Docente 21'], ['METODOLOGIA DA PESQUISA CIENTÍFICA', 'Docente 22'],
          ['DIREITO CIVIL - ATOS E FATOS JURÍDICOS', 'Docente 23']],
    4 => [['DIREITO CIVIL - CONTRATOS EM ESPÉCIE', 'Docente 24'], ['DIREITO PENAL - TEORIA DA PENA', 'Docente 16'],
          ['ATIVIDADE EXTENSIONISTA IV', 'Docente 19'], ['DIREITO PROCESSUAL PENAL - TEORIA GERAL', 'Docente 25'],
          ['DIREITO PROCESSUAL CIVIL - PROCESSO E PROCEDIMENTO', 'Docente 26'], ['DIREITOS HUMANOS', 'Docente 19']],
    6 => [['DIREITO ADMINISTRATIVO - CONTROLE', 'Docente 27'], ['ATIVIDADE EXTENSIONISTA VI', 'Docente 27'],
          ['PROCESSO PENAL - PROCEDIMENTO', 'Docente 25'], ['DIREITO CIVIL - COISAS', 'Docente 24'],
          ['DIREITO PROCESSUAL CIVIL - TUTELA DE URGÊNCIA', 'Docente 26'], ['DIREITO DO CONSUMIDOR', 'Docente 28'],
          ['DIREITO PENAL - COSTUMES E ADM. PÚBLICA', 'Docente 25']],
    8 => [['DIREITO DO TRABALHO', 'Docente 17'], ['DIREITO INTERNACIONAL PÚBLICO E PRIVADO', 'Docente 20'],
          ['FORMAS CONSENSUAIS DE RESOLUÇÃO DE CONFLITOS', 'Docente 21'], ['DIREITO PROCESSUAL CONSTITUCIONAL', 'Docente 27'],
          ['DIREITO CIVIL - DIREITO DAS SUCESSÕES', 'Docente 23'], ['ATIVIDADE EXTENSIONISTA VIII', 'Docente 28'],
          ['ORIENTAÇÃO METODOLÓGICA - TCC', 'Docente 22'], ['PRÁTICA REAL E SIMULADA II - CIVIL', 'Docente 28']],
    10 => [['DIREITO DE TRÂNSITO E URBANISMO', 'Docente 20'], ['JUIZADO ESPECIAL CÍVEL E CRIMINAL', 'Docente 24'],
           ['DIREITO DE SEGURIDADE SOCIAL E PREVIDENCIÁRIO', 'Docente 29'], ['BIODIREITO', 'Docente 21'],
           ['ÉTICA GERAL E JURÍDICA', 'Docente 21'], ['DIREITO ELEITORAL', 'Docente 28'],
           ['PRÁTICA REAL E SIMULADA IV - TRABALHO', 'Docente 30']],
] as $per => $l) foreach ($l as [$c, $p]) $add('Direito', $per, $c, $p);
// 4) Medicina (módulos PBL; um registro por docente x módulo)
foreach ([
    1 => ['PIESSC I' => ['Docente 38', 'Docente 39'], 'FISO I' => ['Docente 40', 'Docente 41', 'Docente 31', 'Docente 36', 'Docente 32'],
          'MCEP I' => ['Docente 31', 'Docente 42'], 'PHAM I' => ['Docente 43'], 'ELETIVA I - IA E SUA APLICAÇÃO NA SAÚDE' => ['Docente 41']],
    2 => ['PHAM II' => ['Docente 37', 'Docente 44'], 'PIESSC II' => ['Docente 38', 'Docente 45'], 'ELETIVA II - SAÚDE AMBIENTAL E PLANETÁRIA, DIREITOS HUMANOS E DIVERSIDADE' => ['Docente 34', 'Docente 46'],
          'MCEP II' => ['Docente 40', 'Docente 47'], 'FISO II' => ['Docente 02', 'Docente 36', 'Docente 09', 'Docente 40', 'Docente 41', 'Docente 48']],
    3 => ['PHAM III' => ['Docente 49', 'Docente 50'], 'FISO III' => ['Docente 02', 'Docente 51', 'Docente 09', 'Docente 36', 'Docente 37'],
          'PIESSC III' => ['Docente 38', 'Docente 34', 'Docente 40'], 'ELETIVA III' => ['Docente 49', 'Docente 39']],
] as $per => $mods) foreach ($mods as $c => $ps) foreach ($ps as $p) $add('Medicina', $per, $c, $p);

/* ---------------- Resolução de nomes abreviados ---------------- */
$alias = [ // nome no horário => nome completo (casos ambíguos/conferidos manualmente)
    // ex.: 'Fulano' => 'Fulano de Tal',
];
// universo de nomes conhecidos: docentes + colaboradores
$universo = [];
foreach (array_merge(array_column($doc, 'nome'), array_column($colabRaw, 'nome')) as $u) $universo[norm($u)] ??= $u; // docentes têm prioridade
$resolve = function (string $p) use ($alias, $universo, &$rel): string {
    $p = trim(preg_replace('/^(Me|Ma|Dr|Dra|Esp|Prof|Profa)\.\s*/u', '', trim($p)));
    if (isset($alias[$p])) return $alias[$p];
    $tp = array_filter(explode(' ', norm($p)), fn($t) => strlen($t) > 2);
    $cand = [];
    foreach ($universo as $u) {
        $tu = explode(' ', norm($u));
        $ok = true;
        foreach ($tp as $t) { $hit = false; foreach ($tu as $x) if (str_starts_with($x, $t) || levenshtein($x, $t) <= 1 && strlen($t) > 4) $hit = true; if (!$hit) { $ok = false; break; } }
        if ($ok && $tp && $tu[0] === array_values($tp)[0][0] . substr($tu[0], 1)) $cand[$u] = 1;
        elseif ($ok && $tp && levenshtein($tu[0], array_values($tp)[0]) <= 1) $cand[$u] = 1;
    }
    if (count($cand) === 1) return array_key_first($cand);
    $rel[] = "Docente do horário não identificado na base: '$p'" . ($cand ? ' (candidatos: ' . implode(', ', array_keys($cand)) . ')' : '') . ' — cadastrado como está.';
    return $p;
};
$final = []; $seen = [];
foreach ($ofertas as [$curso, $per, $comp, $prof]) {
    $nomeP = $resolve($prof);
    // Horário de Psicologia de 03/09/2026: substitui o da planilha antiga nestas disciplinas
    $trocaSet = [ // 'Curso|período|COMPONENTE' => professor que entra
    ];
    $nomeP = $trocaSet["$curso|$per|" . mb_strtoupper(trim(preg_replace('/\s+/', ' ', $comp)))] ?? $nomeP;
    $k = $curso . "|$per|" . norm($comp) . "|" . norm($nomeP);
    if (isset($seen[$k])) continue;
    $seen[$k] = 1;
    $final[] = [$curso, $per, mb_strtoupper($comp), $nomeP];
}
// componentes com nomes quase iguais (erros de digitação no horário)
$byKey = [];
foreach ($final as $i => $o) $byKey[$o[0] . "|$o[1]|" . norm($o[3])][] = $i;
foreach ($byKey as $idx) for ($a = 0; $a < count($idx); $a++) for ($b = $a + 1; $b < count($idx); $b++) {
    if (!isset($final[$idx[$a]], $final[$idx[$b]])) continue;
    $ca = norm($final[$idx[$a]][2]); $cb = norm($final[$idx[$b]][2]);
    $semRomano = fn($x) => preg_replace("/\b[ivx]+\b/", "", $x);
    if ($semRomano($ca) === $semRomano($cb)) continue; // ex.: PIESSC I x PIESSC II são módulos diferentes
    if (levenshtein($ca, $cb) <= 2) unset($final[$idx[$b]]);
}
$final = array_values($final);
usort($final, fn($a, $b) => [$a[0], $a[1], $a[2], $a[3]] <=> [$b[0], $b[1], $b[2], $b[3]]);

// docentes avaliados que não têm e-mail (não acessam a AIG docente, mas podem ser avaliados)
$docLista = [];
foreach ($doc as $d) $docLista[norm($d['nome'])] = [$d['nome'], $d['email'], $d['cpf'], 1];
foreach ($final as $o) if (!isset($docLista[norm($o[3])])) {
    $c = ''; foreach ($colabRaw as $cr) if (norm($cr['nome']) === norm($o[3])) $c = $cr['cpf'];
    $docLista[norm($o[3])] = [$o[3], '', $c, 0];
    $rel[] = "'{$o[3]}' leciona ({$o[0]} {$o[1]}º) mas não está na lista de e-mails docentes — será avaliado(a) pelos alunos, sem acesso à AIG docente." . ($c ? ' Está na lista de colaboradores (CPF).' : '');
}
ksort($docLista);

/* ---------------- Escrita ---------------- */
csv("$out/alunos.csv", ['matricula', 'nome', 'curso', 'periodo', 'turma'], $alunos);
csv("$out/docentes.csv", ['nome', 'email', 'cpf', 'login'], array_values($docLista));
usort($colab, fn($a, $b) => strcoll(norm($a['nome']), norm($b['nome'])));
csv("$out/colaboradores.csv", ['nome', 'cpf'], array_map(fn($c) => [$c['nome'], $c['cpf']], $colab));
csv("$out/ofertas.csv", ['curso', 'periodo', 'componente', 'docente'], $final);
$rel = array_values(array_unique($rel));
file_put_contents("$out/relatorio.txt", implode("\n", $rel) . "\n");

printf("alunos=%d docentes=%d (com login=%d) colaboradores=%d ofertas=%d duplo=%d\n",
    count($alunos), count($docLista), count(array_filter($docLista, fn($d) => $d[3])), count($colab), count($final), count($duplo));
echo implode("\n", $rel), "\n";
