<?php
// Renderiza views (app/views) dentro do layout, com partials.
declare(strict_types=1);

final class View
{
    /** Página do sistema com menu lateral e cabeçalho. */
    public static function render(string $view, array $dados = [], string $layout = 'layout/app'): void
    {
        Resposta::cabecalhosSeguranca();
        header('Content-Type: text/html; charset=utf-8');
        $conteudo = self::capturar($view, $dados);
        echo self::capturar($layout, $dados + ['conteudo' => $conteudo]);
    }

    /** Captura a saída de um arquivo de view. */
    public static function capturar(string $view, array $dados = []): string
    {
        if (!preg_match('#^[a-z0-9_/]+$#', $view)) {
            throw new InvalidArgumentException('Nome de view inválido');
        }
        $arquivo = APP_DIR . '/views/' . $view . '.php';
        if (!is_file($arquivo)) {
            throw new RuntimeException('View não encontrada: ' . $view);
        }
        extract($dados, EXTR_SKIP);
        ob_start();
        try {
            require $arquivo;
        } catch (Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }

    /** Inclui um partial dentro de uma view. */
    public static function partial(string $nome, array $dados = []): void
    {
        echo self::capturar('partials/' . $nome, $dados);
    }

    /** Página de erro simples (sem depender do banco). */
    public static function erro(int $codigo, string $titulo, string $mensagem): void
    {
        if (!headers_sent()) {
            http_response_code($codigo);
            Resposta::cabecalhosSeguranca();
            header('Content-Type: text/html; charset=utf-8');
        }
        echo self::capturar('erros/erro', ['codigo' => $codigo, 'titulo' => $titulo, 'mensagem' => $mensagem]);
    }
}
