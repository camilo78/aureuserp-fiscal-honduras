<?php

namespace Factunet\FiscalHonduras\Support;

/**
 * Permite que la anulación (y solo ella) pase el bloqueo que impide volver a
 * borrador un documento con número fiscal.
 */
final class FiscalGuard
{
    private static int $depth = 0;

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function whileVoiding(callable $callback): mixed
    {
        self::$depth++;

        try {
            return $callback();
        } finally {
            self::$depth--;
        }
    }

    public static function isVoiding(): bool
    {
        return self::$depth > 0;
    }
}
