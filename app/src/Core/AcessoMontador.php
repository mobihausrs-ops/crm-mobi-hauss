<?php
// Lote 4 (4.3): o perfil "montador" só usa a tela de montagens do dia. Lista central de rotas permitidas, chamada
// por Auth::exigirLogin() (que o index.php executa antes de toda rota com login). Qualquer outro caminho, inclusive
// os que forem criados depois, responde 403 (JSON para fetch). A conferência de equipe e do dia fica em Montagens.
declare(strict_types=1);

final class AcessoMontador
{
    /** Caminhos liberados ao montador (expressões completas; {n} = número). */
    private const PERMITIDAS = [
        'GET' => ['#^/montagem$#', '#^/montagem/\d{1,10}$#', '#^/montagem/\d{1,10}/fotos/\d{1,10}$#', '#^/montagem/\d{1,10}/termo$#', '#^/conta/senha$#'],
        'POST' => ['#^/montagem/\d{1,10}/(checklist|fotos|fotos/apagar|concluir)$#', '#^/conta/senha$#', '#^/sair$#'],
    ];

    public static function ehMontador(): bool
    {
        return Auth::perfil() === 'montador';
    }

    /** Barra o montador fora da lista. Início (/) leva para as montagens do dia. */
    public static function filtrar(): void
    {
        if (!self::ehMontador()) {
            return;
        }
        $metodo = Requisicao::metodo() === 'HEAD' ? 'GET' : Requisicao::metodo();
        $rota = Requisicao::caminho();
        if ($metodo === 'GET' && $rota === '/') {
            redirecionar('/montagem');
        }
        foreach (self::PERMITIDAS[$metodo] ?? [] as $re) {
            if (preg_match($re, $rota)) {
                return;
            }
        }
        if (Requisicao::querJson() || Retorno::ajax()) {
            Resposta::json(['ok' => false, 'erro' => 'Acesso negado.'], 403);
        }
        http_response_code(403);
        View::erro(403, 'Acesso negado', 'O perfil montador usa só a tela de montagens do dia.');
        exit;
    }
}
