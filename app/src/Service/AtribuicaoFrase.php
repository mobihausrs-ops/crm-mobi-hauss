<?php
// Atribuição pela frase inicial da campanha (plano B sem referral, Etapa 4/5). Usada pelo WhatsApp e, no Lote 1
// (1.2), pelo cadastro rápido: a 1ª mensagem colada pela atendente é comparada com a frase inicial de cada campanha
// (texto normalizado, sem acento); vence a frase mais longa contida na mensagem. Frase curta demais é ignorada.
declare(strict_types=1);

final class AtribuicaoFrase
{
    /** ['campanha_id' => string, 'linha_id' => ?int, 'campanha_nome' => string] ou null. */
    public static function detectar(string $texto): ?array
    {
        $t = ' ' . texto_normalizado($texto) . ' ';
        if (trim($t) === '') {
            return null;
        }
        $melhor = null;
        foreach (Db::todas("SELECT id, nome, linha_id, frase_inicial FROM meta_campanhas WHERE frase_inicial IS NOT NULL AND frase_inicial <> ''") as $c) {
            $f = texto_normalizado((string) $c['frase_inicial']);
            if ($f !== '' && frase_inicial_suficiente($f) && str_contains($t, ' ' . $f . ' ') && ($melhor === null || mb_strlen($f) > $melhor[0])) {
                $melhor = [mb_strlen($f), $c];
            }
        }
        if ($melhor === null) {
            return null;
        }
        return [
            'campanha_id' => (string) $melhor[1]['id'],
            'linha_id' => $melhor[1]['linha_id'] !== null ? (int) $melhor[1]['linha_id'] : null,
            'campanha_nome' => (string) $melhor[1]['nome'],
        ];
    }
}
