<?php

namespace App\Http\Controllers;

use App\Enums\SuppressionReason;
use App\Enums\SuppressionScope;
use App\Enums\SuppressionTarget;
use App\Models\Company;
use App\Models\CompanyContact;
use App\Models\File;
use App\Models\MarketingConsent;
use App\Models\MarketingSuppression;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MarketingSuppressionController extends Controller {
    private const WITH        = ['company:id,vcard', 'marketingProspect:id,vcard', 'file:id,name,mime', 'createdBy:id,name', 'deactivatedBy:id,name'];
    private const CSV_COLUMNS = [
        'id'                  => 'ID',
        'target'              => 'Ebene',
        'value'               => 'Adresse/Domain',
        'company'             => 'Unternehmen',
        'reason'              => 'Grund',
        'scope'               => 'Geltungsbereich',
        'effective_at'        => 'Datum',
        'expires_at'          => 'Befristet bis',
        'reference'           => 'Aktenzeichen/Fundstelle',
        'created_by'          => 'Erfasst von',
        'status'              => 'Status',
        'deactivated_at'      => 'Aufgehoben am',
        'deactivated_by'      => 'Aufgehoben von',
        'deactivation_reason' => 'Begründung der Aufhebung',
    ];

    public function index(Request $request) {
        return MarketingSuppression::with(self::WITH)
            ->when(! $request->boolean('with_inactive'), fn ($q) => $q->active())
            ->latest('effective_at')
            ->latest('id')
            ->get();
    }
    public function show(MarketingSuppression $marketingSuppression) {
        return $marketingSuppression->load([...self::WITH, 'logs.user:id,name']);
    }
    public function store(Request $request) {
        $data = $this->validated($request);
        abort_if($this->duplicate($data), 409, 'An active suppression for this target already exists');
        return MarketingSuppression::createLogged($data, $request->user())->load(self::WITH);
    }
    public function update(Request $request, MarketingSuppression $marketingSuppression) {
        abort_unless($marketingSuppression->is_active, 422, 'A lifted suppression cannot be changed');
        $this->authorizeChange($request, $marketingSuppression);
        $data = $this->validated($request, $marketingSuppression);
        if (($data['reason'] ?? null) === SuppressionReason::CeaseAndDesist->value) {
            $data['expires_at'] = null;
        }
        return $marketingSuppression->updateLogged($data, $request->user())->load(self::WITH);
    }
    public function deactivate(Request $request, MarketingSuppression $marketingSuppression) {
        abort_unless($marketingSuppression->is_active, 422, 'Suppression is not active');
        $this->authorizeChange($request, $marketingSuppression);
        $data = $request->validate(['reason' => 'required|string|min:3|max:2000']);
        return $marketingSuppression->deactivate($request->user(), $data['reason'])->load(self::WITH);
    }
    public function storeDocument(Request $request, MarketingSuppression $marketingSuppression) {
        $request->validate(['file' => 'required|file|max:10240']);
        $this->authorizeChange($request, $marketingSuppression);
        $parent = $marketingSuppression->marketingProspect ?? $marketingSuppression;
        $upload = $request->file('file');
        $file   = File::create([
            'name' => $upload->getClientOriginalName(),
            'dir'  => $upload->store('media'),
            'mime' => $upload->getMimeType(),
            ...$parent->toPoly(),
        ]);
        return $marketingSuppression->updateLogged(['file_id' => $file->id], $request->user())->load(self::WITH);
    }
    public function check(Request $request) {
        $data    = $request->validate(['address' => 'required|string|max:255']);
        $address = trim($data['address']);
        $email   = MarketingSuppression::normalizeEmail($address);
        $domain  = $email ? MarketingSuppression::domainOf($email) : MarketingSuppression::normalizeDomain($address);
        abort_unless($domain, 422, 'Please enter an e-mail address or a domain');

        $active       = MarketingSuppression::activeEntries();
        $companies    = $email ? $this->companiesWithEmail($email) : collect();
        $suppressions = MarketingSuppression::forAddress($address, $active);
        foreach ($companies as $company) {
            $suppressions = $suppressions->merge(MarketingSuppression::forCompany($company, $active));
        }
        $suppressions = $suppressions->unique('id')->values()->load(self::WITH);
        $consents     = $email ? MarketingConsent::forEmails([$email]) : collect();
        $consent      = $consents->first(fn (MarketingConsent $_) => $_->is_active);
        $isCustomer   = $companies->contains(fn (Company $_) => $_->invoices()->exists());
        $blocksAll    = $suppressions->contains(fn (MarketingSuppression $_) => $_->scope === SuppressionScope::All);

        return [
            'address'      => $email ?? $domain,
            'is_email'     => (bool)$email,
            'suppressions' => $suppressions,
            'consent'      => $consent,
            'consents'     => $consents->values(),
            'is_customer'  => $isCustomer,
            'companies'    => $companies->map(fn (Company $_) => ['id' => $_->id, 'name' => $_->name])->values(),
            'allowed'      => [
                'email' => $email && $suppressions->isEmpty() && ($consent || $isCustomer),
                'other' => ! $blocksAll,
            ],
        ];
    }
    public function status(Request $request) {
        $data = $request->validate([
            'company_ids'           => 'array',
            'company_ids.*'         => 'integer',
            'company_contact_ids'   => 'array',
            'company_contact_ids.*' => 'integer',
        ]);
        $active  = MarketingSuppression::activeEntries();
        $summary = fn ($_) => $_->map(fn (MarketingSuppression $s) => $s->summary())->values();
        return [
            'companies' => Company::whereIn('id', $data['company_ids'] ?? [])->get()
                ->mapWithKeys(fn (Company $_) => [$_->id => $summary(MarketingSuppression::forCompany($_, $active))]),
            'company_contacts' => CompanyContact::with(['contact', 'company'])->whereIn('id', $data['company_contact_ids'] ?? [])->get()
                ->mapWithKeys(fn (CompanyContact $_) => [$_->id => $summary(MarketingSuppression::forCompanyContact($_, $active))]),
        ];
    }
    public function export(Request $request) {
        $rows = MarketingSuppression::with(self::WITH)->latest('effective_at')->get();
        $out  = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array_values(self::CSV_COLUMNS), ';', '"', '');
        foreach ($rows as $_) {
            $row = [
                'id'                  => $_->id,
                'target'              => $_->target->value,
                'value'               => $_->value,
                'company'             => $_->company?->name,
                'reason'              => $_->reason->label(),
                'scope'               => $_->scope->label(),
                'effective_at'        => $_->effective_at?->format('d.m.Y'),
                'expires_at'          => $_->expires_at?->format('d.m.Y'),
                'reference'           => $_->reference,
                'created_by'          => $_->createdBy?->name,
                'status'              => $_->is_active ? 'aktiv' : 'aufgehoben',
                'deactivated_at'      => $_->deactivated_at?->format('d.m.Y'),
                'deactivated_by'      => $_->deactivatedBy?->name,
                'deactivation_reason' => $_->deactivation_reason,
            ];
            fputcsv($out, array_map(fn ($key) => self::csvSafe((string)$row[$key]), array_keys(self::CSV_COLUMNS)), ';', '"', '');
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);
        return response($csv)->withHeaders(File::headers('Werbesperrliste '.today()->format('Y-m-d').'.csv', 'text/csv; charset=UTF-8'));
    }
    private static function csvSafe(string $value): string {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
    private function validated(Request $request, ?MarketingSuppression $existing = null): array {
        $partial = $existing !== null;
        $data    = $request->validate([
            'target'                => [$partial ? 'sometimes' : 'required', Rule::enum(SuppressionTarget::class)],
            'value'                 => 'nullable|string|max:255',
            'company_id'            => ['nullable', 'integer', Rule::exists('companies', 'id')->whereNull('deleted_at')],
            'marketing_prospect_id' => 'nullable|integer|exists:marketing_prospects,id',
            'reason'                => [$partial ? 'sometimes' : 'required', Rule::enum(SuppressionReason::class)],
            'scope'                 => ['sometimes', Rule::enum(SuppressionScope::class)],
            'effective_at'          => [$partial ? 'sometimes' : 'nullable', 'date'],
            'expires_at'            => 'nullable|date',
            'reference'             => 'nullable|string|max:5000',
        ]);
        $target = SuppressionTarget::from($data['target'] ?? $existing->target->value);
        if (array_key_exists('value', $data) || ! $partial) {
            $data['value'] = MarketingSuppression::normalizeValue($target, $data['value'] ?? null);
            abort_if($target !== SuppressionTarget::Company && ! $data['value'], 422, $target === SuppressionTarget::Email ? 'Please enter a valid e-mail address' : 'Please enter a valid domain');
        }
        abort_if($target === SuppressionTarget::Company && ! ($data['company_id'] ?? $existing?->company_id), 422, 'Please select the company');
        if (! $partial) {
            $data['scope'] ??= SuppressionScope::All->value;
            $data['effective_at'] ??= today()->toDateString();
        }
        if (($data['reason'] ?? $existing?->reason->value) === SuppressionReason::CeaseAndDesist->value) {
            $data['expires_at'] = null;
        }
        return $data;
    }
    private function duplicate(array $data): bool {
        return MarketingSuppression::active()
            ->where('target', $data['target'])
            ->when($data['value'] ?? null, fn ($q, $value) => $q->where('value', $value), fn ($q) => $q->where('company_id', $data['company_id'] ?? 0))
            ->exists();
    }
    private function authorizeChange(Request $request, MarketingSuppression $suppression): void {
        $user = $request->user();
        if ($suppression->isPermanent()) {
            abort_unless($user->hasRole('management'), 403, 'Only the management can change or lift a suppression based on a cease-and-desist declaration');
            return;
        }
        abort_unless($user->hasAnyRole(['marketing', 'project_manager', 'management']), 403);
    }
    private function companiesWithEmail(string $email) {
        $ids = CompanyContact::where('vcard', 'like', "%{$email}%")->pluck('company_id')
            ->merge(Company::where('vcard', 'like', "%{$email}%")->orWhere('invoice_email', $email)->pluck('id'))
            ->unique();
        return Company::whereIn('id', $ids)->get()
            ->filter(fn (Company $_) => in_array($email, [...MarketingSuppression::emailsOf($_->vcard), mb_strtolower((string)$_->invoice_email)], true)
                || CompanyContact::where('company_id', $_->id)->where('vcard', 'like', "%{$email}%")->exists())
            ->values();
    }
}
