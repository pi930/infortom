<?php

namespace App\Services\Qonto;

use App\Models\Devis;
use App\Models\Facture;
use App\Models\QontoConnection;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Creates Qonto's own invoice from a paid Infortom quote, sends it through
 * Qonto's e-invoicing network when the client is reachable, and syncs Stripe's
 * confirmed payment to the Qonto invoice.
 */
class QontoInvoiceImportService
{
    public function importIssuedInvoice(
        Facture $facture,
        bool $manualRetry = false,
        bool $forceUnknownRetry = false
    ): void {
        $facture->refresh();

        if ($facture->qonto_invoice_id) {
            $this->finishExistingInvoice($facture, $manualRetry);
            return;
        }

        if (in_array($facture->qonto_status, ['creating', 'unknown'], true)) {
            if ($facture->qonto_status === 'creating' || $forceUnknownRetry || $manualRetry) {
                $this->reconcileUnknownCreation($facture);
                $facture->refresh();
                if ($facture->qonto_invoice_id) {
                    $this->finishExistingInvoice($facture, $manualRetry);
                    return;
                }
            }

            if ($facture->qonto_status === 'unknown') {
                return;
            }
        }

        if ($facture->qonto_status === 'failed' && !$manualRetry) {
            return;
        }

        $connection = QontoConnection::query()->find(1);
        if (!$this->hasApiKey() && !$connection) {
            $facture->update([
                'qonto_status' => 'not_connected',
                'qonto_last_error' => 'Qonto n’est pas encore connecté depuis l’administration.',
            ]);
            return;
        }

        if (!config('services.qonto.invoice_iban')) {
            $facture->update([
                'qonto_status' => 'failed',
                'qonto_last_error' => 'Configure QONTO_INVOICE_IBAN sur Render avec l’IBAN du compte qui doit recevoir les paiements.',
            ]);
            return;
        }

        $facture->update([
            'qonto_status' => 'creating',
            'qonto_attempted_at' => now(),
            'qonto_last_error' => null,
        ]);

        $requestStarted = false;
        try {
            $devis = $facture->devis;
            if (!$devis) {
                throw new RuntimeException('Le devis lié à cette facture est introuvable.');
            }

            $token = $this->hasApiKey() ? null : $this->accessToken($connection);
            $clientId = $this->resolveClient($devis, $token, $connection);
            $devis->update(['qonto_client_id' => $clientId]);

            $url = $this->apiUrl('/v2/client_invoices');
            $payload = $this->invoicePayload($facture, $devis, $clientId);
            $requestStarted = true;
            $response = $this->request('post', $url, $connection, $payload, $token);
            $invoice = $response->json('client_invoice');

            if (!is_array($invoice) || empty($invoice['id'])) {
                throw new RuntimeException('Qonto n’a pas retourné l’identifiant de la facture créée.');
            }

            $facture->update([
                'qonto_invoice_id' => $invoice['id'],
                'qonto_invoice_url' => $invoice['invoice_url'] ?? null,
                'numero' => $invoice['number'] ?? $facture->numero,
                'qonto_status' => 'created',
                'qonto_einvoicing_status' => null,
                'qonto_last_error' => null,
            ]);

            $this->finishExistingInvoice($facture->fresh(), $manualRetry);
        } catch (Throwable $exception) {
            $message = mb_substr($exception->getMessage(), 0, 60000);
            $unknown = $requestStarted && !$facture->fresh()->qonto_invoice_id
                && !($exception instanceof \Illuminate\Http\Client\RequestException
                    && $exception->response
                    && $exception->response->status() < 500);

            $facture->update([
                'qonto_status' => $unknown ? 'unknown' : 'failed',
                'qonto_last_error' => $unknown
                    ? 'Résultat de création incertain. Vérifie la facture dans Qonto avant toute nouvelle tentative.'
                    : $message,
            ]);
            Log::error('Échec de la création de la facture Qonto #' . $facture->id . ' : ' . $message);

            if ($unknown) {
                $this->reconcileUnknownCreation($facture);
                if ($facture->fresh()->qonto_invoice_id) {
                    $this->finishExistingInvoice($facture->fresh(), $manualRetry);
                }
            }
        }
    }

    public function markInvoiceAsPaid(Facture $facture): void
    {
        $this->finishExistingInvoice($facture, true);
    }

