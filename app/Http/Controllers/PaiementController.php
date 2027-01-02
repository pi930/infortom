<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Stripe\Stripe;
use Stripe\Checkout\Session;
use App\Models\Devis;
use App\Services\Stripe\PaidCheckoutProcessor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;


class PaiementController extends Controller
{
private function pmcOptions(): array
{
    $pmc = config('services.stripe.payment_method_configuration');

    return $pmc ? ['payment_method_configuration' => $pmc] : [];
}

public function checkoutTotal(Devis $devis)
{
    return $this->startCheckout($devis, 'total');
}

public function checkoutAcompte(Devis $devis)
{
    return $this->startCheckout($devis, 'acompte');
}

public function checkoutReste(Devis $devis)
{
    return $this->startCheckout($devis, 'reste');
}

private function startCheckout(Devis $devis, string $type)
{
    Stripe::setApiKey(config('services.stripe.secret'));

    try {
        $checkout = DB::transaction(function () use ($devis, $type) {
            $locked = Devis::query()->lockForUpdate()->findOrFail($devis->id);
            $allowed = match ($type) {
                'total' => !$locked->paiement_date && (int) round((float) $locked->total_ttc * 100) > 0,
                'acompte' => !$locked->paiement_date && $locked->acompte_possible,
                'reste' => $locked->paiement_type === 'acompte'
                    && (int) round(((float) $locked->total_ttc - 100) * 100) > 0,
            };
            if (!$allowed) {
                throw new \RuntimeException(match ($type) {
                    'acompte' => 'Acompte non disponible pour ce devis.',
                    'reste' => 'Le reste n’est payable qu’après acompte.',
                    default => 'Ce devis ne peut plus être payé en totalité.',
                });
            }

            $active = DB::table('stripe_checkout_sessions')
                ->where('devis_id', $locked->id)
                ->whereIn('status', ['creating', 'pending'])
                ->latest('id')
                ->first();
            if ($active) {
                if ($active->type !== $type) {
                    throw new \RuntimeException('Un paiement est déjà en cours pour ce devis.');
                }
                return (array) $active;
            }

            $idempotencyKey = (string) Str::uuid();
            $id = DB::table('stripe_checkout_sessions')->insertGetId([
                'devis_id' => $locked->id,
                'type' => $type,
                'idempotency_key' => $idempotencyKey,
                'status' => 'creating',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            return (array) DB::table('stripe_checkout_sessions')->where('id', $id)->first();
        });

        if (!empty($checkout['stripe_session_id'])) {
            $existing = Session::retrieve($checkout['stripe_session_id']);
            if ($existing->status === 'expired') {
                DB::table('stripe_checkout_sessions')->where('id', $checkout['id'])->update([
                    'status' => 'expired', 'updated_at' => now(),
                ]);
                return $this->startCheckout($devis, $type);
            }
            if (!empty($existing->url)) {
                return redirect($existing->url);
            }
            return redirect()->route('paiement.success', ['session_id' => $existing->id]);
        }

        $amount = match ($type) {
            'total' => (int) round((float) $devis->total_ttc * 100),
            'acompte' => 10000,
            'reste' => (int) round(((float) $devis->total_ttc - 100) * 100),
        };
        $label = match ($type) {
            'total' => "Paiement total du devis #{$devis->id}",
            'acompte' => "Acompte sur devis #{$devis->id}",
            'reste' => "Reste à payer du devis #{$devis->id}",
        };
        $session = Session::create([
            'line_items' => [[
                'price_data' => [
                    'currency' => 'eur',
                    'product_data' => ['name' => $label],
                    'unit_amount' => $amount,
                ],
                'quantity' => 1,
            ]],
            'mode' => 'payment',
            'success_url' => route('paiement.success') . '?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('paiement.cancel'),
            'metadata' => [
                'site' => 'infortom', 'devis_id' => $devis->id, 'type_paiement' => $type,
            ],
        ] + $this->pmcOptions(), ['idempotency_key' => $checkout['idempotency_key']]);

        DB::table('stripe_checkout_sessions')->where('id', $checkout['id'])->update([
            'stripe_session_id' => $session->id,
            'checkout_url' => $session->url,
            'status' => 'pending',
            'updated_at' => now(),
        ]);
        return redirect($session->url);
    } catch (\Throwable $e) {
        \Log::error('Création de session Stripe impossible : ' . $e->getMessage(), ['devis_id' => $devis->id]);
        return back()->with('error', 'Le paiement n’a pas pu être démarré. Réessayez dans quelques instants.');
    }
}
 public function success(Request $request, PaidCheckoutProcessor $processor)
{
    \Log::info('Retour Stripe atteint');

    $sessionId = $request->get('session_id');

    if (!$sessionId) {
        return redirect()->route('home')
            ->with('error', 'Session Stripe introuvable.');
    }

    try {
        Stripe::setApiKey(config('services.stripe.secret'));
        $session = Session::retrieve($sessionId);
    } catch (\Throwable $e) {
        \Log::error('Impossible de récupérer la session Stripe : '.$e->getMessage());

        return redirect()->route('home')
            ->with('error', 'Impossible de vérifier le paiement.');
    }

    if ($session->payment_status !== 'paid') {
        return redirect()->route('home')
            ->with('error', 'Paiement non confirmé.');
    }

    try {
        $facture = $processor->process($session);
        if (!$facture) {
            return redirect()->route('home')->with('error', 'Paiement non confirmé.');
        }
    } catch (\Throwable $e) {
        \Log::error('Erreur de traitement du paiement : '.$e->getMessage());

        return redirect()->route('home')
            ->with('error', 'Paiement reçu, mais le traitement de la facture est en cours de vérification. Contacte Infortom si nécessaire.');
    }

    return redirect()->route('home')
        ->with('success', 'Paiement effectué avec succès.');
}

    public function cancel()
    {
        return redirect()->route('home')->with('error', 'Paiement annulé.');
    }
}
