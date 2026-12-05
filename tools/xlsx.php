<?php
// Leitor mínimo de XLSX (sem dependências). Retorna [nomeAba => [[linha]...]]
function xlsx_read(string $file): array {
    $z = new ZipArchive();
    if ($z->open($file) !== true) throw new RuntimeException("Não abriu $file");
    $shared = [];
    if (($s = $z->getFromName('xl/sharedStrings.xml')) !== false) {
        $x = simplexml_load_string($s);
        foreach ($x->si as $si) {
            if (isset($si->t)) $shared[] = (string)$si->t;
            else { $t = ''; foreach ($si->r as $r) $t .= (string)$r->t; $shared[] = $t; }
        }
    }
    $wb = simplexml_load_string($z->getFromName('xl/workbook.xml'));
    $rels = simplexml_load_string($z->getFromName('xl/_rels/workbook.xml.rels'));
    $map = [];
    foreach ($rels->Relationship as $r) $map[(string)$r['Id']] = (string)$r['Target'];
    $out = [];
    foreach ($wb->sheets->sheet as $sh) {
        $rid = (string)$sh->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
        $target = ltrim($map[$rid], '/');
        if (strpos($target, 'xl/') !== 0) $target = 'xl/' . $target;
        $x = simplexml_load_string($z->getFromName($target));
        $rows = [];
        foreach ($x->sheetData->row as $row) {
            $r = [];
            foreach ($row->c as $c) {
                preg_match('/^([A-Z]+)/', (string)$c['r'], $m);
                $col = 0; foreach (str_split($m[1]) as $ch) $col = $col * 26 + (ord($ch) - 64);
                $t = (string)$c['t'];
                if ($t === 's') $v = $shared[(int)$c->v] ?? '';
                elseif ($t === 'inlineStr') $v = (string)$c->is->t;
                else $v = (string)$c->v;
                $r[$col - 1] = $v;
            }
            if ($r) { $max = max(array_keys($r)); $full = []; for ($i = 0; $i <= $max; $i++) $full[] = $r[$i] ?? ''; $rows[(int)$row['r']] = $full; }
        }
        $out[(string)$sh['name']] = $rows;
    }
    return $out;
}
if (PHP_SAPI === 'cli' && realpath($argv[0]) === __FILE__) {
    $lim = (int)($argv[2] ?? 30);
    foreach (xlsx_read($argv[1]) as $name => $rows) {
        echo "### [$name] linhas=" . count($rows) . "\n";
        $i = 0; foreach ($rows as $n => $r) { if ($i++ >= $lim) break; echo "$n: " . implode(' | ', $r) . "\n"; }
    }
}