    private function finishExistingInvoice(Facture $facture, bool $manualRetry): void
    {
        if (!$facture->qonto_invoice_id) {
            return;
        }

        try {
            $connection = QontoConnection::query()->find(1);
            if (!$this->hasApiKey() && !$connection) {
                throw new RuntimeException('Qonto n’est pas encore connecté depuis l’administration.');
            }
            $baseUrl = $this->apiUrl('/v2/client_invoices/' . rawurlencode($facture->qonto_invoice_id));
            $token = $this->hasApiKey() ? null : $this->accessToken($connection);
            $detailsResponse = $this->request('get', $baseUrl, $connection, [], $token);
            $invoice = $detailsResponse->json('client_invoice', []);

            if (($invoice['status'] ?? null) === 'draft') {
                $this->request('post', $baseUrl . '/finalize', $connection, [], $token);
                $finalizedDetails = $this->request('get', $baseUrl, $connection, [], $token);
                $invoice = $finalizedDetails->json('client_invoice', $invoice);
                if (($invoice['status'] ?? null) === 'draft') {
                    throw new RuntimeException('Qonto a conservé la facture en brouillon. Elle ne sera pas envoyée au client sous forme de pro forma.');
                }
                $facture->update([
                    'numero' => $invoice['number'] ?? $facture->numero,
                    'qonto_invoice_url' => $invoice['invoice_url'] ?? $facture->qonto_invoice_url,
                    'qonto_status' => 'created',
                ]);
            }

            // Stripe has already confirmed this payment. Record it in Qonto
            // before sending so Qonto's email cannot present it as unpaid.
            if (($invoice['status'] ?? null) !== 'paid') {
                $this->request('post', $baseUrl . '/mark_as_paid', $connection, [
                    'paid_at' => optional($facture->devis?->paiement_date)->toDateString()
                        ?? optional($facture->date_facture)->toDateString()
                        ?? now()->toDateString(),
                ], $token);
                $invoice['status'] = 'paid';
            }

            // Qonto exposes e_invoicing_reachable on the client resource,
            // not on the client invoice resource.
            $reachable = $this->isClientReachableForEInvoicing(
                $facture->devis?->qonto_client_id,
                $connection,
                $token
            );
            $sendState = $facture->qonto_einvoicing_status;

            if (!$facture->qonto_sent_at && !$sendState) {
                if ($reachable) {
                    $this->request('post', $baseUrl . '/send_by_einvoice', $connection, [], $token);
                    $facture->update([
                        'qonto_sent_at' => now(),
                        'qonto_einvoicing_status' => 'processing',
                    ]);
                } else {
                    $this->request('post', $baseUrl . '/send', $connection, [
                        'send_to' => [$facture->devis?->client_email],
                        'email_title' => 'Facture acquittée ' . $facture->numero . ' – Infortom',
                        'email_body' => 'Veuillez trouver votre facture acquittée ' . $facture->numero . '. Le règlement correspondant a été reçu par carte via Stripe. Aucun paiement supplémentaire n’est attendu pour cette facture.',
                    ], $token);
                    $facture->update([
                        'qonto_sent_at' => now(),
                        'qonto_einvoicing_status' => 'email_sent',
                    ]);
                }
            } elseif ($manualRetry && $sendState === 'failed') {
                if ($reachable) {
                    $this->request('post', $baseUrl . '/send_by_einvoice', $connection, [], $token);
                    $facture->update([
                        'qonto_sent_at' => now(),
                        'qonto_einvoicing_status' => 'processing',
                    ]);
                } else {
                    $this->request('post', $baseUrl . '/send', $connection, [
                        'send_to' => [$facture->devis?->client_email],
                        'email_title' => 'Facture acquittée ' . $facture->numero . ' – Infortom',
                        'email_body' => 'Veuillez trouver votre facture acquittée ' . $facture->numero . '. Le règlement correspondant a été reçu par carte via Stripe. Aucun paiement supplémentaire n’est attendu pour cette facture.',
                    ], $token);
                    $facture->update([
                        'qonto_sent_at' => now(),
                        'qonto_einvoicing_status' => 'email_sent',
                    ]);
                }
            }

            $facture->update([
                'qonto_status' => 'paid',
                'qonto_last_error' => null,
            ]);
        } catch (Throwable $exception) {
            $message = mb_substr($exception->getMessage(), 0, 60000);
            $facture->update([
                'qonto_status' => 'payment_sync_failed',
                'qonto_einvoicing_status' => $facture->qonto_sent_at ? $facture->qonto_einvoicing_status : 'failed',
                'qonto_last_error' => $message,
            ]);
            Log::error('Synchronisation de la facture Qonto #' . $facture->id . ' impossible : ' . $message);
        }
    }

