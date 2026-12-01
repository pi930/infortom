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

        $qontoConnected = QontoConnection::query()->whereKey(1)->exists();

        return view('admin.paiements.index', compact('paiements', 'qontoConnected'));
    }
}

