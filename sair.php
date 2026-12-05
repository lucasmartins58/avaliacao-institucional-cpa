<?php
require __DIR__ . '/app/bootstrap.php';
unset($_SESSION['participante']);
session_regenerate_id(true);
flash('Você saiu. Obrigado por participar!');
redirect('index.php');
