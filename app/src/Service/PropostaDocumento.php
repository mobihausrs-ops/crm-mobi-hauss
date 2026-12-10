<?php
// Lote 2 (v1.2.0), item 2.1: dados do documento da proposta com a marca da loja (página de impressão "Salvar como
// PDF" e página pública do cliente). O preço vem do Promob: o CRM só monta o documento com os ambientes e valores
// digitados. Os ambientes ficam copiados na versão ao salvar (ambientes_json); versão antiga sem cópia usa os atuais.
declare(strict_types=1);

final class PropostaDocumento
{
    public const CAMPOS_EMPRESA = ['empresa_nome', 'empresa_cnpj', 'empresa_whatsapp', 'empresa_email', 'empresa_endereco', 'empresa_cidade', 'empresa_uf'];

    /** Cópia dos ambientes da oportunidade (linha, descrição, valor) para gravar na versão. */
    public static function copiaAmbientes(int $oportunidadeId): ?string
    {
        $l = array_map(static fn($a) => [
            'linha' => $a['linha'] !== null ? (string) $a['linha'] : null,
            'descricao' => $a['descricao'] !== null ? (string) $a['descricao'] : null,
            'valor' => $a['valor'] !== null ? (string) $a['valor'] : null,
        ], AmbienteRepository::daOportunidade($oportunidadeId));
        return $l ? json_encode($l, JSON_UNESCAPED_UNICODE) : null;
    }

    /**
     * Tudo o que o documento mostra. $p = linha da proposta; $clienteNome = nome a exibir (na página pública, só o
     * primeiro nome); $urlImagem = fn(array $img): string com o endereço de cada imagem (logado ou pelo link).
     */
    public static function dados(array $p, string $clienteNome, callable $urlImagem): array
    {
        $amb = json_decode((string) ($p['ambientes_json'] ?? ''), true);
        if (!is_array($amb)) {
            $amb = json_decode((string) self::copiaAmbientes((int) $p['oportunidade_id']), true) ?: [];
        }
        $empresa = [];
        foreach (self::CAMPOS_EMPRESA as $c) {
            $empresa[$c] = (string) ConfiguracaoRepository::get($c, '');
        }
        if ($empresa['empresa_nome'] === '') {
            $empresa['empresa_nome'] = 'Mobi Hauss';
        }
        $imagens = array_map(static fn($i) => ['url' => $urlImagem($i), 'legenda' => (string) ($i['legenda'] ?? '')], PropostaImagens::daProposta((int) $p['id']));
        return [
            'p' => $p,
            'clienteNome' => $clienteNome,
            'ambientesDoc' => array_values(array_filter($amb, 'is_array')),
            'empresa' => $empresa,
            'logo' => PropostaImagens::logoDataUri(),
            'imagens' => $imagens,
            'percentual' => DescontoAprovacao::percentual((string) $p['valor'], (string) $p['desconto']),
        ];
    }
}
