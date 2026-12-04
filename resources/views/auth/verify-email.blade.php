@extends('layouts.app')

@section('title', 'Vérification de votre e-mail - Infortom')

@section('content')

<style>
.verify-container {
    max-width: 800px;
    margin: 50px auto;
    padding: 40px;
    background: #fff;
    border-radius: 12px;
    box-shadow: 0 4px 20px rgba(0,0,0,.08);
}

.verify-badge {
    display: inline-block;
    background: #1e3a8a;
    color: white;
    padding: 8px 16px;
    border-radius: 999px;
    font-size: 13px;
    font-weight: 700;
    margin-bottom: 20px;
}

.verify-title {
    color: #1e3a8a;
    font-size: 32px;
    font-weight: 800;
    margin-bottom: 20px;
}

.verify-text {
    color: #374151;
    font-size: 16px;
    line-height: 1.7;
    margin-bottom: 20px;
}

.verify-box {
    background: #f8fafc;
    border-left: 5px solid #2563eb;
    padding: 20px;
    border-radius: 8px;
    margin: 25px 0;
}

.verify-button {
    background: #1e3a8a;
    color: white;
    border: none;
    padding: 14px 24px;
    border-radius: 8px;
    font-size: 16px;
    font-weight: 700;
    cursor: pointer;
}

.verify-button:hover {
    background: #2563eb;
}

@media (max-width:768px) {

    .verify-container {
        margin: 20px;
        padding: 25px;
    }

    .verify-title {
        font-size: 26px;
    }
}
</style>

<div class="verify-container">

    <span class="verify-badge">
        🔐 Sécurité du compte
    </span>

    <h1 class="verify-title">
        Vérifiez votre adresse e-mail
    </h1>

    <p class="verify-text">
        Votre compte Infortom a bien été créé.
    </p>

    <div class="verify-box">
        ✅ Un e-mail de confirmation vient d'être envoyé à votre adresse.<br>
        ✅ Cliquez sur le lien contenu dans ce message pour activer votre compte.<br>
        ✅ Une fois l'adresse validée, vos devis et documents seront automatiquement associés à votre espace client.
    </div>

    <p class="verify-text">
        Si vous n'avez rien reçu après quelques minutes, vérifiez votre dossier spam ou demandez un nouvel envoi.
    </p>

    <form method="POST" action="{{ route('verification.send') }}">
        @csrf

        <button type="submit" class="verify-button">
            Renvoyer l'e-mail de vérification
        </button>
    </form>

</div>

@endsection
