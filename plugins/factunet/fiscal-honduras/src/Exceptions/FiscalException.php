<?php

namespace Factunet\FiscalHonduras\Exceptions;

use RuntimeException;

/** Error de cumplimiento fiscal que impide emitir, con mensaje para el usuario. */
class FiscalException extends RuntimeException
{
    /** @param  list<string>  $problems */
    public static function withProblems(array $problems): self
    {
        return new self(implode(' ', $problems));
    }
}
