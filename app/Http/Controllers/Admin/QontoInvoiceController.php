<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Facture;
use App\Services\Qonto\QontoInvoiceImportService;
use Illuminate\Http\Request;

class QontoInvoiceController extends Controller
{
    public function import(Request $request, Facture $facture, QontoInvoiceImportService $service)
    {
        if (!$facture->devis?->paiement_date) {
            return back()->with('error', 'La facture Qonto ne peut être créée qu’après confirmation du paiement.');
        }

        $service->importIssuedInvoice($facture, true, $request->boolean('force_unknown'));

        $facture = $facture->fresh();
        if ($facture->qonto_status === 'paid') {
            return back()->with('success', 'Facture Qonto créée et paiement synchronisé.');
        }

        if ($facture->qonto_invoice_id) {
            return back()->with('error', 'La facture est dans Qonto, mais son statut payé n’a pas pu être synchronisé : '
                . ($facture->qonto_last_error ?: 'réessaie depuis cette page.'));
        }

        return back()->with('error', $facture->qonto_last_error ?: 'La facture n’a pas pu être importée dans Qonto.');
    }
}