    private function resolveClient(Devis $devis, ?string &$token, ?QontoConnection $connection): string
    {
        if ($devis->qonto_client_id) {
            return $devis->qonto_client_id;
        }

        $company = (bool) $devis->is_company;
        $filter = $company && $devis->company_siren
            ? 'tax_identification_number'
            : 'email';
        $value = $company && $devis->company_siren
            ? $devis->company_siren
            : $devis->client_email;

        $list = $this->request('get', $this->apiUrl('/v2/clients'), $connection, [], $token, [
            'filter[' . $filter . ']' => $value,
        ]);
        $existing = collect($list->json('clients', []))->first(function (array $client) use ($devis, $company) {
            if ($company) {
                return preg_replace('/\D+/', '', (string) ($client['tax_identification_number'] ?? ''))
                    === preg_replace('/\D+/', '', (string) $devis->company_siren);
            }

            return mb_strtolower((string) ($client['email'] ?? '')) === mb_strtolower($devis->client_email)
                && mb_strtolower(trim((string) ($client['name'] ?? ''))) === mb_strtolower(trim($devis->client_name));
        });

        if ($existing && !empty($existing['id'])) {
            return (string) $existing['id'];
        }

        $address = $this->parseFrenchAddress(
            (string) $devis->client_address,
            $devis->client_postal_code,
            $devis->client_city
        );
        $payload = [
            'kind' => $company ? 'company' : 'individual',
            'email' => $devis->client_email,
            'billing_address' => $address,
            'country_code' => 'FR',
            'currency' => 'EUR',
            'locale' => 'fr',
        ];

        if ($company) {
            if (!$devis->company_siren) {
                throw new RuntimeException('Le SIREN du client professionnel est requis pour créer sa fiche Qonto.');
            }
            $payload['name'] = $devis->company_name ?: $devis->client_name;
            $payload['tax_identification_number'] = $devis->company_siren;
            if ($devis->company_vat_number) {
                $payload['vat_number'] = $devis->company_vat_number;
            }
            $payload['e_invoicing_address'] = $devis->company_siren;
        } else {
            $parts = preg_split('/\s+/u', trim($devis->client_name), 2) ?: [];
            if (count($parts) < 2 || !$parts[0] || !$parts[1]) {
                throw new RuntimeException('Le nom et le prénom du client doivent être séparables pour créer sa fiche Qonto.');
            }
            $payload['first_name'] = $parts[0];
            $payload['last_name'] = $parts[1];
            $payload['name'] = trim($devis->client_name);
        }

        $created = $this->request('post', $this->apiUrl('/v2/clients'), $connection, $payload, $token);
        $clientId = $created->json('client.id');
        if (!$clientId) {
            throw new RuntimeException('Qonto n’a pas retourné l’identifiant du client créé.');
        }

        return (string) $clientId;
    }

    private function isClientReachableForEInvoicing(?string $clientId, ?QontoConnection $connection, ?string $token): bool
    {
        if (!$clientId) {
            return false;
        }

        try {
            $response = $this->request(
                'get',
                $this->apiUrl('/v2/clients/' . rawurlencode($clientId)),
                $connection,
                [],
                $token
            );

            return $response->json('client.e_invoicing_reachable') === true;
        } catch (Throwable $exception) {
            // If reachability cannot be confirmed, keep invoice delivery working
            // through email instead of failing payment processing.
            Log::warning('Impossible de vérifier l’éligibilité e-facture du client Qonto : ' . $exception->getMessage());

            return false;
        }
    }

    private function parseFrenchAddress(string $address, ?string $postalCode = null, ?string $city = null): array
    {
        $postalCode = trim((string) $postalCode);
        $city = trim((string) $city);

        if ($postalCode !== '' && $city !== '') {
            $street = trim($address, " \t\n\r\0\x0B,;");
            if ($street === '') {
                throw new RuntimeException('L’adresse du client doit inclure le numéro et le nom de la voie pour Qonto.');
            }

            return [
                'street_address' => mb_substr($street, 0, 255),
                'city' => mb_substr($city, 0, 100),
                'zip_code' => mb_substr($postalCode, 0, 10),
                'country_code' => 'FR',
            ];
        }

        if (!preg_match('/\b(?<zip>\d{5})\s+(?<city>[^,;\r\n]+)/u', $address, $match, PREG_OFFSET_CAPTURE)) {
            throw new RuntimeException('L’adresse du client doit contenir un code postal et une ville (ex. 06400 Cannes) pour Qonto.');
        }

        $street = trim(substr($address, 0, $match[0][1]), " \t\n\r\0\x0B,;");
        $after = trim(substr($address, $match[0][1] + strlen($match[0][0])), " \t\n\r\0\x0B,;");
        if ($after !== '') {
            $street = trim($street . ' ' . $after);
        }
        if ($street === '') {
            throw new RuntimeException('L’adresse du client doit inclure le numéro et le nom de la voie pour Qonto.');
        }

        return [
            'street_address' => mb_substr($street, 0, 255),
            'city' => mb_substr(trim($match['city'][0]), 0, 100),
            'zip_code' => $match['zip'][0],
            'country_code' => 'FR',
        ];
    }

