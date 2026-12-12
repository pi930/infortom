<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Stripe\Stripe;
use Stripe\Webhook;
use App\Services\Stripe\PaidCheckoutProcessor;

class StripeWebhookController extends Controller
{
    public function handle(Request $request, PaidCheckoutProcessor $processor)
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

        try {
            $processor->process($session);
        } catch (\Throwable $e) {
            Log::error('Traitement du paiement Stripe échoué: ' . $e->getMessage(), ['session_id' => $session->id ?? null]);
            return response('Payment processing failed; retry required', 500);
        }

        return response('Webhook handled', 200);
    }
}
