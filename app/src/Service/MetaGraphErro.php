<?php
// Erro de chamada à Meta Marketing API, já classificado (a mensagem nunca contém o token).
declare(strict_types=1);

final class MetaGraphErro extends RuntimeException
{
    /** token | permissao | limite | temporario | dados_demais | parametro | conexao | config | outro */
    public string $tipo;
    public int $codigoMeta;
    public int $subcodigo;
    public int $status;
    /** Segundos sugeridos antes de tentar de novo (limite de uso). */
    public int $esperarSeg;

    public function __construct(string $tipo, string $mensagem, int $codigoMeta = 0, int $subcodigo = 0, int $status = 0, int $esperarSeg = 0)
    {
        parent::__construct($mensagem, $codigoMeta);
        $this->tipo = $tipo;
        $this->codigoMeta = $codigoMeta;
        $this->subcodigo = $subcodigo;
        $this->status = $status;
        $this->esperarSeg = $esperarSeg;
    }

    /** Erro que exige ação da pessoa (token ou permissão): não adianta tentar de novo. */
    public function deAcesso(): bool
    {
        return $this->tipo === 'token' || $this->tipo === 'permissao' || $this->tipo === 'config';
    }
}
