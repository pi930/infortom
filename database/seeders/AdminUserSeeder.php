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
    $phone = config('services.admin.phone');
    $resetPassword = (bool) config('services.admin.reset_password', false);

    if (!$email) {
        throw new \RuntimeException('ADMIN_EMAIL doit être configuré.');
    }

    if (!$phone) {
        throw new \RuntimeException('ADMIN_PHONE doit être configuré.');
    }

    $user = User::firstOrNew(['email' => $email]);

    // Un compte existant n'est modifié que si la réinitialisation est activée.
    if ($user->exists && !$resetPassword) {
        return;
    }

    $password = config('services.admin.initial_password');

    if (!$password) {
        throw new \RuntimeException('ADMIN_INITIAL_PASSWORD est requis.');
    }

    $user->name = 'Administrateur';
    $user->phone = $phone;
    $user->role = 'admin';
    $user->password = Hash::make($password);
    $user->save();
}
}