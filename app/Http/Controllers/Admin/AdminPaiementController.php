<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Devis;
use App\Models\QontoConnection;

class AdminPaiementController extends Controller
{
    public function index()
    {
        $paiements = Devis::with('factures')
            ->whereNotNull('paiement_date')
            ->orderBy('paiement_date', 'desc')
            ->get();

        $apiKeyConfigured = config('services.qonto.api_login') && config('services.qonto.api_secret');
        $qontoConnected = $apiKeyConfigured || QontoConnection::query()->whereKey(1)->exists();

        return view('admin.paiements.index', compact('paiements', 'qontoConnected'));
    }
}

