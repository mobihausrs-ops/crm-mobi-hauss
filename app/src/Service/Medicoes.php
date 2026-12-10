<?php
// Lote 4 (4.1): ficha de medição por ambiente (paredes, pontos elétricos/água/gás, observações e fotos do celular).
// Ligada à oportunidade (escopo do vendedor: só abre medição de lead dele), ao compromisso de medição (uma ficha por
// compromisso) e ao pedido, quando já existe. Medidas em centímetros, guardadas como texto numérico ("245.5").
declare(strict_types=1);

final class Medicoes
{
    public const TIPOS_PONTO = ['eletrico' => 'Elétrico (tomada/interruptor)', 'agua' => 'Água/esgoto', 'gas' => 'Gás'];
    public const MAX_PAREDES = 30;
    public const MAX_PONTOS = 60;
    public const MAX_AMBIENTES = 30;
    public const MAX_FOTOS_AMBIENTE = 20;

    /** Medição no escopo do usuário (pela oportunidade), ou null. */
    public static function buscar(int $id): ?array
    {
        $m = Db::linha('SELECT * FROM medicoes WHERE id = ?', [$id]);
        if (!$m || !OportunidadeRepository::buscar((int) $m['oportunidade_id'])) {
            return null;
        }
        if ($m['pedido_id'] === null && ($p = PedidoRepository::daOportunidadeSistema((int) $m['oportunidade_id']))) {
            Db::q('UPDATE medicoes SET pedido_id = ? WHERE id = ?', [(int) $p['id'], $id]); // a venda fechou depois da medição
            $m['pedido_id'] = (int) $p['id'];
        }
        return $m;
    }

    public static function daOportunidade(int $oportunidadeId): array
    {
        return Db::todas(
            'SELECT m.id, m.criado_em, m.compromisso_id, cp.inicio AS compromisso_inicio, u.nome AS criado_por_nome,
                    (SELECT COUNT(*) FROM medicao_ambientes a WHERE a.medicao_id = m.id) AS ambientes
             FROM medicoes m LEFT JOIN compromissos cp ON cp.id = m.compromisso_id LEFT JOIN usuarios u ON u.id = m.criado_por
             WHERE m.oportunidade_id = ? ORDER BY m.id DESC LIMIT 20',
            [$oportunidadeId]
        );
    }

    /**
     * Cria (ou devolve a que já existe para o compromisso). $compromisso já conferido no escopo pelo controller.
     */
    public static function criar(int $oportunidadeId, ?array $compromisso): int
    {
        if ($compromisso) {
            $ja = Db::valor('SELECT id FROM medicoes WHERE compromisso_id = ?', [(int) $compromisso['id']]);
            if ($ja !== null) {
                return (int) $ja;
            }
        }
        $p = PedidoRepository::daOportunidadeSistema($oportunidadeId);
        try {
            Db::q('INSERT INTO medicoes (oportunidade_id, compromisso_id, pedido_id, criado_por, atualizado_por, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$oportunidadeId, $compromisso ? (int) $compromisso['id'] : null, $p ? (int) $p['id'] : null, Auth::id(), Auth::id(), agora_utc(), agora_utc()]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000' && $compromisso) { // duas abas criando ao mesmo tempo: fica a primeira
                return (int) Db::valor('SELECT id FROM medicoes WHERE compromisso_id = ?', [(int) $compromisso['id']]);
            }
            throw $e;
        }
        return Db::ultimoId();
    }

    public static function salvarObservacao(int $id, string $obs): void
    {
        Db::q('UPDATE medicoes SET observacao = ?, atualizado_por = ?, atualizado_em = ? WHERE id = ?', [$obs !== '' ? $obs : null, Auth::id(), agora_utc(), $id]);
    }

    /** Ambientes com paredes, pontos e fotos já decodificados. */
    public static function ambientes(int $medicaoId): array
    {
        $amb = Db::todas('SELECT * FROM medicao_ambientes WHERE medicao_id = ? ORDER BY id', [$medicaoId]);
        $fotos = Db::todas('SELECT f.id, f.medicao_ambiente_id FROM medicao_fotos f JOIN medicao_ambientes a ON a.id = f.medicao_ambiente_id WHERE a.medicao_id = ? ORDER BY f.id', [$medicaoId]);
        $por = [];
        foreach ($fotos as $f) {
            $por[(int) $f['medicao_ambiente_id']][] = (int) $f['id'];
        }
        foreach ($amb as &$a) {
            $a['paredes'] = json_decode((string) $a['paredes_json'], true) ?: [];
            $a['pontos'] = json_decode((string) $a['pontos_json'], true) ?: [];
            $a['fotos'] = $por[(int) $a['id']] ?? [];
        }
        return $amb;
    }