    private function invoicePayload(Facture $facture, Devis $devis, string $clientId): array
    {
        $today = optional($facture->date_facture)->toDateString() ?: now()->toDateString();
        $amount = number_format((float) $facture->montant_ttc, 2, '.', '');
        $lines = $this->invoiceLines($facture, $devis);
        $exemption = 'TVA non applicable, article 293 B du CGI.';

        foreach ($lines as &$line) {
            $line['vat_rate'] = '0';
        }
        unset($line);

        return [
            'client_id' => $clientId,
            'issue_date' => $today,
            'due_date' => $today,
            'status' => 'draft',
            'number' => $facture->numero,
            'currency' => 'EUR',
            'payment_methods' => ['iban' => config('services.qonto.invoice_iban')],
            'terms_and_conditions' => $exemption . ' Paiement reçu par carte via Stripe le ' . $today . '.',
            'footer' => 'Référence devis DEV-' . $devis->id . '.',
            'items' => $lines ?: [[
                'title' => 'Prestation Infortom',
                'description' => 'Devis DEV-' . $devis->id,
                'quantity' => '1',
                'unit' => 'unit',
                'unit_price' => ['value' => $amount, 'currency' => 'EUR'],
            ]],
        ];
    }

    private function invoiceLines(Facture $facture, Devis $devis): array
    {
        if ($facture->type === 'acompte') {
            return [$this->line('Acompte devis DEV-' . $devis->id, $facture->montant_ttc, 'Acompte reçu via Stripe pour le devis DEV-' . $devis->id . '.')];
        }

        if ($facture->type === 'solde') {
            return [$this->line('Solde devis DEV-' . $devis->id, $facture->montant_ttc, 'Solde après acompte de 100 € déjà facturé séparément, devis DEV-' . $devis->id . '.')];
        }

        $prices = [
            'depannage' => ['Dépannage informatique', 60],
            'site_internet' => ['Création de site internet', 200],
            'campagne_pub' => ['Campagne publicitaire', 100],
            'nom_de_domaine' => ['Nom de domaine', 6],
        ];
        $lines = [];
        foreach ((array) $devis->items as $item) {
            if (is_string($item) && str_starts_with($item, 'custom:')) {
                $raw = substr($item, 7);
                $separator = strrpos($raw, ':');
                if ($separator !== false && is_numeric(substr($raw, $separator + 1))) {
                    $title = trim(substr($raw, 0, $separator)) ?: 'Prestation personnalisée';
                    $lines[] = $this->line($title, (float) substr($raw, $separator + 1));
                }
                continue;
            }

            if (isset($prices[$item])) {
                $lines[] = $this->line($prices[$item][0], $prices[$item][1]);
            }
        }

        $sum = array_sum(array_map(fn (array $line) => (float) $line['unit_price']['value'], $lines));
        if (!$lines || abs($sum - (float) $facture->montant_ttc) > 0.01) {
            $summary = implode(', ', array_map(
                fn ($item) => is_string($item) ? str_replace('_', ' ', $item) : '',
                (array) $devis->items
            ));
            return [$this->line(
                'Prestations devis DEV-' . $devis->id,
                $facture->montant_ttc,
                mb_substr($summary, 0, 1000)
            )];
        }

        return $lines;
    }

    private function line(string $title, float|int|string $amount, string $description = ''): array
    {
        return [
            'title' => mb_substr($title, 0, 38),
            'description' => mb_substr($description, 0, 1000),
            'quantity' => '1',
            'unit' => 'unit',
            'unit_price' => [
                'value' => number_format((float) $amount, 2, '.', ''),
                'currency' => 'EUR',
            ],
        ];
    }

