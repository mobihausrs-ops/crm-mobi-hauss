<?php
// Lote 4 (4.3): tela do montador no celular (montagens de hoje da equipe), checklist por ambiente, fotos antes/depois,
// assinatura do cliente e termo de entrega ("Salvar como PDF" pela impressão do navegador, sem biblioteca).
// O montador só chega aqui (AcessoMontador); o acesso a cada montagem é conferido em Montagens::compromisso().
// Gestor e montador registram; o vendedor do lead só vê e imprime o termo. POST com CSRF pelo Roteador.
declare(strict_types=1);

final class MontagemController
{
    public static function hoje(): void
    {
        self::exigirBanco();
        if (AcessoMontador::ehMontador()) {
            $equipe = EquipesMontagem::equipeDoUsuario((int) Auth::id());
            $lista = $equipe ? Montagens::doDia((int) $equipe['id']) : [];
        } elseif (Acesso::ehGestor()) {
            $equipe = null;
            $lista = [];
            foreach (EquipesMontagem::todas(true) as $e) {
                foreach (Montagens::doDia((int) $e['id']) as $x) {
                    $lista[] = $x + ['equipe_nome' => $e['nome']];
                }
            }
            usort($lista, static fn($a, $b) => strcmp((string) $a['inicio'], (string) $b['inicio']));
        } else {
            redirecionar('/agenda');
        }
        View::render('montagem/hoje', ['titulo' => 'Montagens de hoje', 'equipe' => $equipe, 'lista' => $lista, 'hoje' => Periodo::hojeLocal()], 'montagem/layout');
    }

    public static function ver(int $id): void
    {
        [$c, $m] = self::contexto($id);
        $amb = Montagens::ambientes($c);
        View::render('montagem/ver', [
            'titulo' => 'Montagem · ' . ($c['contato_nome'] ?? 'sem cliente'), 'c' => $c, 'm' => $m, 'ambientes' => $amb,
            'checklist' => Montagens::checklist($m, $amb), 'fotos' => Montagens::fotos((int) $m['id']), 'pode' => self::podeRegistrar(),
            'equipe' => $c['equipe_id'] !== null ? EquipesMontagem::buscar((int) $c['equipe_id']) : null,
        ], 'montagem/layout');
    }

    public static function checklist(int $id): void
    {
        [$c, $m] = self::contexto($id, true);
        try {
            Montagens::salvarChecklist($m, Montagens::ambientes($c), $_POST['marcados'] ?? [], post_texto('observacao', 2000));
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), "/montagem/$id");
        }
        Retorno::ok('Checklist salvo.', "/montagem/$id");
    }

    public static function fotos(int $id): void
    {
        $volta = "/montagem/$id";
        if (FotosObra::corpoGrandeDemais()) {
            Retorno::erro('Fotos grandes demais para este servidor. Envie menos fotos por vez.', $volta, 413);
        }
        [$c, $m] = self::contexto($id, true);
        try {
            $n = Montagens::receberFotos($m, $_FILES['fotos'] ?? [], post_texto('momento', 10), post_texto('ambiente', 80), Montagens::ambientes($c));
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), $volta);
        }
        Auditoria::registrar('montagem_fotos', 'compromissos', $id, ['enviadas' => $n, 'momento' => post_texto('momento', 10)]);
        Retorno::ok($n === 1 ? 'Foto enviada.' : "$n fotos enviadas.", $volta);
    }

    public static function apagarFoto(int $id): void
    {
        [, $m] = self::contexto($id, true);
        try {
            $ok = Montagens::apagarFoto($m, (int) post_int('foto_id'));
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), "/montagem/$id");
        }
        if (!$ok) {
            Retorno::erro('Foto não encontrada.', "/montagem/$id", 404);
        }
        Auditoria::registrar('montagem_foto_apagada', 'compromissos', $id, []);
        Retorno::ok('Foto apagada.', "/montagem/$id");
    }

    public static function foto(int $id, int $fid): void
    {
        [, $m] = self::contexto($id);
        $f = Montagens::foto((int) $m['id'], $fid);
        if (!$f) {
            View::erro(404, 'Foto não encontrada', 'A foto não existe mais.');
            return;
        }
        FotosObra::enviar((string) $f['arquivo']);
    }

    public static function concluir(int $id): void
    {
        $volta = "/montagem/$id";
        if (FotosObra::corpoGrandeDemais()) {
            Retorno::erro('A assinatura ficou grande demais. Limpe e assine de novo.', $volta, 413);
        }
        [$c, $m] = self::contexto($id, true);
        $assinatura = is_string($_POST['assinatura'] ?? null) ? $_POST['assinatura'] : '';
        try {
            // Salva o checklist enviado junto (o montador pode marcar e concluir sem salvar antes)
            if (isset($_POST['marcados'])) {
                Montagens::salvarChecklist($m, Montagens::ambientes($c), $_POST['marcados'], post_texto('observacao', 2000));
                $m = Montagens::registro($c);
            }
            $aviso = Montagens::concluir($c, $m, $assinatura, post_texto('assinatura_nome', 120));
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), $volta);
        }
        Retorno::ok('Montagem concluída. Termo de entrega pronto.' . $aviso, "/montagem/$id/termo");
    }

    public static function termo(int $id): void
    {
        [$c, $m] = self::contexto($id);
        if ($m['concluida_em'] === null) {
            Flash::erro('Conclua a montagem (com a assinatura do cliente) para gerar o termo de entrega.');
            redirecionar("/montagem/$id");
        }
        $d = Montagens::termo($c, $m);
        View::render('montagem/termo', $d + [
            'titulo' => 'Termo de entrega - ' . ($c['contato_nome'] ?? 'cliente') . ' - ' . data_br($m['concluida_em'], 'd-m-Y'),
            'voltar' => url("/montagem/$id"),
        ], 'propostas/layout');
    }

    // ------------------------------------------------------------------ apoio

    private static function podeRegistrar(): bool
    {
        return AcessoMontador::ehMontador() || Acesso::ehGestor();
    }

    /** [compromisso, registro]. 404 fora do acesso; $registrar exige montador da equipe ou gestor. */
    private static function contexto(int $id, bool $registrar = false): array
    {
        self::exigirBanco();
        $c = Montagens::compromisso($id);
        if (!$c) {
            if (Retorno::ajax()) {
                Resposta::json(['ok' => false, 'erro' => 'Montagem não encontrada.'], 404);
            }
            View::erro(404, 'Montagem não encontrada', 'Ela não existe, não é da sua equipe ou não é de hoje.');
            exit;
        }
        if ($registrar && !self::podeRegistrar()) {
            Retorno::erro('Só a equipe da montagem ou o gestor registram a montagem.', "/montagem/$id", 403);
        }
        return [$c, Montagens::registro($c)];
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