    public static function ambiente(int $medicaoId, int $ambienteId): ?array
    {
        return Db::linha('SELECT * FROM medicao_ambientes WHERE id = ? AND medicao_id = ?', [$ambienteId, $medicaoId]);
    }

    /**
     * Grava um ambiente a partir do POST (listas paralelas: parede_nome[], parede_largura[], parede_altura[], parede_obs[],
     * ponto_tipo[], ponto_posicao[], ponto_altura[], ponto_obs[]). Linhas totalmente vazias são ignoradas.
     */
    public static function salvarAmbiente(array $med, ?int $ambienteId, array $post): int
    {
        $txt = static fn(string $k, int $max): string => is_string($post[$k] ?? null) ? mb_substr(trim($post[$k]), 0, $max) : '';
        $lista = static fn(string $k): array => is_array($post[$k] ?? null) ? array_values($post[$k]) : [];
        $nome = $txt('nome', 80);
        if ($nome === '') {
            throw new ErroValidacao('Informe o nome do ambiente (ex.: Cozinha).');
        }
        $ambOp = null;
        $aid = is_string($post['ambiente_id'] ?? null) && ctype_digit($post['ambiente_id']) ? (int) $post['ambiente_id'] : 0;
        if ($aid > 0) {
            if (!AmbienteRepository::buscar($aid, (int) $med['oportunidade_id'])) {
                throw new ErroValidacao('Ambiente da venda inválido.');
            }
            $ambOp = $aid;
        }
        $paredes = [];
        $pn = $lista('parede_nome');
        $nParedes = max(count($pn), count($lista('parede_largura')), count($lista('parede_altura')), count($lista('parede_obs')));
        for ($i = 0; $i < min($nParedes, self::MAX_PAREDES + 1); $i++) {
            $l = [
                'nome' => self::item($pn, $i, 40), 'largura' => self::medida(self::item($lista('parede_largura'), $i, 12), 'largura da parede ' . ($i + 1)),
                'altura' => self::medida(self::item($lista('parede_altura'), $i, 12), 'altura da parede ' . ($i + 1)), 'obs' => self::item($lista('parede_obs'), $i, 200),
            ];
            if (implode('', $l) !== '') {
                $paredes[] = $l;
            }
        }
        $pontos = [];
        $pt = $lista('ponto_tipo');
        $nPontos = max(count($pt), count($lista('ponto_posicao')), count($lista('ponto_altura')), count($lista('ponto_obs')));
        for ($i = 0; $i < min($nPontos, self::MAX_PONTOS + 1); $i++) {
            $l = [
                'tipo' => self::item($pt, $i, 10), 'posicao' => self::item($lista('ponto_posicao'), $i, 80),
                'altura' => self::medida(self::item($lista('ponto_altura'), $i, 12), 'altura do ponto ' . ($i + 1)), 'obs' => self::item($lista('ponto_obs'), $i, 200),
            ];
            if ($l['posicao'] . $l['altura'] . $l['obs'] === '') {
                continue; // só o tipo escolhido (linha em branco) não conta
            }
            if (!isset(self::TIPOS_PONTO[$l['tipo']])) {
                throw new ErroValidacao('Escolha o tipo do ponto ' . ($i + 1) . ' (elétrico, água ou gás).');
            }
            $pontos[] = $l;
        }
        if (count($paredes) > self::MAX_PAREDES || count($pontos) > self::MAX_PONTOS) {
            throw new ErroValidacao('Cada ambiente aceita até ' . self::MAX_PAREDES . ' paredes e ' . self::MAX_PONTOS . ' pontos.');
        }
        $obs = $txt('observacao', 2000);
        $j = static fn(array $x): string => json_encode($x, JSON_UNESCAPED_UNICODE);
        if ($ambienteId) {
            Db::q('UPDATE medicao_ambientes SET nome = ?, ambiente_id = ?, paredes_json = ?, pontos_json = ?, observacao = ?, atualizado_em = ? WHERE id = ? AND medicao_id = ?',
                [$nome, $ambOp, $j($paredes), $j($pontos), $obs !== '' ? $obs : null, agora_utc(), $ambienteId, (int) $med['id']]);
        } else {
            if ((int) Db::valor('SELECT COUNT(*) FROM medicao_ambientes WHERE medicao_id = ?', [(int) $med['id']]) >= self::MAX_AMBIENTES) {
                throw new ErroValidacao('Cada medição aceita até ' . self::MAX_AMBIENTES . ' ambientes.');
            }
            Db::q('INSERT INTO medicao_ambientes (medicao_id, ambiente_id, nome, paredes_json, pontos_json, observacao, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [(int) $med['id'], $ambOp, $nome, $j($paredes), $j($pontos), $obs !== '' ? $obs : null, agora_utc(), agora_utc()]);
            $ambienteId = Db::ultimoId();
        }
        Db::q('UPDATE medicoes SET atualizado_por = ?, atualizado_em = ? WHERE id = ?', [Auth::id(), agora_utc(), (int) $med['id']]);
        return $ambienteId;
    }

    public static function apagarAmbiente(int $medicaoId, int $ambienteId): bool
    {
        if (!self::ambiente($medicaoId, $ambienteId)) {
            return false;
        }
        $arquivos = Db::todas('SELECT arquivo FROM medicao_fotos WHERE medicao_ambiente_id = ?', [$ambienteId]);
        Db::q('DELETE FROM medicao_ambientes WHERE id = ?', [$ambienteId]); // as fotos saem junto (ON DELETE CASCADE)
        foreach ($arquivos as $f) {
            FotosObra::apagar((string) $f['arquivo']);
        }
        return true;
    }

    public static function receberFotos(int $medicaoId, int $ambienteId, array $files): int
    {
        if (!self::ambiente($medicaoId, $ambienteId)) {
            throw new ErroValidacao('Ambiente não encontrado.');
        }
        $lista = FotosObra::normalizar($files);
        if (!$lista) {
            throw new ErroValidacao('Escolha pelo menos uma foto.');
        }
        $ja = (int) Db::valor('SELECT COUNT(*) FROM medicao_fotos WHERE medicao_ambiente_id = ?', [$ambienteId]);
        if ($ja + count($lista) > self::MAX_FOTOS_AMBIENTE) {
            throw new ErroValidacao('Cada ambiente aceita até ' . self::MAX_FOTOS_AMBIENTE . ' fotos (já tem ' . $ja . ').');
        }
        $n = 0;
        foreach ($lista as $up) {
            [$rel, $bytes] = FotosObra::gravar($up, 'medicao');
            Db::q('INSERT INTO medicao_fotos (medicao_ambiente_id, arquivo, tamanho, criado_por, criado_em) VALUES (?, ?, ?, ?, ?)', [$ambienteId, $rel, $bytes, Auth::id(), agora_utc()]);
            $n++;
        }
        return $n;
    }

    public static function foto(int $medicaoId, int $fotoId): ?array
    {
        return Db::linha('SELECT f.* FROM medicao_fotos f JOIN medicao_ambientes a ON a.id = f.medicao_ambiente_id WHERE f.id = ? AND a.medicao_id = ?', [$fotoId, $medicaoId]);
    }

    public static function apagarFoto(int $medicaoId, int $fotoId): bool
    {
        $f = self::foto($medicaoId, $fotoId);
        if (!$f) {
            return false;
        }
        Db::q('DELETE FROM medicao_fotos WHERE id = ?', [$fotoId]);
        FotosObra::apagar((string) $f['arquivo']);
        return true;
    }

    private static function item(array $l, int $i, int $max): string
    {
        return is_string($l[$i] ?? null) ? mb_substr(trim($l[$i]), 0, $max) : '';
    }

    /** "245,5" / "245.5" / "245" → "245.5" (cm, até 1 casa, 0 a 100000); vazio fica vazio. */
    private static function medida(string $v, string $rotulo): string
    {
        if ($v === '') {
            return '';
        }
        $v = str_replace(',', '.', str_replace(' ', '', $v));
        if (!preg_match('/^\d{1,6}(\.\d{1,2})?$/', $v) || (float) $v > 100000) {
            throw new ErroValidacao('Medida inválida na ' . $rotulo . ': use só números em centímetros (ex.: 245,5).');
        }
        return rtrim(rtrim(number_format((float) $v, 1, '.', ''), '0'), '.');
    }
}
