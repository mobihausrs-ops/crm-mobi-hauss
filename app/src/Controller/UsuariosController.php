<?php
// Usuários (só gestor). Oculta no menu na v1; liberada no menu do gestor em 09/12/2026.
declare(strict_types=1);

final class UsuariosController
{
    public static function index(): void
    {
        Acesso::exigirGestor();
        View::render('usuarios/index', ['titulo' => 'Usuários', 'menuAtivo' => 'usuarios', 'usuarios' => UsuarioRepository::todos()]);
    }

    public static function novo(): void
    {
        Acesso::exigirGestor();
        $antigos = Flash::antigos();
        View::render('usuarios/form', ['titulo' => 'Novo usuário', 'menuAtivo' => 'usuarios', 'u' => $antigos + ['id' => null, 'nome' => '', 'email' => '', 'perfil' => 'vendedor', 'ativo' => 1]]);
    }

    public static function editar(int $id): void
    {
        Acesso::exigirGestor();
        $u = UsuarioRepository::buscar($id);
        if (!$u) {
            View::erro(404, 'Usuário não encontrado', 'Este usuário não existe.');
            return;
        }
        unset($u['senha_hash']);
        View::render('usuarios/form', ['titulo' => 'Editar usuário', 'menuAtivo' => 'usuarios', 'u' => Flash::antigos() + $u]);
    }

    public static function salvar(): void
    {
        Acesso::exigirGestor();
        $id = post_int('id');
        $nome = post_texto('nome', 120);
        $email = mb_strtolower(post_texto('email', 190));
        $perfil = post_texto('perfil', 10);
        $ativo = post_bool('ativo');
        $senha = is_string($_POST['senha'] ?? null) ? $_POST['senha'] : '';
        $voltar = $id ? "/usuarios/$id/editar" : '/usuarios/novo';
        $erros = [];
        if ($nome === '') {
            $erros[] = 'informe o nome';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erros[] = 'informe um e-mail válido';
        } elseif (UsuarioRepository::emailEmUso($email, $id)) {
            $erros[] = 'este e-mail já está em uso';
        }
        $perfis = EquipesMontagem::disponivel() ? ['gestor', 'vendedor', 'comercial', 'montador'] : ['gestor', 'vendedor']; // Lote 4: montador; comercial (migration 019) com o banco em dia
        if ($id && !EquipesMontagem::disponivel()) {
            // Com atualização do banco pendente, quem já é comercial ou montador pode manter o perfil (a tela mostra a opção atual)
            $perfilAtual = (string) Db::valor('SELECT perfil FROM usuarios WHERE id = ?', [$id]);
            if (in_array($perfilAtual, ['comercial', 'montador'], true)) {
                $perfis[] = $perfilAtual;
            }
        }
        if (!in_array($perfil, $perfis, true)) {
            $erros[] = 'escolha um perfil válido';
        }
        // Lote 4 (revisão): o montador não vê leads nem tarefas; não pode ficar com leads ativos, tarefas abertas nem ser o vendedor padrão
        if ($id && $perfil === 'montador' && (VendedorPadrao::configurado() === $id
            || Db::valor("SELECT 1 FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id WHERE o.vendedor_id = ? AND o.excluido_em IS NULL AND e.tipo NOT IN ('perdido','nao_qualificado','cancelado') LIMIT 1", [$id])
            || Db::valor('SELECT 1 FROM tarefas WHERE usuario_id = ? AND concluida_em IS NULL AND cancelada_em IS NULL LIMIT 1', [$id]))) {
            $erros[] = 'para virar montador, o usuário não pode ter leads ativos ou vendidos, tarefas abertas nem ser o vendedor padrão: transfira antes';
        }
        if (!$id || $senha !== '') {
            $p = Senha::problemas($senha);
            if ($p) {
                $erros[] = rtrim(mb_strtolower(Senha::mensagem($p)), '.');
            }
        }
        if ($erros) {
            Flash::erro('Não foi possível salvar: ' . implode('; ', $erros) . '.');
            Flash::guardarAntigos(['nome' => $nome, 'email' => $email, 'perfil' => $perfil, 'ativo' => $ativo]);
            redirecionar($voltar);
        }
        if ($id) {
            $atual = UsuarioRepository::buscar($id);
            if (!$atual) {
                Flash::erro('Usuário não encontrado.');
                redirecionar('/usuarios');
            }
            // Nunca deixar o sistema sem gestor ativo
            $deixaDeSerGestor = $atual['perfil'] === 'gestor' && (int) $atual['ativo'] === 1 && ($perfil !== 'gestor' || $ativo === 0);
            if ($deixaDeSerGestor && UsuarioRepository::contarGestoresAtivos() <= 1) {
                Flash::erro('O sistema precisa ter pelo menos um gestor ativo.');
                redirecionar($voltar);
            }
            UsuarioRepository::atualizar($id, $nome, $email, $perfil, $ativo);
            if ($senha !== '') {
                UsuarioRepository::trocarSenha($id, Senha::hash($senha));
                Auth::aposTrocarSenha($id);
            }
            if ($ativo === 0) {
                LembrarRepository::apagarDoUsuario($id);
            }
            if ($perfil === 'comercial') {
                Financeiro::parcelasDoComercialParaGestor($id); // o comercial não vê o financeiro
            }
            Auditoria::registrar('usuario_editado', 'usuarios', $id, ['perfil' => $perfil, 'ativo' => $ativo, 'senha_trocada' => $senha !== '']);
        } else {
            $id = UsuarioRepository::criar($nome, $email, Senha::hash($senha), $perfil);
            Auditoria::registrar('usuario_criado', 'usuarios', $id, ['perfil' => $perfil]);
        }
        PainelCache::limpar(); // nome e ativo mudam o bloco por vendedor
        Flash::sucesso('Usuário salvo.');
        redirecionar('/usuarios');
    }
}
