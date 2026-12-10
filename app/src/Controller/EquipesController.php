<?php
// Lote 4 (4.2): equipes de montagem (só gestor): cadastro, membros (com o usuário montador opcional), itens padrão do
// checklist da montagem e a atribuição da equipe ao compromisso de montagem (bloqueio de horário em EquipesMontagem).
declare(strict_types=1);

final class EquipesController
{
    public static function index(): void
    {
        self::inicio();
        View::render('equipes/index', [
            'titulo' => 'Equipes de montagem', 'menuAtivo' => 'equipes', 'equipes' => EquipesMontagem::todas(),
            'livres' => EquipesMontagem::montadoresLivres(), 'checklist' => EquipesMontagem::checklistItens(),
        ]);
    }

    public static function salvar(): void
    {
        self::inicio();
        $id = post_int('id');
        $tel = post_texto('telefone', 30);
        $obs = post_texto('observacao', 255);
        try {
            $id = EquipesMontagem::salvar($id, post_texto('nome', 80), post_texto('tipo', 12), $tel !== '' ? $tel : null, $obs !== '' ? $obs : null, post_bool('ativo'));
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), '/equipes');
        }
        Auditoria::registrar('equipe_salva', 'equipes_montagem', $id, ['tipo' => post_texto('tipo', 12), 'ativo' => post_bool('ativo')]);
        Retorno::ok('Equipe salva.', '/equipes');
    }

    public static function adicionarMembro(int $id): void
    {
        self::inicio();
        try {
            $mid = EquipesMontagem::adicionarMembro($id, post_texto('nome', 120), post_int('usuario_id') ?: null);
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), '/equipes');
        }
        Auditoria::registrar('equipe_membro_incluido', 'equipes_montagem', $id, ['membro' => $mid, 'usuario' => post_int('usuario_id') ?: null]);
        Retorno::ok('Membro incluído.', '/equipes');
    }

    public static function removerMembro(int $id): void
    {
        self::inicio();
        $m = EquipesMontagem::removerMembro($id);
        if (!$m) {
            Retorno::erro('Membro não encontrado.', '/equipes', 404);
        }
        Auditoria::registrar('equipe_membro_retirado', 'equipes_montagem', (int) $m['equipe_id'], ['membro' => $id, 'usuario' => $m['usuario_id']]);
        Retorno::ok('Membro retirado da equipe.', '/equipes');
    }

    public static function salvarChecklist(): void
    {
        self::inicio();
        try {
            $n = EquipesMontagem::salvarChecklist(is_string($_POST['itens'] ?? null) ? mb_substr($_POST['itens'], 0, 5000) : '');
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), '/equipes#checklist');
        }
        Auditoria::registrar('montagem_checklist_editado', 'configuracoes', null, ['itens' => $n]);
        Retorno::ok('Checklist da montagem salvo (' . $n . ' itens). Vale para as montagens ainda não concluídas.', '/equipes#checklist');
    }

    /** POST da agenda: equipe do compromisso de montagem (vazio = tirar). */
    public static function atribuir(int $compromissoId): void
    {
        self::inicio();
        $voltar = self::voltar();
        if (!CompromissoRepository::buscar($compromissoId)) {
            Retorno::erro('Compromisso não encontrado.', $voltar, 404);
        }
        $equipe = post_int('equipe_id');
        try {
            $msg = EquipesMontagem::atribuir($compromissoId, $equipe ?: null);
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), $voltar, 409);
        }
        Auditoria::registrar('compromisso_equipe', 'compromissos', $compromissoId, ['equipe' => $equipe ?: null]);
        Retorno::ok($msg, $voltar);
    }

    private static function voltar(): string
    {
        $v = post_texto('voltar', 200);
        return preg_match('#^/(agenda(\?[a-z0-9_=&-]*)?|pedidos/\d{1,10}|oportunidades/\d{1,10})$#', $v) ? $v : '/agenda';
    }

    private static function inicio(): void
    {
        Acesso::exigirGestor();
        if (!EquipesMontagem::disponivel()) {
            if (Retorno::ajax()) {
                Resposta::json(['ok' => false, 'erro' => 'O banco está sendo atualizado. Tente de novo em alguns minutos.'], 503);
            }
            View::erro(503, 'Atualização em andamento', 'O banco está sendo atualizado para a nova versão. Tente de novo em alguns minutos.');
            exit;
        }
    }
}
