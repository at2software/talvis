import { Page } from '@models/http/http.talvis';
import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { InvoicesTable } from '@app/invoices/_shards/invoices-table/invoices-table';
import { ContinuousMarkerComponent } from '@shards/continuous/continuous.marker.component';
import { NgxDaterangepickerMd } from 'ngx-daterangepicker-material';
import { EmptyStateComponent } from '@shards/empty-state/empty-state.component';
import { Observable } from 'rxjs';
import { Dictionary, StartEnd } from '@constants/constants';
import { DATESPAN_RANGE } from '@constants/date/dateSpanRange';
import { Invoice } from '@models/invoice/invoice.model';
import { InvoiceService } from '@models/invoice/invoice.service';
import { WidgetInvoiceManagerComponent } from '@dashboard/widgets/widget-invoice-manager/widget-invoice-manager.component';
import { GlobalService } from '@models/global.service';
import { Router } from '@angular/router';
import { SearchInputComponent } from '@shards/search-input/search-input.component';
import { Serializable } from '@models/_core/serializable';
import { Company } from '@models/company/company.model';
import { NgbDropdownModule, NgbTooltipModule } from '@ng-bootstrap/ng-bootstrap';
import { dayjs, Dayjs } from '@constants/date/dates';
import { ModalBaseService } from '@app/_modals/modal-base-service';
import { ModalSepaDirectDebitComponent } from '@app/_modals/modal-sepa-direct-debit/modal-sepa-direct-debit.component';

@Component({
    selector: 'invoices-dashboard',
    templateUrl: './invoices-dashboard.html',
    imports: [FormsModule, InvoicesTable, ContinuousMarkerComponent, NgxDaterangepickerMd, EmptyStateComponent, WidgetInvoiceManagerComponent, SearchInputComponent, NgbTooltipModule, NgbDropdownModule],
    changeDetection: ChangeDetectionStrategy.OnPush,
})
export class InvoicesDashboard {
    #invoiceService = inject(InvoiceService);
    #router = inject(Router);
    #modal = inject(ModalBaseService);
    global = inject(GlobalService);

    invoices = signal<Invoice[]>([]);
    hasLoaded = signal(false);
    onlyUnpaid = signal(true);
    onlyPaid = signal(false);
    onlyUnsent = signal(false);
    onlyNotSentToAccounting = signal(false);
    selCreated = signal<StartEnd>(null!);
    selPaid = signal<StartEnd>(null!);
    observer = signal<Observable<Page<Invoice>> | undefined>(undefined);
    archiveLoading = signal(false);

    readonly archivePeriods = computed(() => {
        const now = dayjs();
        const lastMonth = now.subtract(1, 'month');
        const quarterStart = now.month(Math.floor(now.month() / 3) * 3).startOf('month');
        const lastYear = now.subtract(1, 'year');
        const created = this.selCreated();
        const periods = [
            { label: $localize`:@@i18n.invoices.archivePreviousMonth:previous month`, from: lastMonth.startOf('month'), to: lastMonth.endOf('month') },
            { label: $localize`:@@i18n.invoices.archiveCurrentMonth:current month`, from: now.startOf('month'), to: now.endOf('month') },
            { label: $localize`:@@i18n.invoices.archivePreviousQuarter:previous quarter`, from: quarterStart.subtract(3, 'month'), to: quarterStart.subtract(1, 'day') },
            { label: $localize`:@@i18n.invoices.archivePreviousYear:previous year`, from: lastYear.startOf('year'), to: lastYear.endOf('year') },
        ];
        if (created?.startDate && created?.endDate) {
            periods.push({ label: $localize`:@@i18n.invoices.archiveFilteredPeriod:filtered period`, from: created.startDate, to: created.endDate });
        }
        return periods.map((_) => ({ ..._, range: `${_.from.format('DD.MM.YYYY')} – ${_.to.format('DD.MM.YYYY')}` }));
    });

    readonly ranges = DATESPAN_RANGE;
    #currentFilter = '';

    constructor() {
        this.reload();
    }

    reload() {
        const filters: Dictionary = Object.assign({}, this.#filters());
        const filterStr = JSON.stringify(filters);
        if (filterStr === this.#currentFilter) return;
        this.#currentFilter = filterStr;
        this.invoices.set([]);
        this.hasLoaded.set(false);
        this.observer.set(this.#invoiceService.indexPaginated(filters));
    }

    downloadArchive(period: { from: Dayjs; to: Dayjs }) {
        this.archiveLoading.set(true);
        this.#invoiceService.downloadArchive(period.from.format('YYYY-MM-DD'), period.to.format('YYYY-MM-DD'), () => this.archiveLoading.set(false));
    }

    openSepaDirectDebit() {
        this.#modal.open(ModalSepaDirectDebitComponent).then(() => {
            this.#currentFilter = '';
            this.reload();
        });
    }

    onCustomerSelected = (selected: Serializable) => {
        const company = selected.assert(Company);
        if (company) this.#router.navigate(['/customers', company.id, 'billing']);
    };

    onResult = (result: Invoice[]) => {
        this.hasLoaded.set(true);
        this.invoices.update((inv) => [...inv, ...result]);
    };

    #filters = () => ({
        onlyUnpaid: this.onlyUnpaid(),
        onlyPaid: this.onlyPaid(),
        onlyUnsent: this.onlyUnsent(),
        onlyNotSentToAccounting: this.onlyNotSentToAccounting(),
        createdStart: this.selCreated()?.startDate?.format('DD.MM.YYYY'),
        createdEnd: this.selCreated()?.endDate?.format('DD.MM.YYYY'),
        paidStart: this.selPaid()?.startDate?.format('DD.MM.YYYY'),
        paidEnd: this.selPaid()?.endDate?.format('DD.MM.YYYY'),
    });
}
