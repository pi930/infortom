<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Stripe\Stripe;
use Stripe\Checkout\Session;
use App\Models\Devis;
use App\Services\Stripe\PaidCheckoutProcessor;


class PaiementController extends Controller
{
private function pmcOptions(): array
{
    $pmc = config('services.stripe.payment_method_configuration');

    return $pmc ? ['payment_method_configuration' => $pmc] : [];
}

public function checkoutTotal(Devis $devis)
{
    Stripe::setApiKey(config('services.stripe.secret'));

    $montant = (int) round($devis->total_ttc * 100);

    try {

      

    $session = Session::create([
        'line_items' => [[
            'price_data' => [
                'currency' => 'eur',
                'product_data' => [
                    'name' => "Paiement total du devis #{$devis->id}",
                ],
                'unit_amount' => $montant,
            ],
            'quantity' => 1,
        ]],
        'mode' => 'payment',
        'success_url' => route('paiement.success') . '?session_id={CHECKOUT_SESSION_ID}',
        'cancel_url' => route('home'),
        'metadata' => [
            'site' => 'infortom',
            'devis_id' => $devis->id,
            'type_paiement' => 'total',
        ],
    ] + $this->pmcOptions());


    } catch (\Throwable $e) {


        return back()->with('error', $e->getMessage());
    }

    return redirect($session->url);
}

public function checkoutAcompte(Devis $devis)
{
    if (!$devis->acompte_possible) {
        return back()->with('error', 'Acompte non disponible pour ce devis.');
    }

    Stripe::setApiKey(config('services.stripe.secret'));

    $session = Session::create([
        'line_items' => [[
            'price_data' => [
                'currency' => 'eur',
                'product_data' => [
                    'name' => "Acompte sur devis #{$devis->id}",
                ],
                'unit_amount' => 10000, // 100 €
            ],
            'quantity' => 1,
        ]],
        'mode' => 'payment',
        'success_url' => route('paiement.success') . '?session_id={CHECKOUT_SESSION_ID}',
        'cancel_url' => route('home'),
        'metadata' => [
            'site' => 'infortom',
            'devis_id' => $devis->id,
            'type_paiement' => 'acompte',
        ],
    ] + $this->pmcOptions());

    return redirect($session->url);
}

public function checkoutReste(Devis $devis)
{
    if ($devis->paiement_type !== 'acompte') {
        return back()->with('error', 'Le reste n’est payable qu’après acompte.');
    }

    $montant = (int) round(($devis->total_ttc - 100) * 100);

    Stripe::setApiKey(config('services.stripe.secret'));

    $session = Session::create([
        'line_items' => [[
            'price_data' => [
                'currency' => 'eur',
                'product_data' => [
                    'name' => "Reste à payer du devis #{$devis->id}",
                ],
                'unit_amount' => $montant,
            ],
            'quantity' => 1,
        ]],
        'mode' => 'payment',
        'success_url' => route('paiement.success') . '?session_id={CHECKOUT_SESSION_ID}',
        'cancel_url' => route('paiement.cancel'),
        'metadata' => [
            'site' => 'infortom',
            'devis_id' => $devis->id,
            'type_paiement' => 'reste',
        ],
    ] + $this->pmcOptions());

    return redirect($session->url);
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
