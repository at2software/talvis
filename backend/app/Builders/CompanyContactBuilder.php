<?php

namespace App\Builders;

use App\Traits\HasParamsBuilder;
use App\Traits\HasVcardBuilder;

class CompanyContactBuilder extends BaseBuilder {
    use HasParamsBuilder;
    use HasVcardBuilder;

    public function whereRevenueWithinMonths(?int $months) {
        return $months ? $this->whereHas('company', fn ($q) => $q->whereRevenueWithinMonths($months)) : $this;
    }
}
