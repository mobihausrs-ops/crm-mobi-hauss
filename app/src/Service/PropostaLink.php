<?php
// Lote 2 (v1.2.0), item 2.2: link público da proposta para o cliente aceitar ou pedir ajuste.
// Token = HMAC-SHA256(semente aleatória de 32 bytes da proposta, chave do config.php): 64 caracteres hexadecimais.
// No banco ficam só a semente e o sha256 do token (índice único): quem lê só o banco não consegue montar o link, e o
// vendedor pode copiar o mesmo link de novo na ficha (o servidor recalcula). "Gerar novo link" troca a semente e o
// link anterior deixa de funcionar. O link vale enquanto a proposta é a versão atual enviada e está dentro da validade.
declare(strict_types=1);

final class PropostaLink
{
    /** Token do link (null se a proposta ainda não tem link). */
    public static function token(array $p): ?string
    {
        $s = (string) ($p['link_semente'] ?? '');
        if (!preg_match('/^[a-f0-9]{64}$/', $s)) {
            return null;
        }
        return hash_hmac('sha256', 'proposta-link:' . (int) $p['id'] . ':' . $s, self::chave());
    }

    public static function url(string $token): string
    {
        return url('/proposta?t=' . $token);
    }

    /** Cria (ou troca, com $novo) a semente. Devolve o token. Exige proposta que pode ir para o cliente. */
    public static function gerar(array $p, bool $novo): string
    {
        $motivo = self::impedimento($p);
        if ($motivo !== null) {
            throw new ErroValidacao($motivo);
        }
        if (!$novo && ($t = self::token($p)) !== null) {
            return $t;
        }
        $p['link_semente'] = bin2hex(random_bytes(32));
        $token = (string) self::token($p);
        PropostaRepository::atualizar((int) $p['id'], ['link_semente' => $p['link_semente'], 'link_hash' => hash('sha256', $token), 'link_gerado_em' => agora_utc()]);
        return $token;
    }

    /** Motivo pelo qual a proposta não pode ter link agora (null = pode). */
    public static function impedimento(array $p): ?string
    {
        if (DescontoAprovacao::bloqueada($p)) {
            return $p['aprovacao_status'] === 'pendente' ? 'O desconto desta proposta aguarda a aprovação do gestor.' : 'O desconto desta proposta foi recusado pelo gestor. Faça uma nova versão.';
        }
        if (!in_array($p['status'], ['enviada', 'aceita'], true)) {
            return 'Só proposta enviada pode ter link para o cliente. Marque a proposta como enviada primeiro.';
        }
        if (empty($p['valida_ate'])) {
            return 'Informe a validade da proposta (faça uma nova versão com "Válida até") para gerar o link.';
        }
        if ($p['status'] === 'enviada' && $p['valida_ate'] < Periodo::hojeLocal()) {
            return 'Esta proposta já venceu. Faça uma nova versão com nova validade.';
        }
        return null;
    }

    /** Proposta pelo token do link (com o nome do cliente e os dados da oportunidade), ou null. */
    public static function buscar(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $hash = hash('sha256', $token);
        $p = Db::linha(
            "SELECT p.*, o.funil_id, o.etapa_id, o.vendedor_id, o.contato_id, o.excluido_em AS op_excluida, c.nome AS cliente_nome
             FROM propostas p JOIN oportunidades o ON o.id = p.oportunidade_id JOIN contatos c ON c.id = o.contato_id
             WHERE p.link_hash = ?",
            [$hash]
        );
        if (!$p || $p['op_excluida'] !== null || !hash_equals((string) $p['link_hash'], $hash) || !hash_equals((string) self::token($p), $token)) {
            return null;
        }
        return $p;
    }

    /**
     * Situação para o cliente: ok (pode aceitar), aceita, substituida, vencida, indisponivel.
     * Só a última versão enviada (não substituída) pode ser aceita.
     */
    public static function situacao(array $p): string
    {
        if ($p['status'] === 'aceita') {
            return 'aceita';
        }
        if ($p['status'] === 'substituida') {
            return 'substituida';
        }
        $maisNova = (int) Db::valor(
            "SELECT COUNT(*) FROM propostas WHERE oportunidade_id = ? AND versao > ? AND status IN ('enviada','aceita','recusada','substituida')",
            [(int) $p['oportunidade_id'], (int) $p['versao']]
        );
        if ($maisNova > 0) {
            return 'substituida';
        }
        if ($p['status'] !== 'enviada' || DescontoAprovacao::bloqueada($p)) {
            return 'indisponivel';
        }
        if (empty($p['valida_ate']) || $p['valida_ate'] < Periodo::hojeLocal()) {
            return 'vencida';
        }
        return 'ok';
    }

    /** Primeiro nome do cliente (a página pública não mostra mais nada da pessoa). */
    public static function primeiroNome(string $nome): string
    {
        $n = trim(preg_split('/\s+/u', trim($nome))[0] ?? '');
        return $n !== '' ? mb_substr($n, 0, 40) : 'cliente';
    }

    private static function chave(): string
    {
        $k = (string) Config::get('app.chave', '');
        return $k !== '' ? $k : 'crm-mobi-hauss';
    }
}
