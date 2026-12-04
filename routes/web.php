<?php

use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminDevisController;
use App\Http\Controllers\Admin\AdminFactureController;
use App\Http\Controllers\Admin\AdminMessageController;
use App\Http\Controllers\Admin\AdminPaiementController;
use App\Http\Controllers\Admin\AdminServiceConfigController;
use App\Http\Controllers\Admin\AdminUserController;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use App\Http\Controllers\Admin\QontoConnectionController;
use App\Http\Controllers\Admin\QontoInvoiceController;
use App\Http\Controllers\Admin\RendezVousController as AdminRendezVousController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\DevisController;
use App\Http\Controllers\PaiementController;
use App\Http\Controllers\Public\ContactController;
use App\Http\Controllers\Public\HomeController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\User\UserDashboardController;
use App\Http\Controllers\User\UserDevisController;
use App\Http\Controllers\User\UserMessageController;
use App\Http\Controllers\User\UserRendezVousController;
use Illuminate\Support\Facades\Route;

// Pages publiques
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/services', [HomeController::class, 'services'])->name('services');
Route::view('/tarifs', 'public.tarifs')->name('tarifs');
Route::view('/realisations', 'public.realisations')->name('realisations');
Route::get('/contact', [ContactController::class, 'index'])->name('contact');
Route::post('/contact/send', [ContactController::class, 'send'])
    ->middleware('throttle:5,1')
    ->name('contact.send');
Route::view('/a-propos', 'apropos')->name('apropos');
Route::view('/confidentialite', 'confidentialite')->name('confidentialite');
Route::view('/mentions-legales', 'mentions-legales')->name('mentions-legales');
Route::get('/email/verify', function () {
    return view('auth.verify-email');
})->middleware('auth')->name('verification.notice');
Route::get('/email/verify/{id}/{hash}', function (EmailVerificationRequest $request) {

    $request->fulfill();

    $user = $request->user();

    \App\Models\Devis::whereNull('user_id')
        ->where('client_email', $user->email)
        ->update([
            'user_id' => $user->id
        ]);

    return redirect('/dashboard')
        ->with('success', 'Adresse e-mail vérifiée.');
})
->middleware(['auth', 'signed'])
->name('verification.verify');

Route::post('/email/verification-notification', function (Request $request) {
    $request->user()->sendEmailVerificationNotification();

    return back()->with('message', 'Lien de vérification envoyé.');
})->middleware(['auth', 'throttle:6,1'])->name('verification.send');
// Authentificatio
    Route::post('/devis/accepter', [DevisController::class, 'accepter'])
        ->name('devis.accepter');
// Authentification
Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('/login', [LoginController::class, 'login'])
    ->middleware('throttle:5,1');
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
Route::get('/register', [RegisterController::class, 'showRegisterForm'])
    ->middleware('guest')
    ->name('register');
Route::post('/register', [RegisterController::class, 'register'])
    ->middleware('guest');
Route::get('/password/forgot', [ForgotPasswordController::class, 'showLinkRequestForm'])
    ->name('password.request');
Route::post('/password/email', [ForgotPasswordController::class, 'sendResetLinkEmail'])
    ->name('password.email');
Route::get('/password/reset/{token}', [ResetPasswordController::class, 'showResetForm'])
    ->name('password.reset');
Route::post('/password/reset', [ResetPasswordController::class, 'reset'])
    ->name('password.update');

// Cette confirmation est protégée par une URL signée envoyée par e-mail.
Route::get('/admin/rendezvous/confirm/{id}', [AdminRendezVousController::class, 'confirm'])
    ->name('admin.rendezvous.confirm')
    ->middleware('signed');

