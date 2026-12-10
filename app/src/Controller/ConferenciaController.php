<?php
// Lote 1 (v1.1.0), itens 1.3 e 1.5: conferência diária de leads (só gestor). Só leitura.
declare(strict_types=1);

final class ConferenciaController
{
    public static function index(): void
    {
        Acesso::exigirGestor();
        if (AtualizacaoBanco::pendente()) {
            View::erro(503, 'Atualização em andamento', 'O banco está sendo atualizado para a nova versão. Tente de novo em alguns minutos.');
            return;
        }
        $hoje = Periodo::hojeLocal();
        $ontem = (new DateTimeImmutable($hoje))->modify('-1 day')->format('Y-m-d');
        $dia = is_string($_GET['dia'] ?? null) && Periodo::dataValida($_GET['dia']) && $_GET['dia'] <= $hoje ? $_GET['dia'] : $ontem;
        $ate = is_string($_GET['ate'] ?? null) && Periodo::dataValida($_GET['ate']) && $_GET['ate'] <= $hoje ? $_GET['ate'] : $hoje;
        $de = is_string($_GET['de'] ?? null) && Periodo::dataValida($_GET['de']) && $_GET['de'] <= $ate ? $_GET['de'] : (new DateTimeImmutable($ate))->modify('-29 days')->format('Y-m-d');
        if ((new DateTimeImmutable($de))->diff(new DateTimeImmutable($ate))->days > 366) {
            $de = (new DateTimeImmutable($ate))->modify('-366 days')->format('Y-m-d');
        }
        View::render('paineis/conferencia', [
            'titulo' => 'Conferência de leads', 'menuAtivo' => 'conferencia',
            'dia' => $dia, 'ontem' => $ontem, 'hoje' => $hoje, 'de' => $de, 'ate' => $ate,
            'conf' => ConferenciaLeads::dia($dia),
            'visitas' => ConferenciaLeads::visitas($de, $ate),
            'temVisita' => ConferenciaLeads::temEtapaVisita(),
        ]);
    }
}
