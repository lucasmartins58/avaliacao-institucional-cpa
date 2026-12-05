<?php
/* Gerador mínimo de planilha Excel (.xlsx) com várias abas — sem bibliotecas, só ZipArchive.
 * Cada aba: ['nome' => 'Aba', 'cab' => [...], 'linhas' => [[...], ...], 'larguras' => [...], 'quebra' => [índices de coluna com texto longo]]
 * O cabeçalho sai em destaque, fixo ao rolar e com filtro (setinha) em todas as colunas. */

function xlsx_col(int $i): string { // 0 → A, 26 → AA
    $s = '';
    for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s;
    return $s;
}
function xlsx_txt($v): string {
    $v = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', (string)$v); // caracteres que o XML não aceita
    return htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}
/** Nome de aba aceito pelo Excel: até 31 caracteres, sem : \ / ? * [ ] */
function xlsx_nome_aba(string $n): string { return mb_substr(str_replace([':', '\\', '/', '?', '*', '[', ']'], '-', $n), 0, 31); }

function xlsx_aba(array $a): string {
    $quebra = array_flip($a['quebra'] ?? []);
    $ncol = count($a['cab']);
    $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="15"/><cols>';
    foreach ($a['cab'] as $i => $_) $x .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . ($a['larguras'][$i] ?? 12) . '" customWidth="1"/>';
    $x .= '</cols><sheetData>';
    $linhas = array_merge([$a['cab']], $a['linhas']);
    foreach ($linhas as $r => $l) {
        $x .= '<row r="' . ($r + 1) . '">';
        foreach (array_values($l) as $c => $v) {
            if ($v === null || $v === '') continue;
            $ref = xlsx_col($c) . ($r + 1);
            $s = $r === 0 ? 1 : (isset($quebra[$c]) ? 2 : 0);
            if ($r > 0 && (is_int($v) || is_float($v))) $x .= '<c r="' . $ref . '"' . ($s ? " s=\"$s\"" : '') . '><v>' . $v . '</v></c>';
            else $x .= '<c r="' . $ref . '" t="inlineStr"' . ($s ? " s=\"$s\"" : '') . '><is><t xml:space="preserve">' . xlsx_txt($v) . '</t></is></c>';
        }
        $x .= '</row>';
    }
    $x .= '</sheetData>';
    if ($a['filtro'] ?? true) $x .= '<autoFilter ref="A1:' . xlsx_col($ncol - 1) . max(2, count($linhas)) . '"/>';
    return $x . '<pageMargins left="0.5" right="0.5" top="0.75" bottom="0.75" header="0.3" footer="0.3"/></worksheet>';
}

/** Monta o .xlsx com as abas e envia para download. */
function xlsx_saida(string $arquivo, array $abas): void {
    $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
    $z = new ZipArchive();
    $z->open($tmp, ZipArchive::OVERWRITE);
    $ct = $wb = $rels = '';
    foreach (array_values($abas) as $i => $a) {
        $n = $i + 1;
        $z->addFromString("xl/worksheets/sheet$n.xml", xlsx_aba($a));
        $ct .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        $wb .= '<sheet name="' . xlsx_txt(xlsx_nome_aba($a['nome'])) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
        $rels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
    }
    $nAbas = count($abas);
    $z->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . $ct . '</Types>');
    $z->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $nomes = ''; // área do filtro de cada aba (o Excel usa para lembrar o filtro)
    foreach (array_values($abas) as $i => $a)
        if ($a['filtro'] ?? true)
            $nomes .= '<definedName name="_xlnm._FilterDatabase" localSheetId="' . $i . '" hidden="1">\'' . xlsx_txt(str_replace("'", "''", xlsx_nome_aba($a['nome'])))
                . '\'!$A$1:$' . xlsx_col(count($a['cab']) - 1) . '$' . max(2, count($a['linhas']) + 1) . '</definedName>';
    $z->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets>' . $wb . '</sheets>' . ($nomes ? "<definedNames>$nomes</definedNames>" : '') . '</workbook>');
    $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels
        . '<Relationship Id="rId' . ($nAbas + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
    // Estilos: 0 normal · 1 cabeçalho (negrito branco sobre azul da marca, quebra de linha) · 2 texto longo com quebra
    $z->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>'
        . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF333674"/><bgColor indexed="64"/></patternFill></fill></fills>'
        . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf></cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
    $z->close();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $arquivo . '"');
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp);
    unlink($tmp);
    exit;
}
