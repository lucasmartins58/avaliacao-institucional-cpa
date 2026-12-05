<?php
// Copie para app/config.php e ajuste para o servidor.
return [
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'nome' => 'cpa_ies',
        'usuario' => 'root',
        'senha' => '',
    ],
    // Endereço público do sistema (usado nos QR Codes). Ex.: https://exemplo.edu.br/cpa
    'url_publica' => '',
    'fuso' => 'America/Sao_Paulo',
    'semestre' => '2026/2',
    // Tentativas de login com erro permitidas por IP a cada 10 minutos
    'limite_tentativas' => 40,
    // Login único pelo Q-Painel: a chave aparece em Q-Painel → Administração → Sistemas → (este sistema).
    // Vazia, a entrada pelo Q-Painel fica desligada e só vale o login com senha.
    'sso' => [
        'chave' => '',
        'painel' => '',   // endereço do Q-Painel, sem barra no final. Ex.: https://painel.exemplo.edu.br
    ],
];
