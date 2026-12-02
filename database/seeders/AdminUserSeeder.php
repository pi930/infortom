<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('services.admin.email');

        if (!$email) {
            throw new \RuntimeException('ADMIN_EMAIL doit être configuré.');
        }
        $phone = config('services.admin.phone');

if (!$phone) {
    throw new \RuntimeException('ADMIN_PHONE doit être configuré.');
}



        // Si le compte existe déjà, ne touche ni à son mot de passe ni à son rôle.
        if (User::where('email', $email)->exists()) {
            return;
        }

        $password = config('services.admin.initial_password');

        if (!$password) {
            throw new \RuntimeException(
                'ADMIN_INITIAL_PASSWORD est requis pour créer le compte admin.'
            );
        }

        User::firstOrCreate(
            ['email' => $email],
            [
                'name' => 'Administrateur',
                'password' => Hash::make($password),
                'role' => 'admin',
'phone' => $phone,
            ]
        );
    }
}

