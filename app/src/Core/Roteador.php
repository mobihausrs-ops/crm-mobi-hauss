<?php
// Roteador simples: método + caminho → função. Aceita parâmetros numéricos {id}.
declare(strict_types=1);

final class Roteador
{
    private array $rotas = [];

    public function get(string $caminho, callable $acao): void
    {
        $this->rotas['GET'][$caminho] = $acao;
    }

    public function post(string $caminho, callable $acao): void
    {
        $this->rotas['POST'][$caminho] = $acao;
    }

    public function despachar(string $metodo, string $caminho): void
    {
        if ($metodo === 'HEAD') {
            $metodo = 'GET';
        }
        foreach ($this->rotas[$metodo] ?? [] as $padrao => $acao) {
            $regex = '#^' . preg_replace('#\\\\\{[a-z_]+\\\\\}#', '(\d{1,10})', preg_quote($padrao, '#')) . '$#';
            if (preg_match($regex, $caminho, $m)) {
                array_shift($m);
                if ($metodo === 'POST') {
                    Csrf::exigir();
                }
                $acao(...array_map('intval', $m));
                return;
            }
        }
        // Caminho existe com outro método?
        foreach ($this->rotas as $outro => $lista) {
            if ($outro !== $metodo && isset($lista[$caminho])) {
                http_response_code(405);
                View::erro(405, 'Método não permitido', 'Esta ação não pode ser feita deste jeito.');
                return;
            }
        }
        View::erro(404, 'Página não encontrada', 'O endereço digitado não existe no sistema.');
    }
}
