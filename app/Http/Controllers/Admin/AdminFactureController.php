<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Devis;
use App\Services\Qonto\QontoInvoiceImportService;

class AdminFactureController extends Controller
{
    public function show(Devis $devis)
    {
        return $this->openQontoInvoice($devis);
    }

    public function download(Devis $devis)
    {
        return $this->openQontoInvoice($devis);
    }

    public function send(Devis $devis, QontoInvoiceImportService $service)
    {
        abort_if(!$devis->paiement_date, 409, 'Le paiement doit être confirmé avant de créer la facture.');
        $type = match ($devis->paiement_type) {
            'total' => 'totale', 'acompte' => 'acompte', 'reste' => 'solde', default => abort(404),
        };
        $facture = $devis->factures()->where('type', $type)->firstOrFail();
        $service->importIssuedInvoice($facture, true);
        $facture->refresh();
        return $facture->qonto_status === 'paid'
            ? back()->with('success', 'La facture a été traitée via Qonto.')
            : back()->with('error', $facture->qonto_last_error ?: 'La facture Qonto est en attente de traitement.');
    }

    private function openQontoInvoice(Devis $devis)
    {
        $facture = $devis->factures()->latest('id')->firstOrFail();
        abort_unless($facture->qonto_invoice_url, 404, 'La facture Qonto n’est pas encore disponible.');
        return redirect()->away($facture->qonto_invoice_url);
    }
}
