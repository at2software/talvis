<?php

namespace App\Http\Controllers;

use App\Enums\ConsentMethod;
use App\Models\MarketingConsent;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MarketingConsentController extends Controller {
    public function index(Request $request) {
        $data = $request->validate(['emails' => 'required|string|max:5000']);
        return MarketingConsent::forEmails(explode(',', $data['emails']));
    }
    public function store(Request $request) {
        $data = $request->validate([
            'email'                 => 'required|email|max:255',
            'company_contact_id'    => 'nullable|integer|exists:company_contacts,id',
            'marketing_prospect_id' => 'nullable|integer|exists:marketing_prospects,id',
            'granted_by'            => 'required|string|max:255',
            'granted_at'            => 'required|date|before_or_equal:today',
            'method'                => ['required', Rule::enum(ConsentMethod::class)],
            'notes'                 => 'nullable|string|max:5000',
        ]);
        return MarketingConsent::create([...$data, 'recorded_by_id' => $request->user()->id])->load(['recordedBy:id,name', 'revokedBy:id,name']);
    }
    public function revoke(Request $request, MarketingConsent $marketingConsent) {
        abort_unless($marketingConsent->is_active, 422, 'Consent is already revoked');
        $data = $request->validate(['revoked_at' => 'nullable|date']);
        return $marketingConsent->revoke($request->user(), $data['revoked_at'] ?? null)->load(['recordedBy:id,name', 'revokedBy:id,name']);
    }
}
