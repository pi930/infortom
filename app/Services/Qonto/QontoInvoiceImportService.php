<?php

namespace App\Services\Qonto;

use App\Models\Facture;
use App\Models\QontoConnection;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Client\RequestException;
use RuntimeException;
use Throwable;

class QontoInvoiceImportService
{
    public function importIssuedInvoice(
        Facture $facture,
        bool $manualRetry = false,
        bool $forceUnknownRetry = false
    ): void
    {
        if ($facture->qonto_invoice_id) {
            if ($manualRetry && $facture->qonto_status === 'payment_sync_failed') {
                $this->markInvoiceAsPaid($facture);
            }
            return;
        }

        // Qonto's import endpoint is not idempotent. Never blindly repeat a
        // request whose outcome may be unknown; reconcile it by invoice number.
        if (in_array($facture->qonto_status, ['sending', 'unknown'], true)) {
            $reconciliation = $this->reconcileUnknownImport($facture);
            $facture = $facture->fresh();
            if ($facture->qonto_invoice_id || $reconciliation !== false || !$forceUnknownRetry) {
                return;
            }
        }

        if ($facture->qonto_status === 'failed' && !$manualRetry) {
            return;
        }

        $connection = QontoConnection::query()->find(1);
        if (!$connection) {
            $facture->update([
                'qonto_status' => 'not_connected',
                'qonto_last_error' => 'Qonto n’est pas encore connecté depuis l’administration.',
            ]);
            return;
        }

        $requestStarted = false;
        try {
            $path = $this->ensureInvoicePdf($facture);
            $pdf = Storage::disk('public')->get($path);
            if (strlen($pdf) > 5 * 1024 * 1024) {
                throw new RuntimeException('Le PDF dépasse la limite Qonto de 5 Mo.');
            }

            $filename = basename($path);
            $facture->update([
                'qonto_status' => 'sending',
                'qonto_attempted_at' => now(),
                'qonto_last_error' => null,
            ]);

            $requestStarted = true;
            $response = $this->uploadInvoice($connection, $pdf, $filename);
            $imported = data_get($response->json(), 'client_invoices.0');

            if (!is_array($imported) || empty($imported['invoice_id'])) {
                throw new RuntimeException('Qonto a accepté la requête sans retourner l’identifiant de la facture importée.');
            }

            $facture->update([
                'qonto_invoice_id' => $imported['invoice_id'],
                'qonto_attachment_id' => $imported['attachment_id'] ?? null,
                'qonto_status' => 'imported',
                'qonto_sent_at' => now(),
                'qonto_last_error' => null,
            ]);

            $this->markInvoiceAsPaid($facture->fresh());
        } catch (Throwable $exception) {
            $message = mb_substr($exception->getMessage(), 0, 60000);
            $outcomeUnknown = $requestStarted && (!($exception instanceof RequestException)
                || !$exception->response
                || $exception->response->status() >= 500);
            $facture->update([
                'qonto_status' => $outcomeUnknown ? 'unknown' : 'failed',
                'qonto_last_error' => $message,
            ]);
            Log::error('Échec de l’import Qonto pour la facture #' . $facture->id . ' : ' . $message);
        }
    }

    private function reconcileUnknownImport(Facture $facture): ?bool
    {
        try {
            $connection = QontoConnection::query()->findOrFail(1);
            $url = rtrim(config('services.qonto.api_base_url'), '/') . '/v2/client_invoices';
            $page = 1;
            $match = null;
            do {
                $token = $this->accessToken($connection);
                $query = [
                    'exclude_imported' => 'false',
                    'filter[created_at_from]' => ($facture->qonto_attempted_at ?? now()->subHour())->copy()->subMinutes(2)->toIso8601String(),
                    'per_page' => 100,
                    'page' => $page,
                ];
                $response = $this->apiRequest($token)->get($url, $query);
                if ($response->status() === 401) {
                    $token = $this->accessToken($connection, true);
                    $response = $this->apiRequest($token)->get($url, $query);
                }
                $response->throw();

                $match = collect($response->json('client_invoices', []))
                    ->firstWhere('number', $facture->numero);
                $page = data_get($response->json(), 'meta.next_page');
            } while (!$match && $page && $page <= 10);

            if ($match && !empty($match['id'])) {
                $facture->update([
                    'qonto_invoice_id' => $match['id'],
                    'qonto_status' => 'imported',
                    'qonto_sent_at' => now(),
                    'qonto_last_error' => null,
                ]);
                $this->markInvoiceAsPaid($facture->fresh());
                return true;
            }

            $facture->update([
                'qonto_status' => 'unknown',
                'qonto_last_error' => 'Qonto n’a pas confirmé le résultat de l’import. Vérifie la facture dans Qonto avant toute nouvelle tentative pour éviter un doublon.',
            ]);
            return false;
        } catch (Throwable $exception) {
            $facture->update([
                'qonto_status' => 'unknown',
                'qonto_last_error' => 'Résultat d’import incertain. Vérifie la facture dans Qonto avant toute nouvelle tentative.',
            ]);
            Log::warning('Impossible de vérifier l’import Qonto de la facture #' . $facture->id . ' : ' . $exception->getMessage());
            return null;
        }
    }

