<?php
// Erro de regra de negócio com mensagem para o usuário e, opcionalmente, os dados que faltam.
declare(strict_types=1);

final class ErroValidacao extends RuntimeException
{
    public function __construct(string $mensagem, public readonly array $exige = [])
    {
        parent::__construct($mensagem);
    }
}