    private function reconcileUnknownCreation(Facture $facture): void
    {
        try {
            $connection = QontoConnection::query()->find(1);
            if (!$this->hasApiKey() && !$connection) {
                throw new RuntimeException('Qonto n’est pas encore connecté depuis l’administration.');
            }
            $token = $this->hasApiKey() ? null : $this->accessToken($connection);
            $query = [
                'filter[created_at_from]' => ($facture->qonto_attempted_at ?? now()->subHour())->copy()->subMinutes(2)->toIso8601String(),
                'sort_by' => 'created_at:desc',
                'per_page' => 100,
                'page' => 1,
            ];

            do {
                $response = $this->request('get', $this->apiUrl('/v2/client_invoices'), $connection, [], $token, $query);
                $match = collect($response->json('client_invoices', []))->first(function (array $invoice) use ($facture) {
                    return ($invoice['number'] ?? null) === $facture->numero
                        && (int) ($invoice['total_amount_cents'] ?? -1) === (int) round($facture->montant_ttc * 100);
                });

                if ($match && !empty($match['id'])) {
                    $facture->update([
                        'qonto_invoice_id' => $match['id'],
                        'qonto_invoice_url' => $match['invoice_url'] ?? null,
                        'qonto_status' => 'created',
                        'qonto_last_error' => null,
                    ]);
                    return;
                }

                $query['page']++;
                $nextPage = data_get($response->json(), 'meta.next_page');
            } while ($nextPage && $query['page'] <= 10);

            $facture->update([
                'qonto_status' => 'unknown',
                'qonto_last_error' => 'Qonto n’a pas confirmé le résultat de la création. Vérifie son tableau de factures avant de forcer une nouvelle tentative.',
            ]);
        } catch (Throwable $exception) {
            Log::warning('Impossible de réconcilier la facture Qonto #' . $facture->id . ' : ' . $exception->getMessage());
        }
    }

    private function request(
        string $method,
        string $url,
        ?QontoConnection $connection,
        array $payload = [],
        ?string $token = null,
        array $query = []
    ): Response {
        if ($this->hasApiKey()) {
            $response = $this->sendRequest($method, $url, $this->apiKeyValue(), $payload, $query, true);
            $response->throw();
            return $response;
        }

        if (!$connection) {
            throw new RuntimeException('Identifiants Qonto manquants.');
        }
        $token ??= $this->accessToken($connection);
        $response = $this->sendRequest($method, $url, $token, $payload, $query);
        if ($response->status() === 401) {
            $token = $this->accessToken($connection, true);
            $response = $this->sendRequest($method, $url, $token, $payload, $query);
        }
        $response->throw();
        return $response;
    }

    private function sendRequest(string $method, string $url, string $token, array $payload, array $query, bool $isApiKey = false): Response
    {
        $request = Http::timeout(20);
        $request = $isApiKey
            ? $request->withHeader('Authorization', $token)
            : $request->withToken($token);
        if (config('services.qonto.staging_token')) {
            $request = $request->withHeader('X-Qonto-Staging-Token', config('services.qonto.staging_token'));
        }

        return match (strtolower($method)) {
            'get' => $request->get($url, $query),
            'post' => $request->post($url, $payload),
            default => throw new RuntimeException('Méthode API Qonto non prise en charge.'),
        };
    }

    private function apiUrl(string $path): string
    {
        return rtrim(config('services.qonto.api_base_url'), '/') . $path;
    }

    private function hasApiKey(): bool
    {
        return filled(config('services.qonto.api_login')) && filled(config('services.qonto.api_secret'));
    }

    private function apiKeyValue(): string
    {
        return config('services.qonto.api_login') . ':' . config('services.qonto.api_secret');
    }

    private function accessToken(QontoConnection $connection, bool $forceRefresh = false): string
    {
        if (!$forceRefresh && $connection->expires_at && $connection->expires_at->gt(now()->addMinute())) {
            return $connection->access_token;
        }
        if (!$connection->refresh_token) {
            throw new RuntimeException('La connexion Qonto n’a pas de jeton de renouvellement. Reconnecte Qonto depuis l’administration.');
        }

        $response = Http::asForm()->timeout(15)->post(
            rtrim(config('services.qonto.oauth_base_url'), '/') . '/oauth2/token',
            [
                'client_id' => config('services.qonto.client_id'),
                'client_secret' => config('services.qonto.client_secret'),
                'grant_type' => 'refresh_token',
                'refresh_token' => $connection->refresh_token,
            ]
        );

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
}
