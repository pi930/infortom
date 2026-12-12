@extends('layouts.app')

@section('content')
@php
$labels = [
    'depannage'      => 'Dépannage',
    'site_internet'  => 'Site internet',
    'campagne_pub'   => 'Campagne publicitaire',
    'nom_de_domaine' => 'Nom de domaine',
];

// Prestations (tableau ou JSON selon le cast du modèle)
$items = is_array($devis->items) ? $devis->items : (json_decode($devis->items, true) ?? []);

@endphp

<style>
.devis-show-background {
    background-image: url('{{ asset('images/home-background-new.jpg') }}');
    background-size: cover;
    background-position: center;
    background-repeat: no-repeat;
    padding: 40px 0;
    position: relative;
}

.devis-show-background > .container {
    position: relative;
    z-index: 2;
}

/* Texte du contrat en blanc */
.contract-text { color: white !important; }

/* Liens et boutons en blanc */
.contract-links a { color: white !important; text-decoration: underline !important; }
.contract-links .btn { color: white !important; }

/* Titres en blanc */
.contract-section-title,
.contract-section-title h3,
.contract-section-title p,
.contract-section-title h4 { color: white !important; }
</style>

<div class="devis-show-background">
    <div class="container" style="max-width:800px; margin:auto;">

        <h2 style="text-align:center; font-size:28px; margin-bottom:30px; color:white;">
            Détail du devis #{{ $devis->id }}
        </h2>

        <div style="background:white; padding:25px; border-radius:8px; box-shadow:0 2px 8px rgba(0,0,0,0.1);">

            <p><strong>Services :</strong></p>
            <ul>
                @foreach($items as $item)
                    @if(str_starts_with($item, 'custom:'))
                        @php
                            // Format : custom:Nom:Montant (le montant est après le dernier ":")
                            $raw = substr($item, 7);
                            $pos = strrpos($raw, ':');
                            $customName = $pos !== false ? substr($raw, 0, $pos) : $raw;
                            $customAmount = $pos !== false ? substr($raw, $pos + 1) : 0;
                            $customName = $customName !== '' ? $customName : 'Prestation personnalisée';
                        @endphp
                        <li><strong>{{ $customName }}</strong> — {{ $customAmount }} €</li>
                    @else
                        <li>{{ $labels[$item] ?? ucfirst(str_replace('_', ' ', $item)) }}</li>
                    @endif
                @endforeach
            </ul>

            <p><strong>Total HT :</strong> {{ $devis->total_ht }} €</p>

            @if($devis->tva > 0)
                <p><strong>TVA :</strong> {{ $devis->tva }} €</p>
            @else
                {{-- À supprimer si vous êtes assujetti à la TVA --}}
                <p style="color:#666; font-size:14px;">TVA non applicable, art. 293 B du CGI</p>
            @endif

            <p><strong>Total à payer :</strong> {{ $devis->total_ttc }} €</p>

            {{-- Acompte payé --}}
            @if($devis->paiement_type === 'acompte')
                <p style="color:orange; font-weight:bold;">
                    Acompte payé : {{ $devis->acompte }} €<br>
                    Reste à payer : {{ $devis->reste_a_payer }} €
                </p>
            @endif

            {{-- Boutons de paiement --}}
            @if($devis->statut !== 'payé')

                {{-- Aucun paiement encore reçu : paiement total ou acompte --}}
                @if($devis->paiement_type === null)
                    <a href="{{ route('paiement.total', $devis->id) }}"
                       class="btn btn-primary" style="margin-top:15px; display:inline-block;">
                        Payer le montant total
                    </a>

                    @if($devis->acompte_possible)
                        <a href="{{ route('paiement.acompte', $devis->id) }}"
                           class="btn btn-warning" style="margin-left:10px; margin-top:15px; display:inline-block;">
                            Payer un acompte de {{ $devis->acompte }} €
                        </a>
                    @endif
                @endif

                {{-- Acompte déjà payé : seul le reste peut être payé --}}
                @if($devis->paiement_type === 'acompte')
                    <a href="{{ route('paiement.reste', $devis->id) }}"
                       class="btn btn-success" style="margin-top:15px; display:inline-block;">
                        Payer le reste ({{ $devis->reste_a_payer }} €)
                    </a>
                @endif

            @else
                <p style="color:green; font-weight:bold; margin-top:15px;">Devis entièrement réglé. Merci !</p>
            @endif

            {{-- Les factures officielles sont désormais émises par Qonto. --}}
            @foreach($factures as $facture)
                <p class="mt-3 mb-1"><strong>Facture {{ $facture->numero }}</strong></p>
                @if($facture->qonto_status === 'paid')
                    <p class="text-success">Paiement confirmé et facture synchronisée avec Qonto.</p>
                    @if($facture->qonto_einvoicing_status === 'processing')
                        <p>Transmission électronique en cours via Qonto.</p>
                    @elseif($facture->qonto_einvoicing_status === 'email_sent')
                        <p>La facture a été envoyée par e-mail via Qonto.</p>
                    @endif
                @elseif($facture->qonto_status === 'not_connected')
                    <p>Le paiement est confirmé. La facture Qonto sera émise dès que le compte sera connecté.</p>
                @else
                    <p>Le paiement est confirmé. La facture Qonto est en cours de traitement.</p>
                @endif
            @endforeach

            <p style="margin-top:20px;"><strong>Date :</strong> {{ $devis->created_at->format('d/m/Y H:i') }}</p>

        </div>

        <hr>

        <h3 class="contract-section-title">Contrat généré</h3>

        <pre class="contract-text" style="white-space: pre-wrap; font-size: 15px;">{{ $contrat }}</pre>

        <div class="contract-links contract-section-title">

            <a href="{{ route('user.devis.download', $devis->id) }}"
               class="btn btn-primary" style="margin-top:20px;">
                Télécharger le contrat
            </a>

            @if($contratVisible)
                <hr>

                <h3>Contrat signé</h3>

                <a href="{{ route('user.devis.downloadSigned', $devis->id) }}" class="btn btn-primary">
                    Télécharger le contrat signé
                </a>
            @else
                <hr>
                <p style="font-weight:bold;">
                    Le contrat n'est pas encore signé par l'administrateur.
                </p>
            @endif

            <hr>

            <p style="font-weight:bold;">Signez-le à votre tour :</p>

            <h4>Importer le contrat signé des deux parties</h4>

            <form action="{{ route('user.devis.uploadBoth', $devis->id) }}"
                  method="POST" enctype="multipart/form-data">
                @csrf

                <input type="file" name="contrat_pdf_both" accept="application/pdf" required>

                <button type="submit" class="btn btn-primary" style="margin-top:10px;">
                    Importer le contrat signé des deux parties
                </button>
            </form>

            @if($devis->contrat_pdf_both)
                <a href="{{ route('user.devis.downloadBoth', $devis->id) }}"
                   class="btn btn-success" style="margin-top:15px;">
                    Télécharger le contrat signé des deux parties
                </a>
            @endif

        </div>

    </div>
</div>

<footer style="background:black; color:white; text-align:center; padding:20px; margin-top:50px;">
    <a href="/support" style="color:white; text-decoration:underline;">Contactez le support</a>
</footer>

@endsection
