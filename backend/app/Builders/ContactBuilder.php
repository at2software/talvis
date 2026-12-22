<?php

namespace App\Builders;

use App\Traits\HasVcardBuilder;

class ContactBuilder extends BaseBuilder {
    use HasVcardBuilder;

    public function whereRevenueWithinMonths(?int $months) {
        return $months ? $this->whereHas('companies', fn ($q) => $q->whereRevenueWithinMonths($months)) : $this;
    }
    public function whereHasActiveCompanies() {
        return $this->whereHas('active_companies');
    }
}
