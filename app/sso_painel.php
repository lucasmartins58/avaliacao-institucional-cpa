<?php
/**
 * Login único do Q-Painel — lado do sistema que recebe a pessoa.
 * Este arquivo é igual em todos os sistemas: copie-o para app/sso_painel.php do sistema
 * (o original fica em q-painel/tools/sso_painel.php). Precisa de q() e de 'sso' => ['chave' => ..., 'painel' => ...] no config.
 *
 * O Q-Painel envia por POST um token JWT (HS256) assinado com a chave deste sistema, que vale 60 segundos e uma única vez.
 */

/** Confere o token e devolve os dados da pessoa (sub = e-mail, nome). Lança RuntimeException com o motivo em português. */
function sso_painel_validar(string $token, string $chave): array {
    if (strlen($chave) < 32) throw new RuntimeException('O login único não está configurado neste sistema.');
    $partes = explode('.', $token);
    if (count($partes) !== 3) throw new RuntimeException('O pedido de entrada veio incompleto.');
    [$cab, $dados, $assinatura] = $partes;
    $de64 = fn(string $s) => base64_decode(strtr($s, '-_', '+/'), true);

    $h = json_decode((string)$de64($cab), true);
    if (($h['alg'] ?? '') !== 'HS256') throw new RuntimeException('O pedido de entrada veio em um formato desconhecido.');
    $esperada = hash_hmac('sha256', "$cab.$dados", $chave, true);
    if (!hash_equals($esperada, (string)$de64($assinatura)))
        throw new RuntimeException('A assinatura do Q-Painel não confere. A chave deste sistema pode estar diferente da cadastrada no Q-Painel.');

    $p = json_decode((string)$de64($dados), true);
    $agora = time();
    if (!is_array($p) || ($p['iss'] ?? '') !== 'q-painel') throw new RuntimeException('O pedido de entrada não veio do Q-Painel.');
    if ((int)($p['exp'] ?? 0) < $agora) throw new RuntimeException('O pedido de entrada expirou. Volte ao Q-Painel e clique no sistema de novo.');
    if ((int)($p['iat'] ?? 0) > $agora + 30) throw new RuntimeException('O relógio do servidor do Q-Painel está adiantado em relação a este.');
    $email = mb_strtolower((string)($p['sub'] ?? ''));
    $jti = (string)($p['jti'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^[0-9a-f]{32}$/', $jti)) throw new RuntimeException('O pedido de entrada veio incompleto.');

    // Cada token vale uma vez só: se alguém copiar o pedido, a segunda entrada é recusada
    q('CREATE TABLE IF NOT EXISTS sso_usados (jti CHAR(32) PRIMARY KEY, expira DATETIME NOT NULL) ENGINE=InnoDB');
    q('DELETE FROM sso_usados WHERE expira < NOW() - INTERVAL 1 HOUR');
    try {
        q('INSERT INTO sso_usados (jti, expira) VALUES (?, ?)', [$jti, date('Y-m-d H:i:s', (int)$p['exp'])]);
    } catch (PDOException $e) {
        throw new RuntimeException('Este pedido de entrada já foi usado. Volte ao Q-Painel e clique no sistema de novo.');
    }
    return ['email' => $email, 'nome' => (string)($p['nome'] ?? '')];
}

/** Página de erro simples, com o caminho de volta ao Q-Painel e ao login normal do sistema. */
function sso_painel_erro(string $sistema, string $msg, string $painel, string $login): void {
    http_response_code(403);
    $volta = $painel !== '' ? '<a class="botao" href="' . htmlspecialchars($painel . '/painel.php') . '">Voltar ao Q-Painel</a> ' : '';
    cabecalho('Entrada pelo Q-Painel');
    topo();
    echo '<main class="estreito"><div class="cartao"><h1>Não foi possível entrar</h1><p>' . htmlspecialchars($msg) . '</p><p class="acoes">'
       . $volta . '<a class="botao secundario" href="' . htmlspecialchars($login) . '">Entrar no ' . htmlspecialchars($sistema) . ' com senha</a></p></div></main>';
    rodape();
    exit;
}
