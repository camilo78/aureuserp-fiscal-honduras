<?php

namespace Factunet\FiscalHonduras\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Factunet\FiscalHonduras\Enums\DocumentType;
use Factunet\FiscalHonduras\Exceptions\FiscalException;
use Factunet\FiscalHonduras\Models\Cai;
use Factunet\FiscalHonduras\Models\EmissionPoint;
use Factunet\FiscalHonduras\Models\FiscalDocument;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Entrega el siguiente correlativo de un CAI sin saltos ni duplicados.
 *
 * Debe llamarse dentro de la misma transacción que crea el documento: la fila
 * del CAI queda bloqueada (SELECT ... FOR UPDATE) hasta el commit, y si algo
 * falla después, el rollback devuelve el número. Así nunca se "quema" un
 * correlativo sin documento.
 */
class CaiAllocator
{
    /** Busca, sin reservar, el CAI que se usaría hoy. */
    public function findUsable(EmissionPoint $point, DocumentType $type, CarbonInterface $date): ?Cai
    {
        return $this->query($point, $type, $date)->first();
    }

    /** @return array{cai: Cai, sequence: int, number: string} */
    public function allocate(EmissionPoint $point, DocumentType $type, CarbonInterface $date): array
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('CaiAllocator::allocate debe ejecutarse dentro de una transacción.');
        }

        $cai = $this->query($point, $type, $date)->lockForUpdate()->first();

        if (! $cai) {
            throw new FiscalException($this->missingCaiMessage($point, $type, $date));
        }

        $sequence = $cai->nextNumber();

        if ($sequence === null) {
            throw new FiscalException("El CAI {$cai->cai} agotó su rango autorizado.");
        }

        $lastIssueDate = FiscalDocument::withoutGlobalScopes()
            ->where('cai_id', $cai->id)
            ->max('issue_date');

        if ($lastIssueDate && $date->copy()->startOfDay()->lt(Carbon::parse($lastIssueDate)->startOfDay())) {
            throw new FiscalException(sprintf(
                'La fecha de emisión (%s) es anterior al último documento emitido con este CAI (%s). La numeración debe ser cronológica.',
                $date->format('d/m/Y'),
                Carbon::parse($lastIssueDate)->format('d/m/Y'),
            ));
        }

        $cai->last_number = $sequence;
        $cai->save();

        return [
            'cai'      => $cai,
            'sequence' => $sequence,
            'number'   => $cai->formattedNumber($sequence),
        ];
    }

    protected function query(EmissionPoint $point, DocumentType $type, CarbonInterface $date)
    {
        // El CAI más antiguo primero: se agota un rango antes de empezar el siguiente.
        return Cai::withoutGlobalScopes()
            ->with('emissionPoint.establishment')
            ->where('emission_point_id', $point->id)
            ->where('document_type', $type->value)
            ->usableOn($date)
            ->orderBy('deadline_date')
            ->orderBy('range_start')
            ->orderBy('id');
    }

    protected function missingCaiMessage(EmissionPoint $point, DocumentType $type, CarbonInterface $date): string
    {
        $all = Cai::withoutGlobalScopes()
            ->where('emission_point_id', $point->id)
            ->where('document_type', $type->value)
            ->where('is_active', true)
            ->get();

        $base = "No hay un CAI vigente para {$type->label()} en el punto de emisión {$point->full_code}";

        if ($all->isEmpty()) {
            return "{$base}: registre el CAI otorgado por el SAR.";
        }

        if ($all->every(fn (Cai $cai) => $cai->isExpired($date))) {
            return "{$base}: la fecha límite de emisión venció. Solicite una nueva autorización al SAR.";
        }

        if ($all->every(fn (Cai $cai) => $cai->isExhausted() || $cai->isExpired($date))) {
            return "{$base}: el rango autorizado está agotado. Solicite una nueva autorización al SAR.";
        }

        return "{$base} para la fecha {$date->format('d/m/Y')}.";
    }
}
