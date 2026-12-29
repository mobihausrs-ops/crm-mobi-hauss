<?php
// Cache de 5 minutos dos painéis, na tabela painel_cache (sem extensão extra na hospedagem compartilhada).
// Chave = SHA-256 de: painel + versão + escopo dos leads (gestor ou vendedor:ID) + se vê o financeiro
// (Acesso::podeVerFinanceiro) + filtros. Assim quem não vê investimento/ROAS nunca recebe o resultado calculado
// para quem vê, mesmo que um dia o financeiro deixe de ser igual a "é gestor".
declare(strict_types=1);

final class PainelCache
{
    public const SEGUNDOS = 300;
    private const VERSAO = 'v5'; // v5: margem por tipo de produto; v2: funil pela coorte do lead, sem_custo, ROAS com "x"; v3 (Etapa 9): não comparecimento e pós-venda; v4: pós-venda sem pedidos cancelados

    /** Devolve [dados, gerado_em UTC]: do cache, se ainda válido, ou calculando agora. */
    public static function obter(string $painel, array $consulta, callable $calcular): array
    {
        $chave = self::chave($painel, $consulta);
        $agora = agora_utc();
        try {
            $linha = Db::linha('SELECT valor, criado_em FROM painel_cache WHERE chave = ? AND expira_em > ?', [$chave, $agora]);
        } catch (Throwable $e) {
            $linha = null; // tabela ainda não criada (migration 010 pendente): calcula sem cache
        }
        if ($linha) {
            $dados = json_decode((string) $linha['valor'], true);
            if (is_array($dados)) {
                return [$dados, (string) $linha['criado_em']];
            }
        }
        $dados = $calcular();
        try {
            Db::q(
                'INSERT INTO painel_cache (chave, valor, expira_em, criado_em) VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE valor = VALUES(valor), expira_em = VALUES(expira_em), criado_em = VALUES(criado_em)',
                [$chave, json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION), gmdate('Y-m-d H:i:s', strtotime($agora . ' UTC') + self::SEGUNDOS), $agora]
            );
            // Limpeza ocasional das linhas vencidas (1 em cada 20 gravações)
            if (random_int(1, 20) === 1) {
                Db::q('DELETE FROM painel_cache WHERE expira_em < ? LIMIT 1000', [$agora]);
            }
        } catch (Throwable $e) {
            Log::erro('Falha ao gravar o cache do painel', ['msg' => $e->getMessage()]);
        }
        return [$dados, $agora];
    }

    public static function chave(string $painel, array $consulta): string
    {
        ksort($consulta);
        $escopo = Acesso::ehGestor() ? 'gestor' : 'vendedor:' . (int) Auth::id();
        $financeiro = Acesso::podeVerFinanceiro() ? 'fin:1' : 'fin:0';
        return hash('sha256', implode('|', [$painel, self::VERSAO, $escopo, $financeiro, http_build_query($consulta)]));
    }

    /** Apaga todo o cache: depois de salvar metas, meta de ROAS, preço por mensagem, listas (margem), funis/etapas, horário, campanhas e usuários. */
    public static function limpar(): void
    {
        try {
            Db::q('DELETE FROM painel_cache');
        } catch (Throwable) {
        }
    }
}
