<?php

namespace App\Models;

use App\Enums\SuppressionReason;
use App\Enums\SuppressionScope;
use App\Enums\SuppressionTarget;
use App\Enums\TouchpointChannel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class MarketingSuppression extends BaseModel {
    public const LOGGED_FIELDS = ['target', 'value', 'company_id', 'marketing_prospect_id', 'file_id', 'reason', 'scope', 'effective_at', 'expires_at', 'reference', 'deactivated_at', 'deactivation_reason'];

    protected $fillable = ['target', 'value', 'company_id', 'marketing_prospect_id', 'file_id', 'reason', 'scope', 'effective_at', 'expires_at', 'reference', 'created_by_id', 'deactivated_at', 'deactivated_by_id', 'deactivation_reason'];
    protected $appends  = ['class', 'is_active'];

    protected function casts(): array {
        return [
            'target'         => SuppressionTarget::class,
            'reason'         => SuppressionReason::class,
            'scope'          => SuppressionScope::class,
            'effective_at'   => 'date:Y-m-d',
            'expires_at'     => 'date:Y-m-d',
            'deactivated_at' => 'datetime',
        ];
    }
    public function company(): BelongsTo {
        return $this->belongsTo(Company::class);
    }
    public function marketingProspect(): BelongsTo {
        return $this->belongsTo(MarketingProspect::class);
    }
    public function file(): BelongsTo {
        return $this->belongsTo(File::class);
    }
    public function createdBy(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by_id');
    }
    public function deactivatedBy(): BelongsTo {
        return $this->belongsTo(User::class, 'deactivated_by_id');
    }
    public function logs(): HasMany {
        return $this->hasMany(MarketingSuppressionLog::class)->latest('id');
    }
    public function scopeActive(Builder $query): Builder {
        return $query->whereNull('deactivated_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', today()));
    }
    public function getIsActiveAttribute(): bool {
        return $this->deactivated_at === null && ($this->expires_at === null || ! $this->expires_at->isPast() || $this->expires_at->isToday());
    }
    public function isPermanent(): bool {
        return $this->reason === SuppressionReason::CeaseAndDesist;
    }
    public function blocks(?TouchpointChannel $channel): bool {
        return $this->scope->covers($channel);
    }
    public static function normalizeEmail(?string $email): ?string {
        $email = mb_strtolower(trim(preg_replace('/^mailto:/i', '', (string)$email)));
        return str_contains($email, '@') ? $email : null;
    }
    public static function normalizeDomain(?string $domain): ?string {
        $domain = mb_strtolower(trim((string)$domain));
        $domain = preg_replace('#^[a-z][a-z0-9+.\-]*://#', '', $domain);
        $domain = preg_replace('#[/?\#:].*$#', '', $domain);
        $domain = preg_replace('/^(\*\.|@|www\.)/', '', $domain);
        $domain = trim($domain, '.');
        return preg_match('/^[\p{L}0-9\-]+(\.[\p{L}0-9\-]+)+$/u', $domain) ? $domain : null;
    }
    public static function domainOf(string $email): string {
        return substr(strrchr($email, '@'), 1);
    }

    /** @return string[] */
    public static function domainCandidates(string $domain): array {
        $parts      = explode('.', $domain);
        $candidates = [];
        while (count($parts) >= 2) {
            $candidates[] = implode('.', $parts);
            array_shift($parts);
        }
        return $candidates;
    }

    public static function normalizeValue(SuppressionTarget $target, ?string $value): ?string {
        return match ($target) {
            SuppressionTarget::Email   => self::normalizeEmail($value),
            SuppressionTarget::Domain  => self::normalizeDomain($value),
            SuppressionTarget::Company => null,
        };
    }

    /**
     * @param string[] $emails
     * @param string[] $domains
     * @param int[] $companyIds
     */
    public function appliesTo(array $emails, array $domains, array $companyIds): bool {
        if ($this->company_id && in_array($this->company_id, $companyIds)) {
            return true;
        }
        return match ($this->target) {
            SuppressionTarget::Email   => in_array($this->value, $emails, true),
            SuppressionTarget::Domain  => in_array($this->value, self::candidatesOf($emails, $domains), true),
            SuppressionTarget::Company => false,
        };
    }

    private static function candidatesOf(array $emails, array $domains): array {
        $all = [...array_map(fn ($_) => self::domainOf($_), $emails), ...$domains];
        return array_values(array_unique(array_merge(...array_map(fn ($_) => self::domainCandidates($_), $all ?: ['']))));
    }

    /**
     * @param string[] $emails
     * @param string[] $domains
     * @param int[] $companyIds
     * @param ?Collection<int, self> $active
     * @return Collection<int, self>
     */
    public static function matching(array $emails, array $domains = [], array $companyIds = [], ?Collection $active = null): Collection {
        $emails     = array_values(array_filter(array_map(fn ($_) => self::normalizeEmail($_), $emails)));
        $domains    = array_values(array_filter(array_map(fn ($_) => self::normalizeDomain($_), $domains)));
        $companyIds = array_values(array_filter($companyIds));
        if (! $emails && ! $domains && ! $companyIds) {
            return new Collection;
        }
        $active ??= static::activeEntries();
        return $active->filter(fn (self $_) => $_->appliesTo($emails, $domains, $companyIds))->values();
    }

    /** @return Collection<int, self> */
    public static function activeEntries(): Collection {
        return static::query()->active()->with('company:id,vcard')->orderBy('effective_at')->get();
    }

    /** @return string[] */
    public static function emailsOf(?Vcard ...$vcards): array {
        $emails = [];
        foreach (array_filter($vcards) as $vcard) {
            foreach ($vcard->getAttr('EMAIL') as $values) {
                if ($email = self::normalizeEmail($values[0] ?? '')) {
                    $emails[] = $email;
                }
            }
        }
        return array_values(array_unique($emails));
    }

    /** @return Collection<int, self> */
    public static function forCompany(Company $company, ?Collection $active = null): Collection {
        $domains = array_map(fn ($_) => $_[0] ?? '', $company->vcard->getAttr('URL'));
        $emails  = [...self::emailsOf($company->vcard), $company->invoice_email];
        return self::matching($emails, array_filter($domains, fn ($_) => ! preg_match('#linkedin\.com|xing\.com|facebook\.com|instagram\.com#i', $_)), [$company->id], $active);
    }

    /** @return Collection<int, self> */
    public static function forCompanyContact(CompanyContact $companyContact, ?Collection $active = null): Collection {
        $active ??= static::activeEntries();
        $own    = self::matching(self::emailsOf($companyContact->vcard, $companyContact->contact?->vcard), [], [$companyContact->company_id], $active);
        return $companyContact->company ? $own->merge(self::forCompany($companyContact->company, $active))->unique('id')->values() : $own;
    }

    /** @return Collection<int, self> */
    public static function forAddress(string $address, ?Collection $active = null): Collection {
        $email = self::normalizeEmail($address);
        return self::matching($email ? [$email] : [], $email ? [] : [$address], [], $active);
    }

    public function summary(): array {
        return [
            'id'           => $this->id,
            'target'       => $this->target->value,
            'value'        => $this->value,
            'reason'       => $this->reason->value,
            'scope'        => $this->scope->value,
            'effective_at' => $this->effective_at?->toDateString(),
            'expires_at'   => $this->expires_at?->toDateString(),
            'reference'    => $this->reference,
            'file_id'      => $this->file_id,
            'company'      => $this->company_id ? ['id' => $this->company_id, 'name' => $this->company?->name] : null,
        ];
    }
    public function message(): string {
        $subject = $this->target === SuppressionTarget::Company ? ($this->company?->name ?? 'company') : $this->value;
        return sprintf('Marketing suppression for %s since %s (%s, %s)', $subject, $this->effective_at?->format('d.m.Y'), $this->reason->label(), $this->scope->label());
    }
    public static function createLogged(array $data, User $user): static {
        return DB::transaction(function () use ($data, $user) {
            $suppression = static::create([...$data, 'created_by_id' => $user->id]);
            $suppression->log($user, 'created', array_intersect_key($suppression->attributesToArray(), array_flip(self::LOGGED_FIELDS)));
            $suppression->stopOutreach();
            return $suppression;
        });
    }
    public function updateLogged(array $data, User $user): static {
        return DB::transaction(function () use ($data, $user) {
            $this->fill($data);
            $changes = [];
            foreach (array_intersect(array_keys($this->getDirty()), self::LOGGED_FIELDS) as $field) {
                $changes[$field] = ['from' => $this->getRawOriginal($field), 'to' => $this->getAttributes()[$field]];
            }
            $this->save();
            if ($changes) {
                $this->log($user, 'updated', $changes);
            }
            if ($this->is_active) {
                $this->stopOutreach();
            }
            return $this;
        });
    }
    public function deactivate(User $user, string $reason): static {
        return DB::transaction(function () use ($user, $reason) {
            $this->update(['deactivated_at' => now(), 'deactivated_by_id' => $user->id, 'deactivation_reason' => $reason]);
            $this->log($user, 'deactivated', ['deactivation_reason' => $reason]);
            return $this;
        });
    }
    public function log(User $user, string $action, array $changes): void {
        $this->logs()->create(['user_id' => $user->id, 'action' => $action, 'changes' => $changes, 'created_at' => now()]);
    }

    /** @return Collection<int, MarketingProspect> */
    public function affectedProspects(): Collection {
        $companyId = $this->company_id;
        $needle    = $this->value;
        $active    = new Collection([$this]);
        return MarketingProspect::query()
            ->with(['companyContact.contact', 'companyContact.company', 'company'])
            ->where(function ($q) use ($companyId, $needle) {
                if ($companyId) {
                    $q->orWhere('company_id', $companyId)->orWhereHas('companyContact', fn ($cc) => $cc->where('company_id', $companyId));
                }
                if ($needle) {
                    $q->orWhere('vcard', 'like', "%{$needle}%")
                        ->orWhereHas('companyContact', fn ($cc) => $cc->where('vcard', 'like', "%{$needle}%")
                            ->orWhereHas('contact', fn ($c) => $c->where('vcard', 'like', "%{$needle}%"))
                            ->orWhereHas('company', fn ($c) => $c->where('vcard', 'like', "%{$needle}%")));
                }
            })
            ->whereHas('pendingActivities')
            ->get()
            ->filter(fn (MarketingProspect $_) => $_->suppressions($active)->isNotEmpty())
            ->values();
    }

    public function stopOutreach(): int {
        if (! $this->is_active) {
            return 0;
        }
        return $this->affectedProspects()->sum(fn (MarketingProspect $_) => $_->blockPendingActivities(fn (?TouchpointChannel $channel) => $this->blocks($channel), "Marketing suppression #{$this->id}"));
    }
}
