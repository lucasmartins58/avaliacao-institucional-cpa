<?php
/** Avaliações que o participante logado deve responder, com a situação de cada uma. */
function tarefas(array $p): array {
    $feitas = [];
    foreach (q('SELECT questionario, oferta_id, situacao FROM participacoes WHERE sujeito = ?', [$p['sujeito']]) as $r)
        $feitas[$r['questionario'] . ':' . $r['oferta_id']] = $r['situacao'];

    $t = [];
    if ($p['perfil'] === 'discente') {
        // Avaliação da instituição aparece primeiro na lista
        $t[] = ['q' => 'AIG_DISC', 'oferta' => 0, 'titulo' => 'Avaliação da instituição', 'sub' => 'IES, seu curso, infraestrutura e serviços', 'situacao' => $feitas['AIG_DISC:0'] ?? null];
        // Um item por disciplina (professor + componente). No modo antigo (CPA 26.2), um por professor na turma, só com o nome.
        $porDisc = add_por_disciplina();
        $feitoDoc = [];
        if (!$porDisc) foreach (q("SELECT o.docente_id, p.situacao FROM participacoes p JOIN ofertas o ON o.id = p.oferta_id
                    WHERE p.questionario = 'ADD' AND p.sujeito = ?", [$p['sujeito']]) as $r) $feitoDoc[$r['docente_id']] = $r['situacao'];
        $profs = q('SELECT td.oferta_id, td.docente_id, td.componentes, d.nome AS docente FROM ' . itens_add() . ' td JOIN docentes d ON d.id = td.docente_id
                    WHERE td.curso_id = ? AND td.periodo = ? ORDER BY d.nome, td.componentes', [$p['curso_id'], $p['periodo']])->fetchAll();
        foreach ($profs as $o) $t[] = [
            'q' => 'ADD', 'oferta' => (int)$o['oferta_id'], 'titulo' => $o['docente'], 'sub' => $porDisc ? $o['componentes'] : '',
            'situacao' => $porDisc ? ($feitas['ADD:' . $o['oferta_id']] ?? null) : ($feitoDoc[$o['docente_id']] ?? null),
        ];
    } elseif ($p['perfil'] === 'docente') {
        $t[] = ['q' => 'AIG_DOC', 'oferta' => 0, 'titulo' => 'Avaliação da instituição — docente', 'sub' => 'IES, cursos em que atua, gestão e infraestrutura', 'situacao' => $feitas['AIG_DOC:0'] ?? null];
    } else {
        $t[] = ['q' => 'AIG_TA', 'oferta' => 0, 'titulo' => 'Avaliação da instituição — técnico-administrativo', 'sub' => 'IES, condições de trabalho e gestão', 'situacao' => $feitas['AIG_TA:0'] ?? null];
    }
    return $t;
}

/** Oferta válida para o discente logado (mesmo curso e período), ou null. */
function oferta_do_aluno(array $p, int $id): ?array {
    $o = q('SELECT o.id, o.componente, o.docente_id, d.nome AS docente FROM ofertas o JOIN docentes d ON d.id = o.docente_id
            WHERE o.id = ? AND o.curso_id = ? AND o.periodo = ?', [$id, $p['curso_id'], $p['periodo']])->fetch();
    return $o ?: null;
}
