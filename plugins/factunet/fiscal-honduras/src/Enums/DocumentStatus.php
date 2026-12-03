<?php

namespace Factunet\FiscalHonduras\Enums;

/** Un documento fiscal emitido nunca se borra ni se modifica: solo se anula (art. 41). */
enum DocumentStatus: string
{
    case EMITIDO = 'emitido';
    case ANULADO = 'anulado';

    public function label(): string
    {
        return match ($this) {
            self::EMITIDO => 'Emitido',
            self::ANULADO => 'Anulado',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::EMITIDO => 'success',
            self::ANULADO => 'danger',
        };
    }
}
