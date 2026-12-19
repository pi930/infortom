<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Message;
use Illuminate\Http\Request;

class ContactController extends Controller
{
    public function index()
    {
        return view('public.contact');
    }

    public function send(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'subject' => 'required|string|max:255',
            'message' => 'required|string|max:5000',
            'phone' => 'required|string|max:20',
            'client_address' => 'required|string|max:1000',
            'client_postal_code' => 'required|string|max:10',
            'client_city' => 'required|string|max:100',

            'is_company' => 'nullable|boolean',
            'company_name' => 'required_if:is_company,1|string|max:255',
            'company_siren' => 'required_if:is_company,1|digits:9',
            'company_vat_number' => 'nullable|string|max:30',
        ], [
            'name.required' => 'Indiquez votre nom et prénom.',
            'email.required' => 'Indiquez votre adresse e-mail.',
            'email.email' => 'Saisissez une adresse e-mail valide.',
            'subject.required' => 'Indiquez le sujet de votre demande.',
            'message.required' => 'Rédigez votre message.',
            'phone.required' => 'Indiquez votre numéro de téléphone.',
            'client_address.required' => 'Indiquez votre rue et votre numéro.',
            'client_postal_code.required' => 'Indiquez votre code postal.',
            'client_city.required' => 'Indiquez votre ville.',
            'company_name.required_if' => 'Indiquez la raison sociale de votre entreprise.',
            'company_siren.required_if' => 'Indiquez le SIREN de votre entreprise.',
            'company_siren.digits' => 'Le SIREN doit comporter exactement 9 chiffres.',
        ]);

        $isCompany = (bool) ($validated['is_company'] ?? false);

        Message::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'subject' => $validated['subject'],
            'message' => $validated['message'],
            'phone' => $validated['phone'] ?? null,
            'client_address' => $validated['client_address'] ?? null,
            'client_postal_code' => $validated['client_postal_code'] ?? null,
            'client_city' => $validated['client_city'] ?? null,

            'is_company' => $isCompany,
            'company_name' => $isCompany ? $validated['company_name'] : null,
            'company_siren' => $isCompany ? $validated['company_siren'] : null,
            'company_vat_number' => $isCompany
                ? ($validated['company_vat_number'] ?? null)
                : null,
        ]);

        return redirect()
            ->route('contact')
            ->with('success', 'Votre message a été envoyé.');
    }
}
