import { ChangeDetectionStrategy, Component, computed, inject, linkedSignal, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterModule } from '@angular/router';
import { NgbTooltipModule } from '@ng-bootstrap/ng-bootstrap';
import { concatMap, finalize, from, toArray } from 'rxjs';
import { StackedTableDirective } from '@directives/stacked-table.directive';
import { PhoneNumberCorrectionDto } from '@models/_core/api-response';
import { CompanyService } from '@models/company/company.service';
import { modelListResource } from '@models/http/model-resource';
import { CustomersMaintenanceFilterService } from '../customers-maintenance-filter.service';

const BATCH_SIZE = 500;

@Component({
    changeDetection: ChangeDetectionStrategy.OnPush,
    selector: 'customers-maintenance-phone-numbers',
    templateUrl: './customers-maintenance-phone-numbers.component.html',
    imports: [StackedTableDirective, FormsModule, RouterModule, NgbTooltipModule],
})
export class CustomersMaintenancePhoneNumbersComponent {
    #companyService = inject(CompanyService);

    #isChange = (row: PhoneNumberCorrectionDto) => !!row.suggested.trim() && row.suggested.trim() !== row.current;
    #filter = inject(CustomersMaintenanceFilterService);
    #rows = modelListResource(
        () => this.#filter.revenueMonths(),
        (months) => this.#companyService.maintenancePhoneNumbers(months),
    );
    rows = linkedSignal(() => this.#rows.value());
    busy = signal(false);
    changeable = computed(() => this.rows().filter((_) => this.#isChange(_)).length);

    url = (row: PhoneNumberCorrectionDto): string | null => {
        if (row.company_contact_id) return `/customers/${row.company_id}/contacts/${row.company_contact_id}`;
        return row.company_id ? `/customers/${row.company_id}` : null;
    };

    apply(row: PhoneNumberCorrectionDto) {
        this.#companyService.updateMaintenancePhoneNumbers([row]).subscribe(() => this.rows.update((rows) => rows.filter((_) => _ !== row)));
    }

    applyAll() {
        const rows = this.rows().filter((_) => this.#isChange(_));
        const batches = Array.from({ length: Math.ceil(rows.length / BATCH_SIZE) }, (_, i) => rows.slice(i * BATCH_SIZE, (i + 1) * BATCH_SIZE));
        this.busy.set(true);
        from(batches)
            .pipe(
                concatMap((batch) => this.#companyService.updateMaintenancePhoneNumbers(batch)),
                toArray(),
                finalize(() => this.busy.set(false)),
            )
            .subscribe(() => this.#rows.reload());
    }
}
