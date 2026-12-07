<?php
// Entrada del sistema: si hay sesión válida va al dashboard, si no al login.
require_once __DIR__ . '/config/auth.php';
$sesion = verificarSesion();
header('Location: ' . ($sesion['valido'] ? 'dashboard.php' : 'login.html'));
exit;
