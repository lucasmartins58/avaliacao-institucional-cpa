<?php
// Atalho do QR Code: docentes/ -> tela de acesso do perfil docente (funciona em qualquer servidor, sem regras de reescrita)
$qs = $_SERVER['QUERY_STRING'] ?? '';
header('Location: ../index.php?p=docente' . ($qs !== '' ? '&' . $qs : ''), true, 302);
exit;