    public function markInvoiceAsPaid(Facture $facture): void
    {
        if (!$facture->qonto_invoice_id) {
            return;
        }

        try {
            $connection = QontoConnection::query()->findOrFail(1);
            $baseUrl = rtrim(config('services.qonto.api_base_url'), '/') . '/v2/client_invoices/'
                . rawurlencode($facture->qonto_invoice_id);
            $token = $this->accessToken($connection);
            $details = $this->apiRequest($token)->get($baseUrl);
            if ($details->status() === 401) {
                $token = $this->accessToken($connection, true);
                $details = $this->apiRequest($token)->get($baseUrl);
            }
            $details->throw();

            if (data_get($details->json(), 'client_invoice.status') === 'paid') {
                $facture->update(['qonto_status' => 'paid', 'qonto_last_error' => null]);
                return;
            }

            $url = $baseUrl . '/mark_as_paid';
            $payload = [
                'paid_at' => optional($facture->devis?->paiement_date)->toDateString()
                    ?? optional($facture->date_facture)->toDateString()
                    ?? now()->toDateString(),
            ];

            $response = $this->apiRequest($token)->post($url, $payload);
            if ($response->status() === 401) {
                $token = $this->accessToken($connection, true);
                $response = $this->apiRequest($token)->post($url, $payload);
            }
            $response->throw();

            $facture->update([
                'qonto_status' => 'paid',
                'qonto_last_error' => null,
            ]);
        } catch (Throwable $exception) {
            $message = mb_substr($exception->getMessage(), 0, 60000);
            $facture->update([
                'qonto_status' => 'payment_sync_failed',
                'qonto_last_error' => $message,
            ]);
            Log::error('Facture importée dans Qonto mais statut payé non synchronisé pour la facture #'
                . $facture->id . ' : ' . $message);
        }
    }

    private function uploadInvoice(QontoConnection $connection, string $pdf, string $filename)
    {
        $url = rtrim(config('services.qonto.api_base_url'), '/') . '/v2/client_invoices/bulk';
        $token = $this->accessToken($connection);
        $response = $this->sendInvoice($url, $token, $pdf, $filename);

        if ($response->status() === 401) {
            $token = $this->accessToken($connection, true);
            $response = $this->sendInvoice($url, $token, $pdf, $filename);
        }

        $response->throw();
        return $response;
    }

    private function sendInvoice(string $url, string $token, string $pdf, string $filename)
    {
        return $this->apiRequest($token, 60)
            ->attach('client_invoices', $pdf, $filename)
            ->post($url, ['import_clients' => 'true']);
    }

    private function apiRequest(string $token, int $timeout = 30)
    {
        $request = Http::withToken($token)->timeout($timeout);
        if (config('services.qonto.staging_token')) {
            $request = $request->withHeader('X-Qonto-Staging-Token', config('services.qonto.staging_token'));
        }

        return $request;
    }

    private function accessToken(QontoConnection $connection, bool $forceRefresh = false): string
    {
        if (!$forceRefresh && $connection->expires_at && $connection->expires_at->gt(now()->addMinute())) {
            return $connection->access_token;
        }

        if (!$connection->refresh_token) {
            throw new RuntimeException('La connexion Qonto n’a pas de jeton de renouvellement. Reconnecte Qonto depuis l’administration.');
        }

        $response = Http::asForm()
            ->timeout(20)
            ->post(rtrim(config('services.qonto.oauth_base_url'), '/') . '/oauth2/token', [
                'client_id' => config('services.qonto.client_id'),
                'client_secret' => config('services.qonto.client_secret'),
                'grant_type' => 'refresh_token',
                'refresh_token' => $connection->refresh_token,
            ]);

        if (!$response->successful() || !$response->json('access_token')) {
            throw new RuntimeException('Le jeton Qonto a expiré. Reconnecte Qonto depuis l’administration.');
        }

        $tokens = $response->json();
        $connection->update([
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'] ?? $connection->refresh_token,
            'scope' => $tokens['scope'] ?? $connection->scope,
            'expires_at' => now()->addSeconds((int) ($tokens['expires_in'] ?? 3600)),
        ]);

        return $tokens['access_token'];
    }

    private function ensureInvoicePdf(Facture $facture): string
    {
        $disk = Storage::disk('public');
        if ($facture->pdf_path && $disk->exists($facture->pdf_path)) {
            return $facture->pdf_path;
        }

        $devis = $facture->devis;
        if (!$devis) {
            throw new RuntimeException('Le devis lié à cette facture est introuvable.');
        }

        $viewSuffix = match ($facture->type) {
            'totale' => 'total',
            'acompte' => 'acompte',
            'solde' => 'reste',
            default => throw new RuntimeException('Le type de facture ne peut pas être exporté vers Qonto.'),
        };

        $path = "factures/facture_{$viewSuffix}_devis_{$devis->id}.pdf";
        $disk->makeDirectory('factures');
        $disk->put($path, Pdf::loadView("pdf.facture_{$viewSuffix}", [
            'devis' => $devis,
            'facture' => $facture,
        ])->output());

        $facture->update(['pdf_path' => $path]);

        return $path;
    }
}