// Administration : toutes les routes nécessitent une session administrateur.
Route::prefix('admin')->middleware(['auth', 'isadmin'])->group(function () {
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])
        ->name('admin.dashboard');

    Route::get('/rendezvous', [AdminRendezVousController::class, 'index'])
        ->name('admin.rendezvous.index');
    Route::post('/rendezvous/store', [AdminRendezVousController::class, 'store'])
        ->name('admin.rendezvous.store');
    Route::delete('/rendezvous/{id}', [AdminRendezVousController::class, 'destroy'])
        ->name('admin.rendezvous.destroy');

    Route::get('/devis', [AdminDevisController::class, 'index'])
        ->name('admin.devis.index');
    Route::get('/devis/create', [AdminDevisController::class, 'create'])
        ->name('admin.devis.create');
    Route::post('/devis/store', [AdminDevisController::class, 'store'])
        ->name('admin.devis.store');
    Route::post('/devis/send-email/{devis}', [AdminDevisController::class, 'sendEmail'])
        ->name('admin.devis.sendEmail');
    Route::post('/devis/send-reste/{devis}', [AdminDevisController::class, 'sendResteEmail'])
        ->name('admin.devis.sendReste');
    Route::get('/devis/{devis}', [AdminDevisController::class, 'show'])
        ->name('admin.devis.show');
    Route::delete('/devis/{id}', [AdminDevisController::class, 'destroy'])
        ->name('admin.devis.delete');
    Route::get('/devis/{id}/download', [AdminDevisController::class, 'download'])
        ->name('admin.devis.download');
    Route::get('/devis/{id}/download-signed', [AdminDevisController::class, 'downloadSigned'])
        ->name('admin.devis.downloadSigned');
    Route::get('/devis/{id}/download-both', [AdminDevisController::class, 'downloadBoth'])
        ->name('admin.devis.downloadBoth');
    Route::post('/devis/{id}/upload', [AdminDevisController::class, 'upload'])
        ->name('admin.devis.upload');

    Route::get('/messages', [AdminMessageController::class, 'index'])
        ->name('admin.messages.index');
    Route::get('/messages/{id}/repondre', [AdminMessageController::class, 'repondre'])
        ->name('admin.messages.repondre');
    Route::post('/messages/{id}/repondre', [AdminMessageController::class, 'envoyerReponse'])
        ->name('admin.messages.envoyerReponse');
    Route::delete('/messages/{id}', [AdminMessageController::class, 'destroy'])
        ->name('admin.messages.destroy');
    Route::delete('/messages/{id}/auteur', [AdminMessageController::class, 'destroyAuthor'])
        ->name('admin.messages.destroyAuthor');

    Route::get('/paiements', [AdminPaiementController::class, 'index'])
        ->name('admin.paiements.index');
    Route::post('/factures/{facture}/qonto/import', [QontoInvoiceController::class, 'import'])
        ->name('admin.facture.qonto.import');
    Route::post('/facture/send/{devis}', [AdminFactureController::class, 'send'])
        ->name('admin.facture.send');
    Route::get('/facture/{devis}', [AdminFactureController::class, 'show'])
        ->name('admin.facture.show');
    Route::get('/facture/download/{devis}', [AdminFactureController::class, 'download'])
        ->name('admin.facture.download');

    Route::get('/service-config/{devis}', [AdminServiceConfigController::class, 'form'])
        ->name('admin.service.config.form');
    Route::post('/service-config/{devis}', [AdminServiceConfigController::class, 'store'])
        ->name('admin.service.config.store');

    Route::get('/settings', [AdminUserController::class, 'settings'])
        ->name('admin.users.settings');
    Route::post('/settings/update', [AdminUserController::class, 'updateSettings'])
        ->name('admin.user.settings.update');
    Route::get('/users', [AdminUserController::class, 'index'])
        ->name('admin.users.index');
    Route::get('/users/{user}/show', [AdminUserController::class, 'show'])
        ->name('admin.user.show');

    Route::get('/qonto/connect', [QontoConnectionController::class, 'redirect'])
        ->name('admin.qonto.connect');
    Route::get('/qonto/callback', [QontoConnectionController::class, 'callback'])
        ->name('admin.qonto.callback');
});

// Espace client : les contrôleurs vérifient également la propriété des données.
Route::middleware(['auth', 'verified'])->group(function ()  {
    Route::get('/dashboard', [UserDashboardController::class, 'index'])->name('user.dashboard');
    Route::get('/rendezvous', [UserRendezVousController::class, 'index'])->name('rendezvous.index');
    Route::post('/rendezvous/select', [UserRendezVousController::class, 'select'])->name('rendezvous.select');
    Route::delete('/rendezvous/{id}', [UserRendezVousController::class, 'destroy'])->name('rendezvous.delete');

    Route::get('/messages', [UserMessageController::class, 'index'])->name('messages.index');
    Route::get('/messages/{message}', [UserMessageController::class, 'show'])->name('messages.show');
    Route::post('/messages/{id}/reply', [UserMessageController::class, 'reply'])->name('messages.reply');

    Route::get('/devis', [UserDevisController::class, 'index'])->name('devis.index');
    Route::get('/devis/{devis}', [UserDevisController::class, 'show'])->name('devis.show');
    Route::get('/devis/{id}/download', [UserDevisController::class, 'download'])->name('devis.download');
    Route::get('/user/devis/{id}/download-signed', [UserDevisController::class, 'downloadSigned'])
        ->name('user.devis.downloadSigned');
    Route::post('/user/devis/{id}/upload-both', [UserDevisController::class, 'uploadBoth'])
        ->name('user.devis.uploadBoth');
    Route::get('/user/devis/{id}/download-both', [UserDevisController::class, 'downloadBoth'])
        ->name('user.devis.downloadBoth');
  
 
    Route::post('/devis/accepter', [DevisController::class, 'accepter'])
        ->name('devis.accepter');

// Paiements Stripe : ces liens sont aussi utilisés dans les e-mails envoyés aux clients.
Route::get('/paiement/total/{devis}', [PaiementController::class, 'checkoutTotal'])->name('paiement.total');
Route::get('/paiement/acompte/{devis}', [PaiementController::class, 'checkoutAcompte'])->name('paiement.acompte');
Route::get('/paiement/reste/{devis}', [PaiementController::class, 'checkoutReste'])->name('paiement.reste');
Route::get('/paiement/success', [PaiementController::class, 'success'])->name('paiement.success');
Route::get('/paiement/cancel', [PaiementController::class, 'cancel'])->name('paiement.cancel');

// Conservé pour les notifications Stripe si le webhook est activé dans Stripe.
Route::post('/stripe/webhook', [StripeWebhookController::class, 'handle'])->name('stripe.webhook');
});
