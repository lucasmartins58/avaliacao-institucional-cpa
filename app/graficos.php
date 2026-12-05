<?php
/* Agregações e gráficos em HTML — usados pela comissão e pela página pública de resultados. */

/* ---------- números ---------- */
function n(float $v, int $dec = 0): string { return number_format($v, $dec, ',', '.'); }
function pct(float $a, float $b, int $dec = 0): string { return $b > 0 ? n(100 * $a / $b, $dec) . '%' : '—'; }

function where_respostas(array $f, string $alias = 'r'): array {
    $w = ["$alias.questionario = ?"]; $p = [$f['q']];
    if ($f['curso']) { $w[] = "$alias.curso_id = ?"; $p[] = $f['curso']; }
    if ($f['periodo']) { $w[] = "$alias.periodo = ?"; $p[] = $f['periodo']; }
    if ($f['docente'] && $f['q'] === 'ADD') { $w[] = "$alias.docente_id = ?"; $p[] = $f['docente']; }
    return [implode(' AND ', $w), $p];
}

/** Distribuição por questão: [questao => ['dist'=>[1..5|0..10 => n], 'nsa'=>n, 'n'=>n, 'media'=>x]] */
function distribuicao(array $f): array {
    [$w, $p] = where_respostas($f);
    $out = [];
    foreach (q("SELECT i.questao, i.valor, i.nsa, COUNT(*) c FROM respostas_itens i JOIN respostas r ON r.id = i.resposta_id
                WHERE $w AND i.texto IS NULL GROUP BY i.questao, i.valor, i.nsa", $p) as $r) {
        $o = &$out[$r['questao']];
        $o ??= ['dist' => [], 'nsa' => 0, 'n' => 0, 'soma' => 0];
        if ($r['nsa']) $o['nsa'] += $r['c'];
        else { $o['dist'][(int)$r['valor']] = ($o['dist'][(int)$r['valor']] ?? 0) + $r['c']; $o['n'] += $r['c']; $o['soma'] += $r['valor'] * $r['c']; }
        unset($o);
    }
    foreach ($out as &$o) $o['media'] = $o['n'] ? $o['soma'] / $o['n'] : null;
    return $out;
}

/** NPS a partir da distribuição 0..10 */
function nps(array $dist): array {
    $t = array_sum($dist);
    $pro = ($dist[9] ?? 0) + ($dist[10] ?? 0);
    $det = 0; for ($i = 0; $i <= 6; $i++) $det += $dist[$i] ?? 0;
    return ['n' => $t, 'pro' => $pro, 'neu' => $t - $pro - $det, 'det' => $det, 'score' => $t ? round(100 * ($pro - $det) / $t) : null];
}

/** Barra empilhada 100% da escala Likert (1..5) — cores divergentes vermelho ↔ cinza ↔ azul */
const CORES_LIKERT = [1 => '#b0122c', 2 => '#e8919e', 3 => '#b4b3ad', 4 => '#8e93cc', 5 => '#333674'];
function barra_likert(array $d): string {
    if (!$d['n']) return '<span class="mudo pequeno">sem respostas</span>';
    $h = '<div class="likert" role="img" aria-label="Distribuição">';
    foreach (CORES_LIKERT as $v => $cor) {
        $c = $d['dist'][$v] ?? 0;
        if (!$c) continue;
        $p = 100 * $c / $d['n'];
        $h .= '<i style="width:' . round($p, 2) . '%;background:' . $cor . '" data-dica="' . $v . ' — ' . ESCALA_LIKERT[$v] . ': ' . $c . ' (' . n($p, 1) . '%)"></i>';
    }
    return $h . '</div>';
}
function legenda_likert(): string {
    $h = '<div class="legenda">';
    foreach (CORES_LIKERT as $v => $cor) $h .= '<span><i style="background:' . $cor . '"></i>' . $v . ' ' . ESCALA_LIKERT[$v] . '</span>';
    return $h . '</div>';
}
