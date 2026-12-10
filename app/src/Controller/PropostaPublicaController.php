<?php
// Lote 2 (v1.2.0), item 2.2: página pública da proposta (sem login), aberta pelo link que o vendedor envia.
// Mostra só o primeiro nome do cliente e a proposta; nada de telefone, endereço, funil ou anotações.
// Proteções: token de 256 bits conferido pelo hash (PropostaLink), CSRF da sessão em todo POST (Roteador),
// limite por IP de tokens errados (30 em 15 min) e de respostas (10 por hora), cabeçalhos de segurança e noindex.
declare(strict_types=1);

final class PropostaPublicaController
{
    private const ACAO_TOKEN = 'proposta_link';
    private const ACAO_RESPOSTA = 'proposta_resposta';

    public static function ver(): void
    {
        $token = (string) ($_GET['t'] ?? '');
        $p = self::proposta($token);
        $sit = PropostaLink::situacao($p);
        $nome = PropostaLink::primeiroNome((string) $p['cliente_nome']);
        $dados = ['titulo' => 'Proposta v' . (int) $p['versao'], 'situacao' => $sit, 'token' => $token, 'nomeCliente' => $nome, 'p' => $p, 'doc' => null];
        if (in_array($sit, ['ok', 'aceita'], true)) {
            $dados['doc'] = PropostaDocumento::dados($p, $nome, static fn($i) => url('/proposta/imagem?t=' . $token . '&i=' . (int) $i['id']));
        }
        View::render('propostas/publica', $dados, 'propostas/layout');
    }

    /** POST: acao = aceitar (exige a confirmação) ou ajuste (comentário opcional). */
    public static function responder(): void
    {
        if (LimiteTentativas::excedido(self::ACAO_RESPOSTA, 10, 60)) {
            self::pagina(429, 'Muitas tentativas', 'Aguarde alguns minutos e tente de novo, ou fale com a loja.');
        }
        LimiteTentativas::registrar(self::ACAO_RESPOSTA);
        $token = post_texto('t', 64);
        $p = self::proposta($token);
        $volta = '/proposta?t=' . $token;
        $acao = post_texto('acao', 10);
        $ip = mb_substr(ip_cliente(), 0, 45);
        $nav = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
        if ($acao === 'aceitar') {
            if (post_bool('confirmo') !== 1) {
                Flash::erro('Para aceitar, marque a confirmação "Li e aceito esta proposta".');
                redirecionar($volta);
            }
            $r = PropostaAceite::aceitar($p, $ip, $nav);
            if ($r === null) {
                Flash::sucesso('Proposta aceita! Obrigado. A loja vai falar com você para confirmar o contrato e a entrada.');
            }
        } elseif ($acao === 'ajuste') {
            $r = PropostaAceite::pedirAjuste($p, post_texto('comentario', 1000), $ip, $nav);
            if ($r === null) {
                Flash::sucesso('Pedido de ajuste enviado. A loja vai falar com você em breve.');
            }
        } else {
            Flash::erro('Escolha aceitar ou pedir ajuste.');
        }
        redirecionar($volta);
    }

    /**
     * POST com o CSRF da sessão vencido (página aberta por muitas horas ou navegador que perdeu o cookie): nada é gravado;
     * volta para a mesma proposta com um aviso, para o cliente clicar de novo (chamado por Csrf::exigir).
     */
    public static function sessaoExpirada(): void
    {
        $token = post_texto('t', 64);
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return; // segue para a página 403 comum
        }
        Flash::erro('A página ficou aberta por muito tempo e nada foi registrado. Confira a proposta e clique de novo.');
        redirecionar('/proposta?t=' . $token);
    }

    /** Imagem da proposta pelo link (só enquanto a proposta aparece para o cliente). */
    public static function imagem(): void
    {
        $p = self::proposta((string) ($_GET['t'] ?? ''));
        $img = PropostaImagens::buscar((int) ($_GET['i'] ?? 0), (int) $p['id']);
        if (!$img || !in_array(PropostaLink::situacao($p), ['ok', 'aceita'], true)) {
            http_response_code(404);
            exit;
        }
        PropostaImagens::enviar($img);
    }

    /** Proposta do token ou página amigável de link inválido (e conta a tentativa). */
    private static function proposta(string $token): array
    {
        if (LimiteTentativas::excedido(self::ACAO_TOKEN, 30, 15)) {
            self::pagina(429, 'Muitas tentativas', 'Aguarde alguns minutos e tente de novo, ou fale com a loja.');
        }
        if (AtualizacaoBanco::pendente()) {
            self::pagina(503, 'Volte em alguns minutos', 'Estamos atualizando o sistema. Tente abrir o link de novo em alguns minutos.');
        }
        $p = $token !== '' ? PropostaLink::buscar($token) : null;
        if (!$p) {
            LimiteTentativas::registrar(self::ACAO_TOKEN);
            self::pagina(404, 'Link inválido', 'Este link de proposta não existe ou foi trocado pela loja. Peça o link atualizado ao seu vendedor.');
        }
        return $p;
    }

    private static function pagina(int $codigo, string $titulo, string $msg): never
    {
        http_response_code($codigo);
        View::render('propostas/publica', ['titulo' => $titulo, 'situacao' => 'erro', 'mensagem' => $msg, 'doc' => null], 'propostas/layout');
        exit;
    }
}
