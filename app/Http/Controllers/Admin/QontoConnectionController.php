<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\QontoConnection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class QontoConnectionController extends Controller
{
    public function redirect()
    {
        $clientId = config('services.qonto.client_id');
        $redirectUri = config('services.qonto.redirect_uri') ?: route('admin.qonto.callback');

        if (!$clientId || !config('services.qonto.client_secret')) {
            return back()->with('error', 'Configure les identifiants OAuth Qonto sur le serveur avant de connecter le compte.');
        }

        $state = Str::random(64);
        session(['qonto_oauth_state' => $state]);

        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => config('services.qonto.scopes'),
            'state' => $state,
        ]);

        return redirect(rtrim(config('services.qonto.oauth_base_url'), '/') . '/oauth2/auth?' . $query);
    }

    public function callback(Request $request)
    {
        $expectedState = session()->pull('qonto_oauth_state');
        $receivedState = $request->query('state');

        if (!$expectedState || !$receivedState || !hash_equals($expectedState, $receivedState)) {
            return redirect()->route('admin.paiements.index')
                ->with('error', 'La connexion Qonto a échoué : vérification de sécurité invalide. Réessaie.');
        }

        if ($request->filled('error') || !$request->filled('code')) {
            return redirect()->route('admin.paiements.index')
                ->with('error', 'La connexion Qonto a été refusée ou interrompue.');
        }

        $response = Http::asForm()
            ->timeout(20)
            ->post(rtrim(config('services.qonto.oauth_base_url'), '/') . '/oauth2/token', [
                'client_id' => config('services.qonto.client_id'),
                'client_secret' => config('services.qonto.client_secret'),
                'grant_type' => 'authorization_code',
                'redirect_uri' => config('services.qonto.redirect_uri') ?: route('admin.qonto.callback'),
                'code' => $request->query('code'),
            ]);

        if (!$response->successful() || !$response->json('access_token')) {
            report(new \RuntimeException('Échange du code OAuth Qonto refusé (' . $response->status() . ').'));

            return redirect()->route('admin.paiements.index')
                ->with('error', 'Qonto n’a pas pu autoriser la connexion. Vérifie l’application OAuth et son adresse de retour.');
        }

        $tokens = $response->json();
        $connection = QontoConnection::query()->find(1) ?? new QontoConnection();
        $connection->fill([
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'] ?? '',
            'scope' => $tokens['scope'] ?? config('services.qonto.scopes'),
            'expires_at' => now()->addSeconds((int) ($tokens['expires_in'] ?? 3600)),
        ])->save();

        return redirect()->route('admin.paiements.index')
            ->with('success', 'Qonto est connecté. Les prochains paiements confirmés déclencheront la création des factures Qonto.');
    }
}
