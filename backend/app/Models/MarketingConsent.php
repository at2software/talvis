<?php

namespace App\Models;

use App\Enums\ConsentMethod;
use App\Enums\TouchpointChannel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class MarketingConsent extends BaseModel {
    protected $fillable = ['email', 'company_contact_id', 'marketing_prospect_id', 'granted_by', 'granted_at', 'method', 'notes', 'recorded_by_id', 'revoked_at', 'revoked_by_id'];
    protected $appends  = ['class', 'is_active'];

    protected function casts(): array {
        return [
            'method'     => ConsentMethod::class,
            'granted_at' => 'date:Y-m-d',
            'revoked_at' => 'date:Y-m-d',
        ];
    }
    public function companyContact(): BelongsTo {
        return $this->belongsTo(CompanyContact::class);
    }
    public function marketingProspect(): BelongsTo {
        return $this->belongsTo(MarketingProspect::class);
    }
    public function recordedBy(): BelongsTo {
        return $this->belongsTo(User::class, 'recorded_by_id');
    }
    public function revokedBy(): BelongsTo {
        return $this->belongsTo(User::class, 'revoked_by_id');
    }
    public function setEmailAttribute(?string $value): void {
        $this->attributes['email'] = MarketingSuppression::normalizeEmail($value) ?? mb_strtolower(trim((string)$value));
    }
    public function scopeActive(Builder $query): Builder {
        return $query->where(fn ($q) => $q->whereNull('revoked_at')->orWhere('revoked_at', '>', today()));
    }
    public function getIsActiveAttribute(): bool {
        return $this->revoked_at === null || $this->revoked_at->isFuture();
    }

    /**
     * @param string[] $emails
     * @return Collection<int, self>
     */
    public static function forEmails(array $emails): Collection {
        $emails = array_values(array_filter(array_map(fn ($_) => MarketingSuppression::normalizeEmail($_), $emails)));
        return $emails ? static::whereIn('email', $emails)->with(['recordedBy:id,name', 'revokedBy:id,name'])->latest('granted_at')->get() : new Collection;
    }

    public function revoke(User $user, ?string $date = null): static {
        return DB::transaction(function () use ($user, $date) {
            $this->update(['revoked_at' => $date ?? today()->toDateString(), 'revoked_by_id' => $user->id]);
            if (! $this->is_active) {
                $this->stopEmailOutreach();
            }
            return $this;
        });
    }
    public function stopEmailOutreach(): int {
        return MarketingProspect::query()
            ->with(['companyContact.contact', 'companyContact.company', 'company'])
            ->where(fn ($q) => $q->where('vcard', 'like', "%{$this->email}%")
                ->orWhereHas('companyContact', fn ($cc) => $cc->where('vcard', 'like', "%{$this->email}%")
                    ->orWhereHas('contact', fn ($c) => $c->where('vcard', 'like', "%{$this->email}%"))))
            ->whereHas('pendingActivities')
            ->get()
            ->filter(fn (MarketingProspect $_) => in_array($this->email, $_->contactEmails(), true) && $_->outreachBlock(TouchpointChannel::Email))
            ->sum(fn (MarketingProspect $_) => $_->blockPendingActivities(fn (?TouchpointChannel $channel) => $channel === TouchpointChannel::Email, "Email consent #{$this->id} revoked"));
    }
}
