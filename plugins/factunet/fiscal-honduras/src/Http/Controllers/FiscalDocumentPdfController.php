<?php

namespace Factunet\FiscalHonduras\Http\Controllers;

use Barryvdh\DomPDF\Facade\Pdf;
use Factunet\FiscalHonduras\Models\FiscalDocument;
use Illuminate\Http\Response;

class FiscalDocumentPdfController
{
    public function __invoke(int $document): Response
    {
        // La consulta respeta el alcance por empresa: un usuario solo imprime
        // documentos de las empresas a las que tiene acceso.
        $document = FiscalDocument::query()->with(['move.company'])->findOrFail($document);

        $document->log('impreso', ['ip' => request()->ip()]);

        $pdf = Pdf::loadView('fiscal-honduras::pdf.fiscal-document', [
            'document' => $document,
            'copies'   => $document->document_type->copies(),
        ])->setPaper('letter');

        return $pdf->stream(str_replace('-', '', $document->number).'.pdf');
    }
}
