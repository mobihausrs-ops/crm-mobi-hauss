<?php
// Contatos: lista, cadastro, ficha do contato, mesclar e exclusão LGPD.
declare(strict_types=1);

final class ContatosController
{
    public static function index(): void
    {
        $f = [
            'q' => mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100),
            'cidade' => mb_substr(trim((string) ($_GET['cidade'] ?? '')), 0, 100),
            'recorrente' => ($_GET['recorrente'] ?? '') === '1' ? '1' : '',
        ];
        $pagina = min(10000, max(1, (int) ($_GET['p'] ?? 1)));
        [$contatos, $total] = ContatoRepository::listar($f, $pagina);
        if (!$contatos && $pagina > 1 && $total > 0) {
            redirecionar('/contatos?' . http_build_query(array_filter($f) + ['p' => (int) ceil($total / 25)]));
        }
        View::render('contatos/index', [
            'titulo' => 'Contatos', 'menuAtivo' => 'leads', 'f' => $f, 'contatos' => $contatos,
            'total' => $total, 'pagina' => $pagina, 'porPagina' => 25, 'cidades' => ContatoRepository::cidades(),
        ]);
    }

    public static function novo(): void
    {
        View::render('contatos/form', ['titulo' => 'Novo contato', 'menuAtivo' => 'leads', 'c' => Flash::antigos() + ['id' => null]]);
    }

    public static function ver(int $id): void
    {
        $c = self::contatoNoEscopo($id);
        View::render('contatos/ver', [
            'titulo' => $c['nome'], 'menuAtivo' => 'leads', 'c' => Flash::antigos() + $c,
            'oportunidades' => OportunidadeRepository::doContato($id),
            'conversaId' => ($cid = ConversaRepository::idDoContato($id)) && ConversaRepository::buscar($cid) ? $cid : null,
        ]);
    }

    public static function salvar(): void
    {
        $id = post_int('id');
        if ($id) {
            self::contatoNoEscopo($id);
        }
        $voltar = $id ? "/contatos/$id" : '/contatos/novo';
        try {
            $r = ContatoService::salvar($id, $_POST);
        } catch (ErroValidacao $e) {
            Flash::guardarAntigos(array_map(static fn($v) => is_string($v) ? mb_substr($v, 0, 5000) : '', array_intersect_key($_POST, array_flip(ContatoRepository::CAMPOS_EDITAVEIS))));
            Retorno::erro($e->getMessage(), $voltar);
        }
        if (isset($r['existe'])) {
            Retorno::erro('Já existe um contato com este WhatsApp. Abrimos o cadastro existente.', '/contatos/' . $r['existe'], 409, ['contato_id' => $r['existe']]);
        }
        Retorno::ok('Contato salvo.', '/contatos/' . $r['id'], ['contato_id' => $r['id']]);
    }

    /** GET JSON: busca rápida por nome ou telefone (mesclar, venda presencial). */
    public static function buscar(): void
    {
        $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
        if (mb_strlen($q) < 2) {
            Resposta::json(['ok' => true, 'itens' => []]);
        }
        $itens = array_map(static fn($c) => [
            'id' => (int) $c['id'], 'nome' => $c['nome'], 'whatsapp' => Telefone::formatar($c['whatsapp']), 'cidade' => $c['cidade'],
        ], ContatoRepository::buscaRapida($q));
        Resposta::json(['ok' => true, 'itens' => $itens]);
    }

    public static function mesclar(): void
    {
        Acesso::exigirGestor();
        $manter = (int) post_int('manter_id');
        $remover = (int) post_int('remover_id');
        try {
            ContatoService::mesclar($manter, $remover);
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), '/contatos/' . $manter);
        }
        Retorno::ok('Contatos mesclados. Oportunidades e conversas foram movidas para este contato.', '/contatos/' . $manter);
    }

    public static function excluirLgpd(int $id): void
    {
        Acesso::exigirGestor();
        if (post_texto('confirmacao', 20) !== 'EXCLUIR') {
            Retorno::erro('Para confirmar, digite EXCLUIR em letras maiúsculas.', "/contatos/$id");
        }
        try {
            ContatoService::excluirLgpd($id);
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), '/contatos');
        }
        Retorno::ok('Dados do cliente excluídos definitivamente (LGPD).', '/contatos');
    }

    /** Contato visível para o usuário (vendedor só vê contatos com oportunidade dele). */
    private static function contatoNoEscopo(int $id): array
    {
        $c = ContatoRepository::buscar($id);
        if ($c && !Acesso::ehGestor()) {
            [$esc, $p] = Acesso::escopoLeads('o');
            $ok = Db::valor("SELECT 1 FROM oportunidades o WHERE o.contato_id = ? AND o.excluido_em IS NULL AND $esc LIMIT 1", array_merge([$id], $p));
            $c = $ok ? $c : null;
        }
        if (!$c) {
            View::erro(404, 'Contato não encontrado', 'Este contato não existe ou foi excluído.');
            exit;
        }
        return $c;
    }
}
