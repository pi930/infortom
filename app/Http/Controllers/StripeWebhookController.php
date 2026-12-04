<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Stripe\Stripe;
use Stripe\Webhook;
use App\Models\Devis;

class StripeWebhookController extends Controller
{
    public function handle(Request $request)
    {
        // Récupération de la signature envoyée par Stripe
        $signature = $request->header('Stripe-Signature');

        // Clé secrète du webhook (whsec_xxx)
        $endpointSecret = config('services.stripe.webhook_secret');

        if (!$endpointSecret) {
            Log::critical('Stripe webhook secret is not configured.');
            return response('Webhook endpoint is not configured', 500);
        }

        // Récupération du payload brut
        $payload = $request->getContent();

        try {
            // Vérification de la signature Stripe
            $event = Webhook::constructEvent(
                $payload,
                $signature,
                $endpointSecret
            );
        } catch (\Exception $e) {
            Log::error('Stripe Webhook signature error: ' . $e->getMessage());
            return response('Invalid signature', 400);
        }

        // Les paiements différés peuvent être confirmés après checkout.session.completed.
        if (!in_array($event->type, [
            'checkout.session.completed',
            'checkout.session.async_payment_succeeded',
        ], true)) {
            return response('Event ignored', 200);
        }

        $session = $event->data->object;

        // Une session terminée peut encore être en attente (ou échouer ensuite).
        if (($session->payment_status ?? null) !== 'paid') {
            Log::info('Stripe Checkout session is not paid yet: ' . ($session->id ?? 'unknown'));
            return response('Payment not completed', 200);
        }

        $devisId = $session->metadata->devis_id ?? null;
        $typePaiement = $session->metadata->type_paiement ?? null;

        if (!$devisId || !in_array($typePaiement, ['total', 'acompte', 'reste'], true)) {
            Log::warning('Stripe Checkout session has invalid quote or payment metadata.');
            return response('Invalid payment metadata', 200);
        }

        $devis = Devis::find($devisId);
        if (!$devis) {
            Log::error("Devis introuvable pour l'ID : {$devisId}");
            return response('Quote not found', 200);
        }

        $expectedAmount = match ($typePaiement) {
            'total' => (int) round($devis->total_ttc * 100),
            'acompte' => $devis->acompte_possible ? 10000 : null,
            'reste' => $devis->paiement_type === 'acompte'
                ? (int) round(($devis->total_ttc - 100) * 100)
                : null,
        };

        if (($session->metadata->site ?? null) !== 'infortom'
            || $expectedAmount === null
            || (int) ($session->amount_total ?? -1) !== $expectedAmount
            || strtolower((string) ($session->currency ?? '')) !== 'eur') {
            Log::warning("Stripe Checkout session ne correspond pas au devis #{$devis->id}.");
            return response('Payment does not match quote', 200);
        }

        // Ignore les répétitions d'événements et les anciens acomptes reçus après règlement total.
        if ($devis->statut === 'payé'
            || ($devis->paiement_type === $typePaiement && $devis->paiement_date)) {
            return response('Already handled', 200);
        }

        $devis->statut = $typePaiement === 'acompte' ? 'acompte_payé' : 'payé';
        $devis->paiement_type = $typePaiement;
        $devis->paiement_date = now();
        $devis->save();

        Log::info("Paiement Stripe confirmé pour le devis #{$devis->id}");


        return response('Webhook handled', 200);
    }
}
