<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Devis;

class UserDashboardController extends Controller
{
    public function index()
    {
        $user = auth()->user();

        Devis::whereNull('user_id')
            ->where('client_email', $user->email)
            ->update([
                'user_id' => $user->id
            ]);

        return view('user.dashboard');
    }
}