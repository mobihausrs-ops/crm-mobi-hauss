<?php
// Lote 4 (4.1): ficha de medição (celular primeiro). Abre pelo compromisso de medição (agenda/ficha) ou pela ficha da
// oportunidade. Gestor e vendedor do lead (escopo da oportunidade em Medicoes::buscar); fora do escopo responde 404.
// POST com CSRF pelo Roteador; fotos conferidas pelo conteúdo e regravadas sem EXIF (FotosObra).
declare(strict_types=1);

final class MedicoesController
{
    /** POST: oportunidade_id e, opcional, compromisso_id (de medição). Abre a ficha que já existe para o compromisso. */
    public static function criar(): void
    {
        self::exigirBanco();
        $cid = post_int('compromisso_id');
        $opId = post_int('oportunidade_id');
        $comp = null;
        if ($cid) {
            $comp = CompromissoRepository::buscar($cid);
            if (!$comp || $comp['oportunidade_id'] === null) {
                Retorno::erro('Compromisso não encontrado ou sem cliente.', '/agenda', 404);
            }
            if ($comp['tipo'] !== 'medicao') {
                Retorno::erro('A ficha de medição é do compromisso de medição.', '/agenda');
            }
            $opId = (int) $comp['oportunidade_id'];
        }
        if (!$opId || !OportunidadeRepository::buscar($opId)) {
            Retorno::erro('Oportunidade não encontrada.', '/agenda', 404);
        }
        $id = Medicoes::criar($opId, $comp);
        Auditoria::registrar('medicao_aberta', 'medicoes', $id, ['oportunidade' => $opId, 'compromisso' => $cid]);
        Retorno::ok('', "/medicoes/$id", ['medicao_id' => $id]);
    }

    public static function ver(int $id): void
    {
        $m = self::medicao($id);
        $op = OportunidadeRepository::buscar((int) $m['oportunidade_id']);
        $contato = ContatoRepository::buscar((int) $op['contato_id']);
        View::render('medicoes/ver', [
            'titulo' => 'Medição · ' . $contato['nome'], 'menuAtivo' => 'agenda', 'm' => $m, 'op' => $op, 'contato' => $contato,
            'ambientes' => Medicoes::ambientes($id), 'ambientesVenda' => AmbienteRepository::daOportunidade((int) $op['id']),
            'compromisso' => $m['compromisso_id'] !== null ? CompromissoRepository::buscar((int) $m['compromisso_id']) : null,
            'scriptsExtras' => ['js/obra.js'], 'semBotaoLead' => true,
        ]);
    }

    public static function salvar(int $id): void
    {
        self::medicao($id);
        Medicoes::salvarObservacao($id, post_texto('observacao', 4000));
        Auditoria::registrar('medicao_editada', 'medicoes', $id, []);
        Retorno::ok('Observações salvas.', "/medicoes/$id");
    }

    public static function salvarAmbiente(int $id): void
    {
        $m = self::medicao($id);
        $aid = post_int('id');
        if ($aid && !Medicoes::ambiente($id, $aid)) {
            Retorno::erro('Ambiente não encontrado.', "/medicoes/$id", 404);
        }
        try {
            $aid = Medicoes::salvarAmbiente($m, $aid ?: null, $_POST);
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), "/medicoes/$id");
        }
        Auditoria::registrar('medicao_ambiente', 'medicoes', $id, ['ambiente' => $aid]);
        Retorno::ok('Ambiente salvo.', "/medicoes/$id#amb$aid");
    }

    public static function apagarAmbiente(int $id, int $aid): void
    {
        self::medicao($id);
        if (!Medicoes::apagarAmbiente($id, $aid)) {
            Retorno::erro('Ambiente não encontrado.', "/medicoes/$id", 404);
        }
        Auditoria::registrar('medicao_ambiente_apagado', 'medicoes', $id, ['ambiente' => $aid]);
        Retorno::ok('Ambiente apagado.', "/medicoes/$id");
    }

    public static function enviarFotos(int $id, int $aid): void
    {
        $volta = "/medicoes/$id#amb$aid";
        if (FotosObra::corpoGrandeDemais()) {
            Retorno::erro('Fotos grandes demais para este servidor. Envie menos fotos por vez.', $volta, 413);
        }
        self::medicao($id);
        try {
            $n = Medicoes::receberFotos($id, $aid, $_FILES['fotos'] ?? []);
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), $volta);
        }
        Auditoria::registrar('medicao_fotos', 'medicoes', $id, ['ambiente' => $aid, 'enviadas' => $n]);
        Retorno::ok($n === 1 ? 'Foto enviada.' : "$n fotos enviadas.", $volta);
    }

    public static function apagarFoto(int $id, int $fid): void
    {
        self::medicao($id);
        if (!Medicoes::apagarFoto($id, $fid)) {
            Retorno::erro('Foto não encontrada.', "/medicoes/$id", 404);
        }
        Auditoria::registrar('medicao_foto_apagada', 'medicoes', $id, ['foto' => $fid]);
        Retorno::ok('Foto apagada.', "/medicoes/$id");
    }

    public static function foto(int $id, int $fid): void
    {
        self::medicao($id);
        $f = Medicoes::foto($id, $fid);
        if (!$f) {
            View::erro(404, 'Foto não encontrada', 'A foto não existe mais.');
            return;
        }
        FotosObra::enviar((string) $f['arquivo']);
    }

    private static function medicao(int $id): array
    {
        self::exigirBanco();
        $m = Medicoes::buscar($id);
        if (!$m) {
            if (Retorno::ajax()) {
                Resposta::json(['ok' => false, 'erro' => 'Medição não encontrada.'], 404);
            }
            View::erro(404, 'Medição não encontrada', 'Ela não existe ou não é de um lead seu.');
            exit;
        }
        return $m;
    }

    private static function exigirBanco(): void
    {
        if (!EquipesMontagem::disponivel()) {
            if (Retorno::ajax()) {
                Resposta::json(['ok' => false, 'erro' => 'O banco está sendo atualizado. Tente de novo em alguns minutos.'], 503);
            }
            View::erro(503, 'Atualização em andamento', 'O banco está sendo atualizado para a nova versão. Tente de novo em alguns minutos.');
            exit;
        }
    }
}
