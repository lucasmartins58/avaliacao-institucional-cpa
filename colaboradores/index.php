<?php
// Atalho do QR Code: colaboradores/ -> tela de acesso do perfil colaborador (funciona em qualquer servidor, sem regras de reescrita)
$qs = $_SERVER['QUERY_STRING'] ?? '';
header('Location: ../index.php?p=colaborador' . ($qs !== '' ? '&' . $qs : ''), true, 302);
exit;
