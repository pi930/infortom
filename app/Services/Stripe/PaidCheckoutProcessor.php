<?php

namespace App\Services\Stripe;

use App\Models\Devis;
use App\Models\Facture;
use App\Services\Qonto\QontoInvoiceImportService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Stripe\Checkout\Session;

class PaidCheckoutProcessor
{
    public function __construct(private QontoInvoiceImportService $qontoInvoices) {}

    public function process(object $session): ?Facture
    {
        $metadata = $session->metadata ?? null;
        $devisId = $metadata->devis_id ?? null;
        $type = $metadata->type_paiement ?? null;
        if (($metadata->site ?? null) !== 'infortom' || !$devisId || !in_array($type, ['total', 'acompte', 'reste'], true)) {
            throw new RuntimeException('Session Stripe sans métadonnées Infortom valides.');
        }
        if (($session->payment_status ?? null) !== 'paid') {
            return null;
        }

        $facture = DB::transaction(function () use ($session, $devisId, $type) {
            $sessionId = (string) ($session->id ?? '');
            if ($sessionId === '') {
                throw new RuntimeException('Session Stripe sans identifiant.');
            }

            $devis = Devis::query()->lockForUpdate()->find($devisId);
            if (!$devis) {
                throw new RuntimeException("Devis #{$devisId} introuvable.");
            }

            // Read the ledger after locking the quote so concurrent webhook retries see
            // the first transaction's invoice association and return it idempotently.
            $checkout = DB::table('stripe_checkout_sessions')
                ->where('stripe_session_id', $sessionId)
                ->lockForUpdate()
                ->first();
            if ($checkout?->facture_id) {
                return Facture::query()->findOrFail($checkout->facture_id);
            }
            if ($checkout && ((int) $checkout->devis_id !== (int) $devisId || $checkout->type !== $type)) {
                throw new RuntimeException('La session Stripe ne correspond pas au paiement enregistré.');
            }

            $expected = match ($type) {
                'total' => !$devis->paiement_date
                    ? (int) round((float) $devis->total_ttc * 100) : null,
                'acompte' => $devis->acompte_possible && !$devis->paiement_date ? 10000 : null,
                'reste' => $devis->paiement_type === 'acompte'
                    ? (int) round(((float) $devis->total_ttc - 100) * 100) : null,
            };
            if ($expected === null || (int) ($session->amount_total ?? -1) !== $expected
                || strtolower((string) ($session->currency ?? '')) !== 'eur') {
                throw new RuntimeException("Le paiement Stripe ne correspond pas au devis #{$devis->id}.");
            }

            $invoiceType = match ($type) { 'total' => 'totale', 'acompte' => 'acompte', 'reste' => 'solde' };
            $facture = Facture::query()->where('devis_id', $devis->id)->where('type', $invoiceType)->first();
            if (!$facture) {
                $amount = $expected / 100;
                $facture = Facture::create([
                    'devis_id' => $devis->id,
                    'numero' => 'INF-' . now()->format('Y') . '-' . str_pad((string) ((Facture::max('id') ?? 0) + 1), 6, '0', STR_PAD_LEFT),
                    'type' => $invoiceType,
                    'montant' => $amount,
                    'montant_ht' => $amount,
                    'montant_ttc' => $amount,
                    'tva' => 0,
                    'date_facture' => now(),
                    'email_envoye' => false,
                ]);
            }

            $devis->update([
                'statut' => $type === 'acompte' ? 'acompte_payé' : 'payé',
                'paiement_type' => $type,
                'paiement_date' => now(),
            ]);

            if ($checkout) {
                DB::table('stripe_checkout_sessions')->where('id', $checkout->id)->update([
                    'status' => 'paid', 'facture_id' => $facture->id, 'updated_at' => now(),
                ]);
            } else {
                // Retain a unique record for legacy Stripe sessions created before this migration.
                DB::table('stripe_checkout_sessions')->insert([
                    'devis_id' => $devis->id,
                    'type' => $type,
                    'idempotency_key' => 'legacy-' . hash('sha256', $sessionId),
                    'stripe_session_id' => $sessionId,
                    'status' => 'paid',
                    'facture_id' => $facture->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $facture;
        });

        Log::info('Paiement Stripe confirmé pour la facture ' . $facture->numero);
        $this->qontoInvoices->importIssuedInvoice($facture);
        return $facture->fresh();
    }
}
