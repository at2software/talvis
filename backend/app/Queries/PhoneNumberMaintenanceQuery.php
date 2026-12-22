<?php

namespace App\Queries;

use App\Models\BaseModel;
use App\Models\Company;
use App\Models\CompanyContact;
use App\Models\Contact;
use App\Models\Param;

class PhoneNumberMaintenanceQuery {
    public const MODELS = [
        'company'         => Company::class,
        'contact'         => Contact::class,
        'company_contact' => CompanyContact::class,
    ];

    public function __construct(private ?int $revenueMonths = null) {}

    /**
     * @return array{type: string, id: int, name: string, country: ?string, foreign: bool, company_name: ?string, company_id: ?int, company_contact_id: ?int, current: string, suggested: string}[]
     */
    public function get(): array {
        $home = Company::find(Param::get('ME_ID')->value)?->vcard->getCountryCode() ?: config('phone-countries.default_country', 'DE');
        $rows = [];
        foreach (self::MODELS as $type => $class) {
            foreach ($class::query()->select(['id', 'vcard'])->whereRevenueWithinMonths($this->revenueMonths)->lazyById(200) as $model) {
                foreach ($model->vcard->phoneNumberCorrections() as $correction) {
                    $row    = ['type' => $type, 'id' => $model->id] + $this->describe($type, $model) + $correction;
                    $rows[] = $row + ['foreign' => $row['country'] !== null && $row['country'] !== $home];
                }
            }
        }
        return $rows;
    }

    private function describe(string $type, BaseModel $model): array {
        return match ($type) {
            'company' => [
                'name'               => $model->name,
                'country'            => $model->vcard->getCountryCode() ?: null,
                'company_name'       => null,
                'company_id'         => $model->id,
                'company_contact_id' => null,
            ],
            'contact' => $this->describeCompanyContact(
                $model,
                CompanyContact::with(['company:id,vcard'])->where('contact_id', $model->id)->orderBy('is_retired')->first(),
                $model->name,
            ),
            'company_contact' => $this->describeCompanyContact(
                $model,
                CompanyContact::with(['company:id,vcard', 'contact:id,vcard'])->find($model->id),
                null,
            ),
        };
    }
    private function describeCompanyContact(BaseModel $model, ?CompanyContact $companyContact, ?string $name): array {
        return [
            'name'               => $name ?? $companyContact?->contact?->name ?? '',
            'country'            => ($model->vcard->getCountryCode() ?: $companyContact?->company?->vcard->getCountryCode()) ?: null,
            'company_name'       => $companyContact?->company?->name,
            'company_id'         => $companyContact?->company_id,
            'company_contact_id' => $companyContact?->id,
        ];
    }
}
