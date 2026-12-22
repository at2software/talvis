import { Component, computed, inject, linkedSignal, signal } from '@angular/core';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { FormsModule } from '@angular/forms';
import { DatePipe, JsonPipe } from '@angular/common';
import { NgbTooltipModule } from '@ng-bootstrap/ng-bootstrap';
import { GlobalService } from '@models/global.service';
import { modelListResource, modelResource } from '@models/http/model-resource';
import { Serializable } from '@models/_core/serializable';
import { Company } from '@models/company/company.model';
import { CompanyContact } from '@models/company/company-contact.model';
import { FileService } from '@models/file/file.service';
import { MarketingSuppression } from '@models/marketing/marketing-suppression.model';
import { MarketingAddressCheck, MarketingSuppressionService } from '@models/marketing/marketing-suppression.service';
import { SUPPRESSION_REASONS, SUPPRESSION_SCOPES, SUPPRESSION_TARGETS, SuppressionReason, SuppressionScope, SuppressionTarget } from '@constants/marketing-suppression';
import { InputModalService } from '@app/_modals/modal-input/modal-input.service';
import { MarketingSuppressionBannerComponent } from '@shards/marketing-suppression-banner/marketing-suppression-banner.component';
import { SearchInputComponent } from '@shards/search-input/search-input.component';
import { SpinnerComponent } from '@shards/spinner/spinner.component';
import { EmptyStateComponent } from '@shards/empty-state/empty-state.component';
import { Nx } from '@app/nx/nx.directive';
import { dayjs } from '@constants/date/dates';

@Component({
    selector: 'customers-suppressions',
    templateUrl: './customers-suppressions.component.html',
    imports: [FormsModule, DatePipe, JsonPipe, RouterLink, NgbTooltipModule, Nx, SearchInputComponent, SpinnerComponent, EmptyStateComponent, MarketingSuppressionBannerComponent],
})
export class CustomersSuppressionsComponent {
    #service = inject(MarketingSuppressionService);
    #global = inject(GlobalService);
    #files = inject(FileService);
    #inputModal = inject(InputModalService);
    #query = inject(ActivatedRoute).snapshot.queryParamMap;

    readonly targetLabels = SUPPRESSION_TARGETS;
    readonly targets = Object.entries(SUPPRESSION_TARGETS) as [SuppressionTarget, string][];
    readonly reasons = Object.entries(SUPPRESSION_REASONS) as [SuppressionReason, string][];
    readonly scopes = Object.entries(SUPPRESSION_SCOPES) as [SuppressionScope, string][];

    readonly canManage = this.#global.user?.hasAnyRole(['marketing', 'project_manager', 'management']) ?? false;
    readonly isManagement = this.#global.user?.hasRole('management') ?? false;

    readonly showInactive = signal(false);
    readonly #list = modelListResource(() => this.showInactive(), (withInactive) => this.#service.list(withInactive));
    readonly suppressions = this.#list.value;
    readonly loading = this.#list.isLoading;

    readonly address = signal('');
    readonly checking = signal(false);
    readonly check = signal<MarketingAddressCheck | null>(null);

    readonly creating = signal(this.#query.has('value') || this.#query.has('company') || this.#query.has('prospect'));
    readonly target = signal<SuppressionTarget>(this.#query.get('target') as SuppressionTarget ?? 'domain');
    readonly value = signal(this.#query.get('value') ?? '');
    readonly company = signal<{ id: string; name: string } | null>(this.#query.get('company') ? { id: this.#query.get('company')!, name: this.#query.get('companyName') ?? '' } : null);
    readonly prospectId = signal<string | null>(this.#query.get('prospect'));
    readonly reason = signal<SuppressionReason>('objection');
    readonly scope = signal<SuppressionScope>('all');
    readonly effectiveAt = signal(dayjs().format('YYYY-MM-DD'));
    readonly expiresAt = signal('');
    readonly reference = signal('');
    readonly saving = signal(false);

    readonly expandedId = signal<string | null>(null);
    readonly #detail = modelResource(() => this.expandedId() ?? undefined, (id) => this.#service.detail(id));
    readonly detail = linkedSignal(() => this.#detail.value());
    readonly detailReference = linkedSignal(() => this.detail()?.reference ?? '');

    readonly canSave = computed(() => !this.saving() && (this.target() === 'company' ? !!this.company() : !!this.value().trim()));

    reload = () => this.#list.reload();

    runCheck() {
        const address = this.address().trim();
        if (!address || this.checking()) return;
        this.checking.set(true);
        this.#service.check(address).subscribe({
            next: (result) => {
                this.check.set(result);
                this.checking.set(false);
            },
            error: () => this.checking.set(false),
        });
    }

    onCompanySelected(item: Serializable) {
        if (item instanceof Company) this.company.set({ id: item.id, name: item.getName() });
        else if (item instanceof CompanyContact) this.company.set({ id: item.company_id, name: item.company?.getName() ?? '' });
    }

    save() {
        if (!this.canSave()) return;
        this.saving.set(true);
        this.#service
            .store({
                target: this.target(),
                value: this.target() === 'company' ? null : this.value().trim(),
                company_id: this.company()?.id ?? null,
                marketing_prospect_id: this.prospectId(),
                reason: this.reason(),
                scope: this.scope(),
                effective_at: this.effectiveAt(),
                expires_at: this.reason() === 'cease_and_desist' ? null : this.expiresAt() || null,
                reference: this.reference().trim() || null,
            })
            .subscribe({
                next: (created) => {
                    this.saving.set(false);
                    this.creating.set(false);
                    this.value.set('');
                    this.reference.set('');
                    this.company.set(null);
                    this.prospectId.set(null);
                    this.reload();
                    this.expandedId.set(created.id);
                },
                error: () => this.saving.set(false),
            });
    }

    isSame = (a: MarketingSuppression, b: MarketingSuppression): boolean => String(a.id) === String(b.id);
    isExpanded = (suppression: MarketingSuppression): boolean => String(this.expandedId()) === String(suppression.id);

    toggle(suppression: MarketingSuppression) {
        this.expandedId.set(this.isExpanded(suppression) ? null : suppression.id);
    }

    canChange = (suppression: MarketingSuppression): boolean => suppression.is_active && (suppression.isPermanent() ? this.isManagement : this.canManage);

    saveReference(suppression: MarketingSuppression) {
        const reference = this.detailReference().trim();
        if (reference === (suppression.reference ?? '')) return;
        this.#service.change(suppression.id, { reference: reference || null }).subscribe(() => this.#detail.reload());
    }

    deactivate(suppression: MarketingSuppression) {
        this.#inputModal.open($localize`:@@i18n.suppression.liftReason:Why is this suppression lifted? The entry is kept and the reason is logged.`).then((result) => {
            const reason = result?.text.trim();
            if (!reason) return;
            suppression.deactivate(reason).subscribe(() => {
                this.reload();
                this.#detail.reload();
            });
        });
    }

    upload(suppression: MarketingSuppression, event: Event) {
        const file = (event.target as HTMLInputElement).files?.[0];
        if (!file) return;
        suppression.uploadDocument(file, file.name).subscribe(() => {
            this.reload();
            this.#detail.reload();
        });
    }

    download(suppression: MarketingSuppression) {
        if (suppression.file) this.#files.download(suppression.file);
    }

    exporting = signal(false);
    exportCsv() {
        if (this.exporting()) return;
        this.exporting.set(true);
        this.#service.exportCsv(() => this.exporting.set(false));
    }
}
