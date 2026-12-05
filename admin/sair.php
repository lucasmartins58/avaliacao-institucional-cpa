<?php
require __DIR__ . '/../app/admin.php';
unset($_SESSION['admin']);
session_regenerate_id(true);
redirect('admin/index.php');
