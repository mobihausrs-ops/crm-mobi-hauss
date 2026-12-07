<?php
// Normalização de WhatsApp brasileiro para E.164 (+55DDNNNNNNNNN) e variante com/sem o 9º dígito.
declare(strict_types=1);

final class Telefone
{
    /**
     * Converte o que foi digitado para E.164. Aceita com ou sem 55, com máscara.
     * Devolve null se não for um número brasileiro válido (fixo ou celular).
     */
    public static function normalizar(string $digitado): ?string
    {
        $d = preg_replace('/\D/', '', $digitado) ?? '';
        $d = ltrim($d, '0'); // remove 0 de discagem (ex.: 011...)
        if (strlen($d) === 10 || strlen($d) === 11) {
            $d = '55' . $d;
        }
        if (!preg_match('/^55([1-9][1-9])(\d{8,9})$/', $d, $m)) {
            return null;
        }
        $numero = $m[2];
        // Celular com 9 dígitos começa com 9; número de 8 dígitos é fixo ou celular antigo (sem o 9)
        if (strlen($numero) === 9 && $numero[0] !== '9') {
            return null;
        }
        return '+' . $d;
    }

    /**
     * Mesmo celular com/sem o 9º dígito (o wa_id da Meta pode vir sem ele).
     * Ex.: +5511999998888 <-> +551199998888. Fixos (começam com 2 a 5) não têm variante.
     */
    /** Chave única do número: a mesma para as duas variantes (com e sem o 9º dígito). */
    public static function chave(string $e164): string
    {
        $v = self::variante($e164);
        return $v !== null && strcmp($v, $e164) < 0 ? $v : $e164;
    }

    /** Trava o número durante a gravação (duas telas ou o webhook criando o mesmo contato juntos). */
    public static function travar(string $e164): void
    {
        if ((int) Db::valor('SELECT GET_LOCK(?, 10)', ['crm_whats_' . self::chave($e164)]) !== 1) {
            throw new ErroValidacao('O sistema está ocupado com este número. Tente de novo em instantes.');
        }
    }

    public static function destravar(string $e164): void
    {
        Db::valor('SELECT RELEASE_LOCK(?)', ['crm_whats_' . self::chave($e164)]);
    }

    public static function variante(string $e164): ?string
    {
        if (preg_match('/^\+55([1-9][1-9])9([6-9]\d{7})$/', $e164, $m)) {
            return '+55' . $m[1] . $m[2];
        }
        if (preg_match('/^\+55([1-9][1-9])([6-9]\d{7})$/', $e164, $m)) {
            return '+55' . $m[1] . '9' . $m[2];
        }
        return null;
    }

    /** Formata para exibição: +55 (11) 99999-8888 */
    public static function formatar(?string $e164): string
    {
        if (!$e164 || !preg_match('/^\+55(\d{2})(\d{4,5})(\d{4})$/', $e164, $m)) {
            return (string) $e164;
        }
        return "+55 ({$m[1]}) {$m[2]}-{$m[3]}";
    }

    /** Link wa.me (só dígitos). */
    public static function linkWhatsapp(?string $e164): string
    {
        return 'https://wa.me/' . preg_replace('/\D/', '', (string) $e164);
    }
}
