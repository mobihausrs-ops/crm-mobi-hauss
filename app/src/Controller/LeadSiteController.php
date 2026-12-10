<?php
// Lote 3 (v1.3.0), item 3.3: POST público /api/lead-site (formulário do site da loja). Chamado por index.php ANTES da
// sessão e do Roteador: não há login nem token CSRF (o site é outro domínio). Proteções:
// - origem: o cabeçalho Origin (ou, sem ele, o Referer) precisa ser um endereço permitido em Padrões de venda; CORS só
//   para essas origens, sem cookies (Access-Control-Allow-Credentials nunca é enviado);
// - campo isca (honeypot "site_url"): preenchido → responde "ok" sem gravar nada;
// - limite por IP: 5 envios a cada 10 minutos (LimiteTentativas, só o hash do IP); corpo até 20 KB;
// - consentimento LGPD obrigatório (data, IP, navegador, página e versão do texto ficam em lead_consentimentos).
// Cria o lead com a origem "Site" e o vendedor padrão (LeadEntrada). Nunca envia mensagem.
// Resposta: JSON quando o site envia por fetch (Accept: application/json); sem JavaScript, redireciona para a página de
// obrigado configurada ou mostra uma página simples.
declare(strict_types=1);

final class LeadSiteController
{
    private const ACAO = 'lead_site';
    private const MAX_BYTES = 20480;

    public static function receber(): never
    {
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: no-referrer');
        $metodo = Requisicao::metodo();
        $origemCab = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        $cors = $origemCab !== '' && FormularioSite::origemPermitida($origemCab);
        header('Vary: Origin');
        if ($cors) {
            header('Access-Control-Allow-Origin: ' . FormularioSite::normalizar($origemCab));
        }
        if ($metodo === 'OPTIONS') {
            if (!$cors) {
                self::fim(403, 'Origem não permitida.');
            }
            header('Access-Control-Allow-Methods: POST, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type, Accept');
            header('Access-Control-Max-Age: 600');
            http_response_code(204);
            exit;
        }
        if ($metodo !== 'POST') {
            header('Allow: POST, OPTIONS');
            self::fim(405, 'Use o formulário do site.');
        }
        if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > self::MAX_BYTES) {
            self::fim(413, 'Envio grande demais.');
        }
        $origem = FormularioSite::origemDaRequisicao();
        if ($origem === null || !FormularioSite::origemPermitida($origem)) {
            self::fim(403, 'Este formulário só pode ser enviado pelo site da loja.');
        }
        if (AtualizacaoBanco::pendente()) {
            self::fim(503, 'Estamos atualizando o sistema. Tente de novo em alguns minutos ou chame a gente no WhatsApp.');
        }
        if (!FormularioSite::ativo()) {
            self::fim(503, 'O formulário está desligado no momento. Chame a gente no WhatsApp.');
        }
        if (LimiteTentativas::excedido(self::ACAO, 5, 10)) {
            self::fim(429, 'Muitos envios seguidos. Aguarde alguns minutos ou chame a gente no WhatsApp.');
        }
        LimiteTentativas::registrar(self::ACAO);
        if (post_texto('site_url', 200) !== '') {
            Log::aviso('Formulário do site: envio recusado pelo campo isca'); // sem dados pessoais
            self::sucesso();
        }
        $nome = preg_replace('/\s+/u', ' ', post_texto('nome', 150)) ?? '';
        $whats = Telefone::normalizar(post_texto('whatsapp', 30));
        $email = post_texto('email', 190);
        $erros = [];
        if (mb_strlen($nome) < 2 || preg_match('#https?://|www\.|[<>]#i', $nome)) {
            $erros[] = 'informe o seu nome';
        }
        if ($whats === null) {
            $erros[] = 'informe um WhatsApp válido com DDD';
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erros[] = 'confira o e-mail';
        }
        if (post_bool('consentimento') !== 1) {
            $erros[] = 'marque a autorização de uso dos dados';
        }
        if ($erros) {
            self::fim(422, 'Confira: ' . implode(', ', $erros) . '.');
        }
        $utm = array_filter([
            'origem' => post_texto('utm_source', 100), 'meio' => post_texto('utm_medium', 100), 'campanha' => post_texto('utm_campaign', 100),
        ]);
        $msg = post_texto('mensagem', 1000);
        if ($utm) {
            $msg .= ($msg !== '' ? ' ' : '') . '(UTM: ' . implode(', ', array_map(static fn($k, $v) => "$k=$v", array_keys($utm), $utm)) . ')';
        }
        $pagina = post_texto('pagina', 250);
        try {
            LeadEntrada::registrar([
                'nome' => $nome, 'whatsapp' => $whats, 'email' => $email, 'cidade' => post_texto('cidade', 100), 'mensagem' => $msg,
                'origem_id' => LeadEntrada::origemId('origem_site_id'), 'rotulo' => 'formulário do site',
                'chave' => 'lead_site:' . bin2hex(random_bytes(8)),
                'consentimento' => [
                    'versao' => preg_match('/^[a-z0-9.-]{1,20}$/i', post_texto('versao_consentimento', 20)) ? post_texto('versao_consentimento', 20) : FormularioSite::VERSAO_CONSENTIMENTO,
                    'ip' => ip_cliente(), 'navegador' => (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''),
                    'pagina' => FormularioSite::urlDoSite($pagina) ? $pagina : '',
                ],
            ]);
        } catch (ErroValidacao $e) {
            self::fim(503, 'Não foi possível registrar agora. Tente de novo em instantes ou chame a gente no WhatsApp.');
        } catch (Throwable $e) {
            Log::erro('Formulário do site: falha ao gravar o lead', ['tipo' => get_class($e), 'msg' => $e->getMessage()]);
            self::fim(500, 'Não foi possível registrar agora. Tente de novo em instantes ou chame a gente no WhatsApp.');
        }
        self::sucesso();
    }

    private static function sucesso(): never
    {
        $msg = 'Recebemos seus dados! Em breve falamos com você pelo WhatsApp.';
        $obrigado = FormularioSite::obrigadoUrl();
        if (Requisicao::querJson()) {
            Resposta::json(['ok' => true, 'msg' => $msg] + ($obrigado !== '' ? ['redirecionar' => $obrigado] : []));
        }
        if ($obrigado !== '') {
            header('Location: ' . $obrigado, true, 303);
            exit;
        }
        self::pagina(200, 'Obrigado!', $msg);
    }

    private static function fim(int $codigo, string $msg): never
    {
        if (Requisicao::querJson()) {
            Resposta::json(['ok' => false, 'erro' => $msg], $codigo);
        }
        self::pagina($codigo, $codigo === 422 ? 'Confira os dados' : 'Não foi possível enviar', $msg);
    }

    /** Página mínima para o envio sem JavaScript (sem layout do CRM, sem sessão). */
    private static function pagina(int $codigo, string $titulo, string $msg): never
    {
        http_response_code($codigo);
        header('Content-Type: text/html; charset=utf-8');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
        $volta = FormularioSite::origens()[0] ?? '';
        echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex"><title>' . h($titulo) . ' · Mobi Hauss</title>'
            . '<style>body{font:16px/1.5 system-ui,sans-serif;max-width:560px;margin:15vh auto;padding:0 20px;color:#101B20;background:#F2EEE5}a{display:inline-block;min-height:44px;line-height:44px;color:#101B20}</style></head>'
            . '<body><h1>' . h($titulo) . '</h1><p>' . h($msg) . '</p>'
            . ($volta !== '' ? '<p><a href="' . h($volta) . '">Voltar para o site</a></p>' : '') . '</body></html>';
        exit;
    }
}
