<?php
// Lote 2 (v1.2.0), item 2.3: "Leads mornos" (/leads/mornos): leads adiados ("Adiou / ainda não é o momento", com a
// data de retorno) e leads em follow-up mensal. Escopo igual ao da lista de leads: o vendedor vê só os dele.
declare(strict_types=1);

final class LeadsMornosController
{
    public static function index(): void
    {
        if (AtualizacaoBanco::pendente()) {
            View::erro(503, 'Atualização em andamento', 'O banco está sendo atualizado para a nova versão. Tente de novo em alguns minutos.');
            return;
        }
        $tipo = (string) ($_GET['tipo'] ?? '');
        if (!in_array($tipo, ['', 'adiados', 'mensal'], true)) {
            $tipo = '';
        }
        View::render('leads/mornos', [
            'titulo' => 'Leads mornos', 'menuAtivo' => 'leads', 'tipo' => $tipo, 'leads' => CicloLongo::mornos($tipo),
            'hoje' => Periodo::hojeLocal(), 'mensalAtivo' => CicloLongo::mensalAtivo(),
        ]);
    }
}
