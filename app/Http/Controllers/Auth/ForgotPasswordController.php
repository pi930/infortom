<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

class ForgotPasswordController extends Controller
{
    // Affiche la page pour entrer l'email
    public function showLinkRequestForm()
    {
        return view('auth.passwords.email');
    }

    // Envoie l'email de réinitialisation
    public function sendResetLinkEmail(Request $request)
    {
        $request->validate([
            'email' => 'required|email'
        ]);

        // Envoi du lien
        $status = Password::sendResetLink(
            $request->only('email')
        );

        // Keep the public response identical for known, unknown and throttled addresses.
        return back()->with('status', 'Si un compte correspond à cette adresse, un lien de réinitialisation sera envoyé.');
    }
}
