<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\QueryException;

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
        'email'        => 'required|email',
        'password'     => 'required|min:6|confirmed',
        'phone'        => 'nullable|string',
        'address'      => 'nullable|string',
        'city'         => 'nullable|string',
        'postal_code'  => 'nullable|string',
    ]);

    $email = mb_strtolower(trim($request->input('email')));
    $genericStatus = 'Si cette adresse peut être utilisée, un message de confirmation sera envoyé.';
    if (User::whereRaw('LOWER(email) = ?', [$email])->exists()) {
        return redirect()->route('register')->with('status', $genericStatus);
    }

    // ✔ Création unique de l'utilisateur
    try {
        $user = User::create([
            'name'        => $request->name,
            'email'       => $email,
            'password'    => Hash::make($request->password),
            'phone'       => $request->phone,
            'address'     => $request->address,
            'city'        => $request->city,
            'postal_code' => $request->postal_code,
        ]);
    } catch (QueryException $e) {
        // A concurrent request may win the unique-email insert after the lookup above.
        if (User::whereRaw('LOWER(email) = ?', [$email])->exists()) {
            return redirect()->route('register')->with('status', $genericStatus);
        }
        throw $e;
    }
    // Keep privileges out of mass assignment; public registrations are always users.
    $user->role = 'user';
    $user->save();
    event(new Registered($user));


    // ✔ Création automatique des coordonnées
    $user->coordonnee()->create([
        'nom'         => $request->name,
        'rue'         => $request->address,
        'code_postal' => $request->postal_code,
        'ville'       => $request->city,
        'telephone'   => $request->phone,
    ]);

   return redirect()->route('register')->with('status', $genericStatus);
}



}

