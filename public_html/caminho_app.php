<?php
// Onde fica a pasta /app (fora da pasta pública).
// Padrão: ao lado de public_html. Se na Hostinger o app ficar em outro lugar,
// ajuste APP_BOOT para o caminho completo de app/bootstrap.php.
define('APP_BOOT', dirname(__DIR__) . '/app/bootstrap.php');
