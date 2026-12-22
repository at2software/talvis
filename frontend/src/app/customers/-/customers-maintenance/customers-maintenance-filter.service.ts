import { Service, computed, signal } from '@angular/core';
import { storageGet, storageSet } from '@constants/storage';

const REVENUE_MONTHS = 24;
const STORAGE_KEY = 'customers.maintenance.onlyWithRevenue';

@Service()
export class CustomersMaintenanceFilterService {
    onlyWithRevenue = signal(storageGet(STORAGE_KEY, false));
    revenueMonths = computed(() => (this.onlyWithRevenue() ? REVENUE_MONTHS : 0));

    setOnlyWithRevenue(value: boolean) {
        this.onlyWithRevenue.set(value);
        storageSet(STORAGE_KEY, value);
    }
}
