<?php
// Lote 1 (v1.1.0), item 1.2: cadastro rápido de lead no celular (botão fixo "+ Lead").
declare(strict_types=1);

final class LeadRapidoController
{
    public static function form(): void
    {
        View::render('leads/rapido', ['titulo' => 'Cadastro rápido de lead', 'menuAtivo' => 'leads', 'semBotaoLead' => true,
            'antigos' => Flash::antigos()['lead_rapido'] ?? []]);
    }

    public static function salvar(): void
    {
        $d = ['nome' => post_texto('nome', 150), 'whatsapp' => post_texto('whatsapp', 30), 'mensagem' => post_texto('mensagem', 2000)];
        try {
            $r = LeadRapido::criar($d, (int) Auth::id());
        } catch (ErroValidacao $e) {
            Flash::guardarAntigos(['lead_rapido' => $d]);
            Retorno::erro($e->getMessage(), '/leads/rapido');
        }
        if (isset($r['existe'])) {
            if ($r['visivel']) {
                Retorno::erro('Este WhatsApp já tem um lead em andamento. Abrimos a ficha existente.', '/oportunidades/' . $r['existe'], 409);
            }
            Retorno::erro('Este WhatsApp já tem um lead em andamento com outro vendedor. Fale com o gestor.', '/leads/rapido', 409);
        }
        $msg = 'Lead criado' . ($r['campanha'] !== null ? ' (campanha reconhecida: ' . $r['campanha'] . ').' : '. Campanha não reconhecida pela mensagem: origem "Outro".');
        Retorno::ok($msg, $r['visivel'] ? '/oportunidades/' . $r['id'] : '/leads/rapido');
    }
}
