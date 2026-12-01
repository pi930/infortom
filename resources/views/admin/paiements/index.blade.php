@extends('layouts.admin')

@section('title', 'Tableau de bord des paiements')

@section('content')

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif

<div class="d-flex align-items-center gap-3 mb-3">
    @if($qontoConnected)
        <span class="badge bg-success">Qonto connecté</span>
    @else
        <span class="badge bg-secondary">Qonto non connecté</span>
        <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.qonto.connect') }}">Connecter Qonto</a>
    @endif
</div>

<div class="table-responsive">
    <table class="table table-bordered bg-white shadow-sm align-middle" style="min-width: 750px;">
        <thead class="table-dark">
            <tr>
                <th>Devis</th>
                <th>Client</th>
                <th>Montant</th>
                <th>Type</th>
                <th>Date</th>
                <th>Actions</th>
            </tr>
        </thead>

        <tbody>
            @forelse($paiements as $p)
                <tr>
                    <td>#{{ $p->id }}</td>

                    <td>
                        {{ $p->client_name }}<br>
                        <small class="text-muted">{{ $p->client_email }}</small>
                        <small class="text-muted">{{ $p->client_address ?: 'Adresse non renseignée' }}</small>
                    </td>

                    <td><strong>{{ $p->total_ttc }} €</strong></td>

                    <td>
                        @if($p->paiement_type === 'total')
                            <span class="badge bg-success">Total</span>
                        @elseif($p->paiement_type === 'acompte')
                            <span class="badge bg-warning text-dark">Acompte</span>
                        @elseif($p->paiement_type === 'reste')
                            <span class="badge bg-primary">Reste payé</span>
                        @else
                            <span class="badge bg-secondary">Inconnu</span>
                        @endif
                    </td>

                    <td>{{ $p->paiement_date->format('d/m/Y H:i') }}</td>

                    <td>
                        @php
                            $filename = "facture_{$p->paiement_type}_devis_{$p->id}.pdf";
                        @endphp

                        <div class="d-flex flex-column gap-1">
                            <a href="{{ route('admin.devis.show', $p->id) }}" class="btn btn-sm btn-outline-primary">
                                Voir le devis
                            </a>

                            <a href="{{ route('admin.facture.show', $p->id) }}" class="btn btn-sm btn-outline-success">
                                Voir la facture
                            </a>

                            <a href="{{ route('admin.service.config.form', $p->id) }}" class="btn btn-sm btn-outline-secondary">
                                🛠️ Configurer le service
                            </a>

  <a href="{{ route('admin.facture.download', $p->id) }}" class="btn btn-sm btn-success">
    ⬇️ Télécharger la facture
</a>

                            <form action="{{ route('admin.facture.send', $p->id) }}" method="POST"
                                  onsubmit="return confirm('Envoyer la facture au client ?')">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-outline-secondary">✉️ Envoyer au client</button>
                            </form>

                            @foreach($p->factures as $facture)
                                <div class="border rounded p-2 mt-1">
                                    <small>
                                        {{ $facture->numero }} · Qonto :
                                        @if($facture->qonto_status === 'paid')
                                            <span class="text-success">importée et marquée payée</span>
                                        @elseif($facture->qonto_status === 'payment_sync_failed')
                                            <span class="text-warning">importée, statut payé à synchroniser</span>
                                        @elseif($facture->qonto_status === 'failed')
                                            <span class="text-danger">échec</span>
                                        @elseif($facture->qonto_status === 'unknown')
                                            <span class="text-warning">résultat à vérifier</span>
                                        @elseif($facture->qonto_status === 'sending')
                                            <span class="text-muted">import en cours</span>
                                        @elseif($facture->qonto_status === 'not_connected')
                                            <span class="text-muted">à connecter</span>
                                        @else
                                            <span class="text-muted">en attente</span>
                                        @endif
                                    </small>
                                    @if(!$facture->qonto_invoice_id && in_array($facture->qonto_status, [null, 'not_connected', 'failed'], true))
                                        <form action="{{ route('admin.facture.qonto.import', $facture) }}" method="POST" class="mt-1">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-primary">
                                                {{ $facture->qonto_status === 'failed' ? 'Réessayer l’import dans Qonto' : 'Importer cette facture dans Qonto' }}
                                            </button>
                                        </form>
                                    @elseif($facture->qonto_status === 'unknown')
                                        <form action="{{ route('admin.facture.qonto.import', $facture) }}" method="POST" class="mt-1"
                                              onsubmit="return confirm('Vérifie d’abord dans Qonto que cette facture n’y figure pas. Confirmer et réessayer l’import ?')">
                                            @csrf
                                            <input type="hidden" name="force_unknown" value="1">
                                            <button type="submit" class="btn btn-sm btn-outline-warning">
                                                Vérifier puis réessayer l’import
                                            </button>
                                        </form>
                                    @elseif($facture->qonto_status === 'payment_sync_failed')
                                        <form action="{{ route('admin.facture.qonto.import', $facture) }}" method="POST" class="mt-1">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-warning">
                                                Synchroniser le statut payé
                                            </button>
                                        </form>
                                    @endif
                                    @if($facture->qonto_last_error)
                                        <small class="d-block text-danger">{{ $facture->qonto_last_error }}</small>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="text-center p-4">
                        Aucun paiement enregistré.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

@endsection
