@extends('layouts.admin')

@section('title', 'Liste des utilisateurs')

@section('content')
<div class="container">

    <h2 class="mb-3">Comptes utilisateurs</h2>

    <div class="table-responsive">
        <table class="table table-bordered bg-white shadow-sm align-middle" style="min-width: 700px;">
            <thead class="table-dark">
                <tr>
                    <th>Nom</th>
                    <th>Email</th>
                    <th>Coordonnées</th>
                    <th>Créé le</th>
                    <th>Actions</th>
                </tr>
            </thead>

            <tbody>
                @foreach($users as $user)
                    <tr>
                        <td>{{ $user->name ?? '—' }}</td>
                        <td style="word-break: break-word;">{{ $user->email }}</td>

                        <td>
                            @if($user->coordonnee)
                                <small>
                                    <strong>Téléphone :</strong> {{ $user->coordonnee->telephone ?? '—' }}<br>
                                    <strong>Rue :</strong> {{ $user->coordonnee->rue ?? '—' }}<br>
                                    <strong>Code postal :</strong> {{ $user->coordonnee->code_postal ?? '—' }}<br>
                                    <strong>Ville :</strong> {{ $user->coordonnee->ville ?? '—' }}
                                </small>
                            @else
                                —
                            @endif
                        </td>

                        <td>{{ $user->created_at->format('d/m/Y') }}</td>

                        <td>
                            <a href="{{ route('admin.user.show', $user->id) }}" class="btn btn-info btn-sm">
                                Voir
                            </a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <h2 class="mt-5 mb-3">Contacts reçus depuis le formulaire</h2>

    @if($contacts->isEmpty())
        <p>Aucune demande de contact pour le moment.</p>
    @else
        <div class="table-responsive">
            <table class="table table-bordered bg-white shadow-sm align-middle" style="min-width: 800px;">
                <thead class="table-dark">
                    <tr>
                        <th>Nom</th>
                        <th>Email</th>
                        <th>Téléphone</th>
                        <th>Adresse</th>
                        <th>Entreprise</th>
                        <th>Reçu le</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($contacts as $contact)
                        <tr>
                            <td>{{ $contact->name }}</td>
                            <td style="word-break: break-word;">{{ $contact->email }}</td>
                            <td>{{ $contact->phone ?: '—' }}</td>
                            <td style="white-space: pre-line;">{{ $contact->client_address ?: '—' }}</td>
                            <td>
                                @if($contact->is_company)
                                    {{ $contact->company_name ?: '—' }}<br>
                                    <small>SIREN : {{ $contact->company_siren ?: '—' }}</small>
                                    @if($contact->company_vat_number)
                                        <br><small>TVA : {{ $contact->company_vat_number }}</small>
                                    @endif
                                @else
                                    Particulier
                                @endif
                            </td>
                            <td>{{ $contact->created_at?->format('d/m/Y H:i') ?: '—' }}</td>
                            <td>
                                <a href="{{ route('admin.messages.show', $contact->id) }}" class="btn btn-info btn-sm">
                                    Voir
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <a href="{{ route('admin.messages.index') }}" class="btn btn-outline-primary btn-sm">
            Ouvrir les messages et répondre
        </a>
    @endif

</div>
@endsection
