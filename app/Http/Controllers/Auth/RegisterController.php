<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Auth\Events\Registered;

class RegisterController extends Controller
{
    public function showRegisterForm()
    {
        return view('auth.register');
    }

public function register(Request $request)
{
    $request->validate([
        'name'         => 'required|string|max:255',
        'email'        => 'required|email|unique:users,email',
        'password'     => 'required|min:6|confirmed',
        'phone'        => 'nullable|string',
        'address'      => 'nullable|string',
        'city'         => 'nullable|string',
        'postal_code'  => 'nullable|string',
    ]);

    // ✔ Création unique de l'utilisateur
    $user = User::create([
        'name'        => $request->name,
        'email'       => $request->email,
        'password'    => Hash::make($request->password),
        'phone'       => $request->phone,
        'address'     => $request->address,
        'city'        => $request->city,
        'postal_code' => $request->postal_code,
    ]);
    // Keep privileges out of mass assignment; public registrations are always users.
    $user->role = 'user';
    $user->save();
    Auth::login($user);
    $request->session()->regenerate();
    event(new Registered($user));


    // ✔ Création automatique des coordonnées
    $user->coordonnee()->create([
        'nom'         => $request->name,
        'rue'         => $request->address,
        'code_postal' => $request->postal_code,
        'ville'       => $request->city,
        'telephone'   => $request->phone,
    ]);

   return redirect()->route('verification.notice')
    ->with('success', 'Compte créé. Vérifiez votre adresse e-mail.');
}



}

