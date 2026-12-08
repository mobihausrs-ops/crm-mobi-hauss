<?php
// Regras dos contatos: validação, deduplicação por WhatsApp, mesclagem e exclusão LGPD.
declare(strict_types=1);

final class ContatoService
{
    /** Valida e normaliza os dados do formulário. Lança ErroValidacao. */
    public static function validar(array $d): array
    {
        $erros = [];
        $nome = trim((string) ($d['nome'] ?? ''));
        if ($nome === '') {
            $erros[] = 'informe o nome';
        }
        $whats = Telefone::normalizar((string) ($d['whatsapp'] ?? ''));
        if ($whats === null) {
            $erros[] = 'informe um WhatsApp válido com DDD';
        }
        $email = trim((string) ($d['email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erros[] = 'o e-mail não é válido';
        }
        $uf = strtoupper(trim((string) ($d['uf'] ?? '')));
        if ($uf !== '' && !preg_match('/^[A-Z]{2}$/', $uf)) {
            $erros[] = 'a UF deve ter 2 letras';
        }
        $cep = preg_replace('/\D/', '', (string) ($d['cep'] ?? '')) ?? '';
        if ($cep !== '' && strlen($cep) !== 8) {
            $erros[] = 'o CEP deve ter 8 números';
        }
        $aniv = trim((string) ($d['aniversario'] ?? ''));
        if ($aniv !== '' && !Periodo::dataValida($aniv)) {
            $erros[] = 'data de aniversário inválida';
        }
        if ($erros) {
            throw new ErroValidacao('Confira: ' . implode(', ', $erros) . '.');
        }
        $t = static fn(string $c, int $max) => ($v = trim((string) ($d[$c] ?? ''))) === '' ? null : mb_substr($v, 0, $max);
        return [
            'nome' => mb_substr($nome, 0, 150),
            'whatsapp' => $whats,
            'whatsapp_variante' => Telefone::variante($whats),
            'email' => $email !== '' ? mb_strtolower(mb_substr($email, 0, 190)) : null,
            'cidade' => $t('cidade', 100),
            'uf' => $uf !== '' ? $uf : null,
            'bairro' => $t('bairro', 100),
            'cep' => $cep !== '' ? $cep : null,
            'endereco' => $t('endereco', 255),
            'aniversario' => $aniv !== '' ? $aniv : null,
            'cliente_recorrente' => !empty($d['cliente_recorrente']) ? 1 : 0,
            'consentimento_origem' => $t('consentimento_origem', 120),
            'observacoes' => $t('observacoes', 5000),
        ];
    }

    /**
     * Cria ou atualiza. Na criação, se o WhatsApp já existe (qualquer variante), não cria:
     * devolve ['existe' => id do contato existente].
     */
    public static function salvar(?int $id, array $d): array
    {
        $v = self::validar($d);
        Telefone::travar($v['whatsapp']);
        try {
            $outro = ContatoRepository::buscarPorWhatsapp($v['whatsapp']);
            if ($outro && (int) $outro['id'] !== (int) $id) {
                return ['existe' => (int) $outro['id']];
            }
            // O número pode estar guardado num contato mesclado (apelido) deste ou de outro cadastro
            $numeros = array_values(array_filter([$v['whatsapp'], Telefone::variante($v['whatsapp'])]));
            $marc = implode(',', array_fill(0, count($numeros), '?'));
            $conflito = Db::valor(
                "SELECT id FROM contatos WHERE (whatsapp IN ($marc) OR whatsapp_variante IN ($marc)) AND id <> ? LIMIT 1",
                array_merge($numeros, $numeros, [(int) $id])
            );
            if ($conflito) {
                throw new ErroValidacao('Este WhatsApp já está guardado em outro cadastro (um contato mesclado). Use o cadastro principal.');
            }
            if ($id) {
                ContatoRepository::atualizar($id, $v);
                Auditoria::registrar('contato_editado', 'contatos', $id);
                return ['id' => $id];
            }
            $novo = ContatoRepository::criar($v);
            Auditoria::registrar('contato_criado', 'contatos', $novo);
            return ['id' => $novo];
        } finally {
            Telefone::destravar($v['whatsapp']);
        }
    }

    /**
     * Mescla o contato $removerId no $manterId (ex.: o casal falando de dois números).
     * Move oportunidades, conversas e toques; completa campos vazios; o removido vira apelido
     * (excluido_em + contato_mesclado_em_id), para o número dele continuar achando o principal.
     */
    public static function mesclar(int $manterId, int $removerId): void
    {
        if ($manterId === $removerId) {
            throw new ErroValidacao('Escolha dois contatos diferentes.');
        }
        $manter = ContatoRepository::buscar($manterId);
        $remover = ContatoRepository::buscar($removerId);
        if (!$manter || !$remover) {
            throw new ErroValidacao('Contato não encontrado.');
        }
        Db::transacao(static function () use ($manter, $remover, $manterId, $removerId): void {
            Db::q('UPDATE oportunidades SET contato_id = ?, atualizado_em = ? WHERE contato_id = ?', [$manterId, agora_utc(), $removerId]);
            Db::q('UPDATE conversas SET contato_id = ?, atualizado_em = ? WHERE contato_id = ?', [$manterId, agora_utc(), $removerId]);
            Db::q('UPDATE toques_anuncio SET contato_id = ? WHERE contato_id = ?', [$manterId, $removerId]);
            // Completa campos vazios do principal com os do removido
            $completar = [];
            foreach (['email', 'cidade', 'uf', 'bairro', 'cep', 'endereco', 'aniversario', 'consentimento_origem'] as $c) {
                if (($manter[$c] === null || $manter[$c] === '') && $remover[$c] !== null && $remover[$c] !== '') {
                    $completar[$c] = $remover[$c];
                }
            }
            if ((int) $remover['cliente_recorrente'] === 1) {
                $completar['cliente_recorrente'] = 1;
            }
            if ($remover['observacoes']) {
                $completar['observacoes'] = trim(($manter['observacoes'] ?? '') . "\n\n[Mesclado] " . $remover['observacoes']);
            }
            ContatoRepository::atualizar($manterId, $completar);
            // Se o principal foi criado depois do removido, herda a data mais antiga (primeiro contato)
            if ($remover['criado_em'] < $manter['criado_em']) {
                Db::q('UPDATE contatos SET criado_em = ? WHERE id = ?', [$remover['criado_em'], $manterId]);
            }
            Db::q(
                'UPDATE contatos SET contato_mesclado_em_id = ?, excluido_em = ?, atualizado_em = ? WHERE id = ?',
                [$manterId, agora_utc(), agora_utc(), $removerId]
            );
            // Quem tinha sido mesclado no removido passa a apontar para o principal
            Db::q('UPDATE contatos SET contato_mesclado_em_id = ? WHERE contato_mesclado_em_id = ?', [$manterId, $removerId]);
        });
        Auditoria::registrar('contatos_mesclados', 'contatos', $manterId, ['removido_id' => $removerId]);
    }

    /**
     * Exclusão LGPD a pedido do cliente: apaga de verdade contato, oportunidades, anotações,
     * conversas, mensagens, arquivos de propostas e de mídia do WhatsApp e os payloads do webhook com o número.
     * A auditoria guarda só o ID e a data.
     */
    public static function excluirLgpd(int $contatoId): void
    {
        $c = ContatoRepository::buscar($contatoId);
        if (!$c) {
            throw new ErroValidacao('Contato não encontrado.');
        }
        // Inclui os contatos que foram mesclados neste (são apelidos com outros números da mesma pessoa)
        $ids = array_map('intval', array_column(
            Db::todas('SELECT id FROM contatos WHERE id = ? OR contato_mesclado_em_id = ?', [$contatoId, $contatoId]),
            'id'
        ));
        $marc = implode(',', array_fill(0, count($ids), '?'));
        $ops = array_map('intval', array_column(Db::todas("SELECT id FROM oportunidades WHERE contato_id IN ($marc)", $ids), 'id'));
        $arquivos = array_column(PropostaRepository::arquivosDasOportunidades($ops), 'arquivo');
        // WhatsApp (Etapa 4): arquivos de mídia, status por wamid e payloads brutos do webhook com o número ou o BSUID
        $midias = Db::todas(
            "SELECT m.wamid, m.midia_caminho FROM mensagens m JOIN conversas cv ON cv.id = m.conversa_id WHERE cv.contato_id IN ($marc)",
            $ids
        );
        $chaves = [];
        foreach (Db::todas("SELECT whatsapp, whatsapp_variante, wa_user_id FROM contatos WHERE id IN ($marc)", $ids) as $n) {
            foreach ([$n['whatsapp'], $n['whatsapp_variante']] as $num) {
                $d = preg_replace('/\D/', '', (string) $num);
                if (strlen((string) $d) >= 8) {
                    $chaves[] = '"' . $d . '"';
                }
            }
            if ($n['wa_user_id']) {
                $chaves[] = json_encode((string) $n['wa_user_id']);
            }
        }
        foreach (Db::todas("SELECT DISTINCT wa_id, wa_user_id FROM conversas WHERE contato_id IN ($marc)", $ids) as $cv) {
            if ($cv['wa_id']) {
                $chaves[] = '"' . $cv['wa_id'] . '"';
            }
            if ($cv['wa_user_id']) {
                $chaves[] = json_encode((string) $cv['wa_user_id']);
            }
        }
        $chaves = array_values(array_unique($chaves));
        Db::transacao(static function () use ($ids, $marc, $ops, $midias, $chaves): void {
            $wamids = array_values(array_filter(array_column($midias, 'wamid')));
            foreach (array_chunk($wamids, 500) as $lote) {
                Db::q('DELETE FROM mensagem_status WHERE wamid IN (' . implode(',', array_fill(0, count($lote), '?')) . ')', $lote);
            }
            foreach ($chaves as $ch) {
                // O número aparece entre aspas no JSON ("wa_id":"5511...", "from":"5511..."): apaga o payload inteiro
                Db::q("DELETE FROM webhook_log WHERE origem = 'whatsapp' AND payload_json LIKE ?", ['%' . ContatoRepository::escaparLike($ch) . '%']);
            }
            if ($ops) {
                $mo = implode(',', array_fill(0, count($ops), '?'));
                // Registros de auditoria das oportunidades e contatos apagados (não guardar rastros pessoais)
                Db::q("DELETE FROM auditoria WHERE entidade = 'oportunidades' AND entidade_id IN ($mo)", array_map('strval', $ops));
                // Etapa 9: auditoria de pedidos, assistências e compromissos das oportunidades apagadas (o CASCADE apaga os registros)
                $filhos = [
                    'pedidos' => "SELECT id FROM pedidos WHERE oportunidade_id IN ($mo)",
                    'assistencias' => "SELECT a.id FROM assistencias a JOIN pedidos p ON p.id = a.pedido_id WHERE p.oportunidade_id IN ($mo)",
                    'compromissos' => "SELECT id FROM compromissos WHERE oportunidade_id IN ($mo)",
                ];
                foreach ($filhos as $entidade => $sql) {
                    $idsFilhos = array_map('strval', array_column(Db::todas($sql, $ops), 'id'));
                    foreach (array_chunk($idsFilhos, 500) as $lote) {
                        Db::q('DELETE FROM auditoria WHERE entidade = ? AND entidade_id IN (' . implode(',', array_fill(0, count($lote), '?')) . ')', array_merge([$entidade], $lote));
                    }
                }
                // Etapa 6: fila da API de Conversões (payload_json tem o ctwa_clid). A chave estrangeira é SET NULL,
                // então sem isto as linhas ficariam órfãs com o identificador do clique.
                Db::q("DELETE FROM eventos_conversao WHERE oportunidade_id IN ($mo)", $ops);
            }
            Db::q("DELETE FROM auditoria WHERE entidade = 'contatos' AND entidade_id IN ($marc)", array_map('strval', $ids));
            // CASCADE apaga oportunidades, ambientes, propostas, anotações, histórico, tarefas, conversas, mensagens, toques
            Db::q("UPDATE contatos SET contato_mesclado_em_id = NULL WHERE id IN ($marc)", $ids);
            Db::q("DELETE FROM contatos WHERE id IN ($marc)", $ids);
        });
        foreach ($arquivos as $a) {
            $caminho = Propostas::caminhoArquivo((string) $a);
            if ($caminho && is_file($caminho)) {
                @unlink($caminho);
            }
        }
        foreach ($midias as $m) {
            WhatsappMidia::apagarArquivo($m['midia_caminho']);
        }
        Auditoria::registrar('exclusao_lgpd', 'contatos', $contatoId, ['data' => agora_utc()]);
    }
}
