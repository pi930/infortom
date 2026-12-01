@extends('layouts.admin')

@section('title', 'Liste des devis')

@section('content')
<div class="container">

    <h2 class="mb-4">Liste des devis</h2>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    @if($devis->isEmpty())
        <p>Aucun devis pour le moment.</p>
    @else
        <div class="table-responsive">
        <table class="table table-bordered bg-white shadow-sm align-middle">
            <thead class="table-dark">
                <tr>
                    <th>ID</th>
                    <th>Client</th>
                    <th>Email</th>
                    <th>Total</th>
                    <th>Statut</th>
                    <th>Paiement</th>
                    <th>Actions</th>
                </tr>
            </thead>

            <tbody>
                @foreach($devis as $d)
                <tr>
                    <td>#{{ $d->id }}</td>
                    <td>{{ $d->client_name }}</td>
                    <td>{{ $d->client_email }}</td>
                    <td><strong>{{ $d->total_ttc }} €</strong></td>

                    <td>
                        @if($d->statut === 'payé')
                            <span class="badge bg-success">Payé</span>
                        @elseif($d->statut === 'acompte_payé')
                            <span class="badge bg-info">Acompte payé</span>
                        @else
                            <span class="badge bg-warning text-dark">En attente</span>
                        @endif
                    </td>

                    <td>
                        @if($d->paiement_type === 'total')
                            <span class="badge bg-success">Total payé</span>
                        @elseif($d->paiement_type === 'acompte')
                            <span class="badge bg-info">Acompte payé</span>
                        @elseif($d->paiement_type === 'reste')
                            <span class="badge bg-primary">Reste payé</span>
                        @else
                            <span class="badge bg-secondary">Aucun paiement</span>
                        @endif
                    </td>

                    <td>
                        <a href="{{ route('admin.devis.show', $d->id) }}" class="btn btn-sm btn-primary mb-1">
                            Voir
                        </a>

                        @if(!$d->acompte_possible && $d->paiement_type === null)
                            <form action="{{ route('admin.devis.sendEmail', $d->id) }}" method="POST" class="mb-1">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-secondary">
                                    {{ $d->email_sent ? 'Renvoyer' : 'Envoyer' }} le lien de paiement ({{ $d->total_ttc }} €)
                                </button>
                            </form>
                        @endif

                        @if($d->acompte_possible && $d->paiement_type === null)
                            <span class="badge bg-warning text-dark">Acompte en attente</span>
                            <form action="{{ route('admin.devis.sendEmail', $d->id) }}" method="POST" class="mb-1">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-secondary">
                                    Renvoyer le lien d'acompte ({{ $d->acompte }} €)
                                </button>
                            </form>
                        @endif

                        @if($d->paiement_type === 'acompte')
                            <form action="{{ route('admin.devis.sendReste', $d->id) }}" method="POST" class="mb-1">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-info">
                                    {{ $d->reste_email_sent ? 'Renvoyer' : 'Envoyer' }} le reste par mail ({{ $d->reste_a_payer }} €)
                                </button>
                            </form>
                        @endif

                        @if(in_array($d->paiement_type, ['total', 'reste']))
                            <span class="badge bg-success">Soldé</span>
                        @endif

                        @if($d->email_sent)
                            <span class="badge bg-success">Email envoyé</span>
                        @else
                            <span class="badge bg-danger">Email non envoyé</span>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        </div>
    @endif

</div>
@endsection
