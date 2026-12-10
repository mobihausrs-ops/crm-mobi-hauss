<?php
// Lote 1 (v1.1.0), item 1.4: checklist de qualificação na ficha. Os itens são editáveis pelo gestor
// (Configurações > Padrões de venda). Marcar o lead como qualificado (pela etapa ou pela ficha) exige todos os itens
// atuais marcados; completar o checklist marca o lead como qualificado, o que alimenta o evento QualifiedLead
// (Etapa 6, Eventos::aoAtualizarOportunidade). Lista vazia = sem exigência (como antes da v1.1.0).
declare(strict_types=1);

final class Qualificacao
{
    public const CHAVE = 'qualificacao_itens';
    public const PADRAO = [
        'Mora na área de entrega da loja',
        'Prazo da obra ou da mudança em até 6 meses',
        'Ambiente definido (o que quer projetar)',
        'Orçamento compatível com o projeto',
    ];
    public const MAX_ITENS = 10;

    /** Itens atuais do checklist (texto). */
    public static function itens(): array
    {
        $v = ConfiguracaoRepository::get(self::CHAVE);
        if ($v === null) {
            return self::PADRAO;
        }
        $l = json_decode($v, true);
        return is_array($l) ? array_values(array_filter($l, 'is_string')) : self::PADRAO;
    }

    /** Textos marcados na oportunidade. */
    public static function marcados(array $op): array
    {
        $l = json_decode((string) ($op['qualificacao_json'] ?? ''), true);
        return is_array($l) ? array_values(array_filter($l, 'is_string')) : [];
    }

    /** Itens atuais que faltam marcar. */
    public static function faltam(array $op): array
    {
        return array_values(array_diff(self::itens(), self::marcados($op)));
    }

    public static function completo(array $op): bool
    {
        return self::faltam($op) === [];
    }

    /** Mensagem do bloqueio (mesma na tela e no servidor). */
    public static function mensagemBloqueio(array $op): string
    {
        $f = self::faltam($op);
        return 'Para marcar como qualificado, complete o checklist de qualificação na ficha (aba Dados). Falta: ' . implode('; ', $f) . '.';
    }

    /**
     * Grava os itens marcados (só os que existem na lista atual). Se ficou completo e o lead ainda não é
     * qualificado (e não está em "não qualificado"), marca qualificado = 1. Devolve true se qualificou agora.
     */
    public static function salvar(int $oportunidadeId, array $marcados): bool
    {
        $op = OportunidadeRepository::buscar($oportunidadeId);
        if (!$op) {
            throw new ErroValidacao('Oportunidade não encontrada.');
        }
        $itens = self::itens();
        $ok = array_values(array_intersect($itens, array_map('strval', $marcados)));
        $mud = ['qualificacao_json' => json_encode($ok, JSON_UNESCAPED_UNICODE)];
        $completo = $itens !== [] && count($ok) === count($itens);
        $mud['qualificacao_em'] = $completo ? ($op['qualificacao_em'] ?? agora_utc()) : null;
        $qualificou = false;
        if ($completo && (string) $op['qualificado'] !== '1' && $op['etapa_tipo'] !== 'nao_qualificado') {
            $mud['qualificado'] = 1;
            $qualificou = true;
        }
        OportunidadeRepository::atualizar($oportunidadeId, $mud);
        Auditoria::registrar('qualificacao_checklist', 'oportunidades', $oportunidadeId, ['marcados' => count($ok), 'total' => count($itens), 'qualificou' => $qualificou]);
        if ($qualificou) {
            Eventos::aoAtualizarOportunidade($oportunidadeId);
        }
        return $qualificou;
    }

    /** Lista de itens a partir do texto da tela (um por linha). */
    public static function deTexto(string $texto): array
    {
        $r = [];
        foreach (preg_split('/\R/u', $texto) ?: [] as $l) {
            $l = trim(preg_replace('/\s+/u', ' ', $l) ?? '');
            if ($l !== '' && !in_array($l, $r, true)) {
                $r[] = mb_substr($l, 0, 120);
            }
        }
        return array_slice($r, 0, self::MAX_ITENS);
    }
}
