@extends('layouts.admin')

@section('title', 'Détail du contact')

@section('content')
<div class="container">
    <h2 class="mb-4">Demande de contact #{{ $message->id }}</h2>

    <div class="bg-white p-3 mb-3 shadow-sm rounded">
        <h4>Coordonnées</h4>
        <p class="mb-1"><strong>Nom :</strong> {{ $message->name }}</p>
        <p class="mb-1"><strong>Email :</strong> {{ $message->email }}</p>
        <p class="mb-1"><strong>Téléphone :</strong> {{ $message->phone ?: 'Non renseigné' }}</p>
        <p class="mb-1"><strong>Adresse :</strong> {{ $message->client_address ?: 'Non renseignée' }}</p>
        <p class="mb-1"><strong>Code postal :</strong> {{ $message->client_postal_code ?: 'Non renseigné' }}</p>
        <p class="mb-1"><strong>Ville :</strong> {{ $message->client_city ?: 'Non renseignée' }}</p>

        @if($message->is_company)
            <p class="mb-1"><strong>Entreprise :</strong> {{ $message->company_name ?: 'Non renseignée' }}</p>
            <p class="mb-1"><strong>SIREN :</strong> {{ $message->company_siren ?: 'Non renseigné' }}</p>
            <p class="mb-0"><strong>TVA intracommunautaire :</strong> {{ $message->company_vat_number ?: 'Non renseigné' }}</p>
        @endif
    </div>

    <div class="bg-white p-3 mb-3 shadow-sm rounded">
        <h4>{{ $message->subject }}</h4>
        <p class="mb-2" style="white-space: pre-line; word-break: break-word;">{{ $message->message }}</p>
        <small class="text-muted">Reçu le {{ $message->created_at?->format('d/m/Y à H:i') ?: '—' }}</small>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('admin.messages.repondre', $message->id) }}" class="btn btn-primary">Répondre</a>
        <a href="{{ route('admin.users.index') }}" class="btn btn-secondary">Retour aux utilisateurs</a>
    </div>
</div>
@endsection
