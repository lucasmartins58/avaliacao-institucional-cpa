<?php
// Atalho do QR Code: discentes/ -> tela de acesso do perfil discente (funciona em qualquer servidor, sem regras de reescrita)
$qs = $_SERVER['QUERY_STRING'] ?? '';
header('Location: ../index.php?p=discente' . ($qs !== '' ? '&' . $qs : ''), true, 302);
exit;
