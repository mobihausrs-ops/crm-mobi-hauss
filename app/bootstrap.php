<?php
// Inicialização comum: autoload, configuração, erros, fuso e sessão.
declare(strict_types=1);

define('APP_DIR', __DIR__);
define('STORAGE_DIR', APP_DIR . '/storage');

// Autoload simples: procura a classe nas pastas de src/
spl_autoload_register(static function (string $classe): void {
    if (!preg_match('/^[A-Za-z0-9_]+$/', $classe)) {
        return;
    }
    foreach (['Core', 'Repository', 'Service', 'Controller'] as $pasta) {
        $arquivo = APP_DIR . "/src/$pasta/$classe.php";
        if (is_file($arquivo)) {
            require $arquivo;
            return;
        }
    }
});

require APP_DIR . '/src/Core/helpers.php';

// Tudo é gravado em UTC; a exibição converte para o fuso configurado
date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');

Config::carregar(APP_DIR . '/config.php');

// Erros nunca aparecem para o usuário em produção; vão para o log
error_reporting(E_ALL);
ini_set('display_errors', Config::get('app.debug', false) ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', STORAGE_DIR . '/logs/php-erros.log');

// Parâmetros de URL em forma de lista (?q[]=x) não são usados pelo sistema: descarta para não gerar erro
foreach ($_GET as $k => $v) {
    if (is_array($v)) {
        unset($_GET[$k]);
    }
}

set_error_handler(static function (int $nivel, string $msg, string $arquivo, int $linha): bool {
    if (!(error_reporting() & $nivel)) {
        return false;
    }
    throw new ErrorException($msg, 0, $nivel, $arquivo, $linha);
});

set_exception_handler(static function (Throwable $e): void {
    Log::erro('Exceção não tratada', [
        'tipo' => get_class($e),
        'msg' => $e->getMessage(),
        'arquivo' => basename($e->getFile()) . ':' . $e->getLine(),
    ]);
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, 'Erro: ' . $e->getMessage() . PHP_EOL);
        exit(1);
    }
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (Config::get('app.debug', false)) {
        echo '<pre>' . h((string) $e) . '</pre>';
        return;
    }
    View::erro(500, 'Algo deu errado', 'Tente de novo em instantes. Se continuar, avise o responsável pelo sistema.');
});
