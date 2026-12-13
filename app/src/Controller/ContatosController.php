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
            // O ID só volta quando quem pediu pode abrir o cadastro (o vendedor não recebe o ID de contato de outro vendedor)
            if (!self::contatoVisivel((int) $r['existe'])) {
                Flash::guardarAntigos(array_map(static fn($v) => is_string($v) ? mb_substr($v, 0, 5000) : '', array_intersect_key($_POST, array_flip(ContatoRepository::CAMPOS_EDITAVEIS))));
                // Contato excluído ou mesclado (buscarPorWhatsapp também acha esses) x contato de outro vendedor
                $msg = ContatoRepository::buscar((int) $r['existe']) === null
                    ? 'Já existe um cadastro com este WhatsApp (excluído ou mesclado). Fale com o gestor.'
                    : 'Já existe um contato com este WhatsApp, fora da sua lista de contatos. Fale com o gestor.';
                Retorno::erro($msg, $voltar, 409);
            }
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

    /** O contato existe e está no escopo de quem está logado (gestor: todos; vendedor: com oportunidade dele). */
    private static function contatoVisivel(int $id): bool
    {
        if (!ContatoRepository::buscar($id)) {
            return false;
        }
        if (Acesso::ehGestor()) {
            return true;
        }
        [$esc, $p] = Acesso::escopoLeads('o');
        return (bool) Db::valor("SELECT 1 FROM oportunidades o WHERE o.contato_id = ? AND o.excluido_em IS NULL AND $esc LIMIT 1", array_merge([$id], $p));
    }

    private static function contatoNoEscopo(int $id): array
    {
        $c = self::contatoVisivel($id) ? ContatoRepository::buscar($id) : null;
        if (!$c) {
            View::erro(404, 'Contato não encontrado', 'Este contato não existe ou foi excluído.');
            exit;
        }
        return $c;
    }
}
