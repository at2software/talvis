<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ContactList extends BaseModel {
    public const RULE_PURCHASED             = 'purchased';
    public const RULE_REVENUE               = 'revenue';
    public const RULE_REGION                = 'region';
    public const RULE_STATUS                = 'status';
    public const RULE_TYPES                 = [self::RULE_PURCHASED, self::RULE_REVENUE, self::RULE_REGION, self::RULE_STATUS];
    public const STATUS_KEY_ACCOUNT         = 'key_account';
    public const STATUS_RUNNING_PROJECT     = 'running_project';
    public const STATUS_ACTIVE_SUBSCRIPTION = 'active_subscription';
    public const STATUSES                   = [self::STATUS_KEY_ACCOUNT, self::STATUS_RUNNING_PROJECT, self::STATUS_ACTIVE_SUBSCRIPTION];

    protected $fillable = ['name', 'description', 'rules', 'per_company', 'created_by_id'];
    protected $appends  = ['class'];

    protected function casts(): array {
        return ['rules' => 'array', 'per_company' => 'boolean'];
    }
    public function members() {
        return $this->hasMany(ContactListMember::class);
    }
    public function createdBy() {
        return $this->belongsTo(User::class, 'created_by_id');
    }
    public function hasRevenueRule(): bool {
        return collect($this->rules ?? [])->contains(fn ($_) => ($_['type'] ?? null) === self::RULE_REVENUE);
    }
    public static function recipientKey(int|string $companyId, int|string|null $companyContactId): string {
        return $companyId.'-'.($companyContactId ?: 0);
    }
    public function setMember(int $companyId, ?int $companyContactId, bool $isExcluded): ContactListMember {
        return $this->members()->updateOrCreate(
            ['company_id' => $companyId, 'company_contact_id' => $companyContactId],
            ['is_excluded' => $isExcluded],
        );
    }
    public function removeMember(int $companyId, ?int $companyContactId): void {
        $this->members()->where('company_id', $companyId)->where('company_contact_id', $companyContactId)->delete();
    }

    /** @return Collection<int, array{key: string, source: string, is_excluded: bool, company: Company, company_contact: ?CompanyContact}> */
    public function resolve(bool $withExcluded = false): Collection {
        $members  = $this->members()->with(['company', 'companyContact.contact'])->get();
        $excluded = $members->where('is_excluded', true)->map(fn ($_) => $_->key())->flip();

        $rows = collect();
        foreach ($this->matchingCompanies() as $company) {
            $contacts = $company->companyContacts;
            if ($contacts->isEmpty()) {
                $rows->push($this->row($company, null, 'rule'));
            }
            foreach ($contacts as $companyContact) {
                $rows->push($this->row($company, $companyContact, 'rule'));
            }
        }
        foreach ($members->where('is_excluded', false) as $member) {
            if ($member->company && ($member->company_contact_id === null || $member->companyContact)) {
                $rows->push($this->row($member->company, $member->companyContact, 'manual'));
            }
        }
        $rows = $rows->keyBy('key');
        $rows = $rows->map(fn ($_) => [...$_, 'is_excluded' => $excluded->has($_['key'])]);
        foreach ($members->where('is_excluded', true) as $member) {
            if (! $rows->has($member->key()) && $member->company) {
                $rows->put($member->key(), [...$this->row($member->company, $member->companyContact, 'manual'), 'is_excluded' => true]);
            }
        }
        $active = $rows->reject(fn ($_) => $_['is_excluded']);
        if ($this->per_company) {
            $active = $active->groupBy(fn ($_) => $_['company']->id)->map(fn ($_) => $this->preferredRow($_));
        }
        $result       = $withExcluded ? $active->merge($rows->filter(fn ($_) => $_['is_excluded'])) : $active;
        $suppressions = MarketingSuppression::activeEntries();
        $result       = $result->map(fn ($_) => [...$_, 'suppressions' => $_['company_contact']
            ? MarketingSuppression::forCompanyContact($_['company_contact']->setRelation('company', $_['company']), $suppressions)
            : MarketingSuppression::forCompany($_['company'], $suppressions)]);
        return $result->values()->sortBy(fn ($_) => mb_strtolower($_['company']->name.' '.($_['company_contact']?->contact?->name ?? '')))->values();
    }

    public static function recipientData(array $row): array {
        /** @var Company $company */
        $company = $row['company'];
        /** @var ?CompanyContact $cc */
        $cc      = $row['company_contact'];
        $adr     = array_pad($company->vcard->getFirstAttr('ADR', []), 7, '');
        $name    = $cc ? $cc->salutationReplacements() : null;
        $address = Document::getDin5008Address($cc ?? $company, false);
        return [
            'key'                => $row['key'],
            'source'             => $row['source'],
            'is_excluded'        => $row['is_excluded'],
            'suppression'        => ($row['suppressions'] ?? null)?->first()?->summary(),
            'is_suppressed'      => (bool)($row['suppressions'] ?? null)?->contains(fn (MarketingSuppression $_) => $_->blocks(null)),
            'company_id'         => $company->id,
            'company_contact_id' => $cc?->id,
            'company_name'       => $company->name,
            'customer_number'    => $company->customer_number,
            'salutation'         => $name['salutation'] ?? '',
            'first_name'         => $name['firstName'] ?? '',
            'last_name'          => $name['familyName'] ?? '',
            'contact_name'       => $cc?->contact?->name ?? '',
            'email'              => self::emailOf($company, $cc),
            'street'             => $adr[2],
            'extended'           => $adr[1],
            'zip'                => $adr[5],
            'city'               => $adr[3],
            'country'            => strtoupper($adr[6]),
            'language'           => $company->vcard->getFirstValue('X-LANG') ?? 'de',
            'address'            => is_array($address) ? array_values(array_filter($address, fn ($_) => trim((string)$_) !== '')) : [],
        ];
    }
    private static function emailOf(Company $company, ?CompanyContact $cc): string {
        if ($cc) {
            return (string)($cc->vcard->getFirstValue('EMAIL') ?? $cc->contact?->vcard->getFirstValue('EMAIL') ?? '');
        }
        return (string)($company->vcard->getFirstValue('EMAIL') ?? ($company->invoiceRecipients()[0] ?? ''));
    }
    private function row(Company $company, ?CompanyContact $companyContact, string $source): array {
        return [
            'key'             => self::recipientKey($company->id, $companyContact?->id),
            'source'          => $source,
            'is_excluded'     => false,
            'company'         => $company,
            'company_contact' => $companyContact,
        ];
    }
    private function preferredRow(Collection $rows): array {
        $company = $rows->first()['company'];
        return $rows->sortBy(fn ($_) => match (true) {
            $_['source'] === 'manual'                                     => 0,
            $_['company_contact']?->id == $company->default_contact_id    => 1,
            (bool)$_['company_contact']?->is_invoicing_address            => 2,
            (bool)$_['company_contact']?->is_favorite                     => 3,
            $_['company_contact'] !== null                                => 4,
            default                                                       => 5,
        })->first();
    }

    /** @return Collection<int, Company> */
    public function matchingCompanies(): Collection {
        $rules = collect($this->rules ?? []);
        if ($rules->isEmpty()) {
            return collect();
        }
        $query = Company::query()->whereActive()->whereNotDraft()->whereNotMe()
            ->with(['companyContacts' => fn ($q) => $q->where('is_retired', false)->with('contact')]);
        foreach ($rules as $rule) {
            $this->applyRule($query, $rule);
        }
        $companies = $query->get();
        foreach ($rules->where('type', self::RULE_REGION) as $rule) {
            $companies = $companies->filter(fn (Company $_) => self::matchesRegion($_, $rule));
        }
        return $companies->values();
    }

    private function applyRule(Builder $query, array $rule): void {
        $negate = (bool)($rule['negate'] ?? false);
        $ids    = match ($rule['type'] ?? null) {
            self::RULE_PURCHASED => self::purchasedQuery($rule),
            self::RULE_STATUS    => self::statusQuery($rule['status'] ?? ''),
            default              => null,
        };
        if ($ids) {
            $negate ? $query->whereNotIn('companies.id', $ids) : $query->whereIn('companies.id', $ids);
        }
        if (($rule['type'] ?? null) === self::RULE_REVENUE) {
            $since = self::since($rule);
            if (isset($rule['min']) && $rule['min'] !== '') {
                $query->whereIn('companies.id', self::revenueQuery($since, '>=', (float)$rule['min']));
            }
            if (isset($rule['max']) && $rule['max'] !== '') {
                $query->whereNotIn('companies.id', self::revenueQuery($since, '>', (float)$rule['max']));
            }
        }
    }
    private static function since(array $rule): Carbon {
        return now()->subMonths(max(1, (int)($rule['months'] ?? 12)))->startOfDay();
    }
    private static function purchasedQuery(array $rule): Builder {
        $items      = collect($rule['items'] ?? []);
        $productIds = $items->where('kind', 'product')->pluck('id');
        foreach (ProductGroup::whereIn('id', $items->where('kind', 'group')->pluck('id'))->get() as $group) {
            $groupIds   = $group->getAllDescendantIds()->push($group->id);
            $productIds = $productIds->merge(Product::whereIn('product_group_id', $groupIds)->pluck('id'));
        }
        return Invoice::query()
            ->select('invoices.company_id')
            ->join('invoice_items', 'invoice_items.invoice_id', '=', 'invoices.id')
            ->whereNull('invoice_items.deleted_at')
            ->whereIn('invoice_items.type', Invoice::ITEMS_WITH_NUMBER)
            ->whereIn('invoice_items.product_source_id', $productIds->unique()->values()->all() ?: [0])
            ->where('invoices.is_cancelled', false)
            ->where('invoices.created_at', '>=', self::since($rule));
    }
    private static function revenueQuery(Carbon $since, string $operator, float $amount): Builder {
        return Invoice::query()
            ->select('company_id')
            ->where('is_cancelled', false)
            ->where('created_at', '>=', $since)
            ->groupBy('company_id')
            ->havingRaw("SUM(net) $operator ?", [$amount]);
    }
    private static function statusQuery(string $status): ?Builder {
        return match ($status) {
            self::STATUS_KEY_ACCOUNT         => Company::query()->select('id')->where('is_key_account', true),
            self::STATUS_RUNNING_PROJECT     => Project::query()->select('company_id')->whereProgress(ProjectState::Running),
            self::STATUS_ACTIVE_SUBSCRIPTION => InvoiceItem::query()->select('company_id')->whereActiveStandingOrder(),
            default                          => null,
        };
    }
    public static function matchesRegion(Company $company, array $rule): bool {
        $adr       = $company->vcard->getFirstAttr('ADR', []);
        $country   = strtoupper(trim($adr[6] ?? '')) ?: strtoupper((string)Param::get('SYS_COUNTRY')->value);
        $countries = array_map('strtoupper', $rule['countries'] ?? []);
        if (count($countries) && ! in_array($country, $countries, true)) {
            return false;
        }
        $patterns = array_filter(array_map('trim', preg_split('/[,;\s]+/', (string)($rule['zip'] ?? ''))));
        if (empty($patterns)) {
            return true;
        }
        $zip = trim($adr[5] ?? '');
        foreach ($patterns as $pattern) {
            if (self::zipMatches($zip, $pattern)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Pattern formats: "3*" (prefix), "30000-39999" (range), "30159" (exact).
     */
    public static function zipMatches(string $zip, string $pattern): bool {
        if ($zip === '') {
            return false;
        }
        if (str_ends_with($pattern, '*')) {
            return str_starts_with($zip, rtrim($pattern, '*'));
        }
        if (preg_match('/^(\d+)-(\d+)$/', $pattern, $m)) {
            $digits = preg_replace('/\D/', '', $zip);
            return $digits !== '' && strlen($digits) === strlen($m[1]) && (int)$digits >= (int)$m[1] && (int)$digits <= (int)$m[2];
        }
        return strcasecmp($zip, $pattern) === 0;
    }
}
