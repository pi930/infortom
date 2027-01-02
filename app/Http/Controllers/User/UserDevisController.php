<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Devis;
use Illuminate\Support\Facades\Storage;


class UserDevisController extends Controller
{
    public function show(Devis $devis)
{
    abort_if($devis->user_id !== auth()->id(), 403);

    $contratVisible = $devis->contrat_signe;

    // 🔥 Récupération du contrat depuis la base
    $contrat = $devis->contrat;

    $factures = $devis->factures()->get();
    return view('user.devis.show', compact('devis', 'contratVisible', 'contrat', 'factures'));
}
public function index()
{
    $devis = auth()->user()->devis()->orderBy('created_at', 'desc')->get();

    return view('user.devis.index', compact('devis'));
}
public function download($id)
{
    $devis = Devis::findOrFail($id);
    abort_if($devis->user_id !== auth()->id(), 403);

    return response($devis->contrat)
        ->header('Content-Type', 'text/plain')
        ->header('Content-Disposition', 'attachment; filename="contrat_devis_'.$id.'.txt"');
}




public function downloadSigned($id)
{
    $devis = Devis::findOrFail($id);

    abort_if($devis->user_id !== auth()->id(), 403);

    return response()->download(
        storage_path('app/public/' . $devis->contrat_pdf)
    );
}
public function uploadBoth(Request $request, $id)
{
    $devis = Devis::findOrFail($id);
    abort_if($devis->user_id !== auth()->id(), 403);

    $validated = $request->validate([
        'contrat_pdf_both' => ['required', 'file', 'mimes:pdf', 'max:10240'],
    ]);

    $file = $validated['contrat_pdf_both'];
    $path = $file->storeAs('contrats_signes_both', 'devis_' . $devis->id . '.pdf', 'public');
    if (!$path) {
        return back()->with('error', 'Le fichier n’a pas pu être enregistré.');
    }

    $previousPath = $devis->contrat_pdf_both;
    $devis->contrat_pdf_both = $path;
    $devis->save();
    if ($previousPath && $previousPath !== $path) {
        Storage::disk('public')->delete($previousPath);
    }

    return back()->with('success', 'Contrat signé des deux parties importé.');
}
public function downloadBoth($id)
{
    $devis = Devis::findOrFail($id);
    abort_if($devis->user_id !== auth()->id(), 403);

    return response()->download(
        storage_path('app/public/' . $devis->contrat_pdf_both)
    );
}




}


