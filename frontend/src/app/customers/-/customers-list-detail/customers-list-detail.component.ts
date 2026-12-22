import { Component, computed, inject, linkedSignal, signal } from '@angular/core';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { toSignal } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { NgTemplateOutlet } from '@angular/common';
import { map } from 'rxjs';
import { NgbDropdownModule, NgbTooltipModule } from '@ng-bootstrap/ng-bootstrap';
import { GlobalService } from '@models/global.service';
import { modelListResource, modelResource } from '@models/http/model-resource';
import { ContactListRecipientDto } from '@models/_core/api-response';
import { ContactList, ContactListRule, ContactListRuleType, ContactListStatus } from '@models/contact-list/contact-list.model';
import { ContactListService } from '@models/contact-list/contact-list.service';
import { Serializable } from '@models/_core/serializable';
import { Company } from '@models/company/company.model';
import { CompanyContact } from '@models/company/company-contact.model';
import { Product } from '@models/product/product.model';
import { ProductGroup } from '@models/product/product-group.model';
import { SearchInputComponent } from '@shards/search-input/search-input.component';
import { SpinnerComponent } from '@shards/spinner/spinner.component';
import { EmptyStateComponent } from '@shards/empty-state/empty-state.component';
import { ModalBaseService } from '@app/_modals/modal-base-service';
import { ModalContactListLabelsComponent } from '@app/_modals/modal-contact-list-labels/modal-contact-list-labels.component';
import { ModalContactListDhlComponent } from '@app/_modals/modal-contact-list-dhl/modal-contact-list-dhl.component';

@Component({
    selector: 'customers-list-detail',
    templateUrl: './customers-list-detail.component.html',
    imports: [FormsModule, NgTemplateOutlet, RouterLink, NgbTooltipModule, NgbDropdownModule, SearchInputComponent, SpinnerComponent, EmptyStateComponent],
})
export class CustomersListDetailComponent {
    #route = inject(ActivatedRoute);
    #router = inject(Router);
    #service = inject(ContactListService);
    #global = inject(GlobalService);
    #modal = inject(ModalBaseService);

    readonly ruleTypes: { type: ContactListRuleType; title: string; financial?: boolean }[] = [
        { type: 'purchased', title: $localize`:@@i18n.contactLists.rulePurchased:purchased products / product groups` },
        { type: 'revenue', title: $localize`:@@i18n.contactLists.ruleRevenue:revenue in period`, financial: true },
        { type: 'region', title: $localize`:@@i18n.contactLists.ruleRegion:region (postal code / country)` },
        { type: 'status', title: $localize`:@@i18n.contactLists.ruleStatus:customer status` },
    ];
    readonly statuses: { key: ContactListStatus; title: string }[] = [
        { key: 'key_account', title: $localize`:@@i18n.contactLists.statusKeyAccount:key account` },
        { key: 'running_project', title: $localize`:@@i18n.contactLists.statusRunningProject:running project` },
        { key: 'active_subscription', title: $localize`:@@i18n.contactLists.statusActiveSubscription:active subscription` },
    ];

    readonly isFinancial = this.#global.user?.hasRole('financial') ?? false;

    readonly listId = toSignal(this.#route.paramMap.pipe(map((_) => _.get('listId') ?? undefined)));
    readonly #list = modelResource(() => this.listId(), (id) => this.#service.show(id));
    readonly list = this.#list.value;

    readonly name = linkedSignal(() => this.list()?.name ?? '');
    readonly description = linkedSignal(() => this.list()?.description ?? '');
    readonly perCompany = linkedSignal(() => this.list()?.per_company ?? false);
    readonly rules = linkedSignal<ContactListRule[]>(() => structuredClone(this.list()?.rules ?? []));
    readonly rulesLocked = computed(() => !this.isFinancial && this.rules().some((_) => _.type === 'revenue'));

    readonly #recipients = modelListResource(
        () => this.list()?.id,
        () => this.list()!.recipients(),
    );
    readonly recipients = this.#recipients.value;
    readonly recipientsLoading = this.#recipients.isLoading;
    readonly activeRecipients = computed(() => this.recipients().filter((_) => !_.is_excluded));
    readonly excludedRecipients = computed(() => this.recipients().filter((_) => _.is_excluded));
    readonly withEmail = computed(() => new Set(this.activeRecipients().filter((_) => _.email).map((_) => _.email.toLowerCase())).size);
    readonly showExcluded = signal(false);
    readonly exporting = signal(false);

    reloadRecipients = () => this.#recipients.reload();

    saveMeta() {
        const list = this.list();
        if (!list) return;
        const changes = { name: this.name().trim() || list.name, description: this.description().trim() || null, per_company: this.perCompany() };
        if (changes.name === list.name && changes.description === list.description && changes.per_company === list.per_company) return;
        list.update(changes).subscribe(() => this.reloadRecipients());
    }

    addRule(type: ContactListRuleType) {
        const defaults: Record<ContactListRuleType, ContactListRule> = {
            purchased: { type, items: [], months: 12, negate: false },
            revenue: { type, months: 12, min: null, max: null },
            region: { type, zip: '', countries: [] },
            status: { type, status: 'running_project', negate: false },
        };
        this.rules.update((_) => [..._, defaults[type]]);
        if (type === 'status') this.saveRules();
    }

    removeRule(index: number) {
        this.rules.update((_) => _.filter((__, i) => i !== index));
        this.saveRules();
    }

    onRuleItemSelected(rule: ContactListRule, item: Serializable) {
        const kind = item instanceof ProductGroup ? 'group' : item instanceof Product ? 'product' : undefined;
        if (!kind) return;
        const id = Number(item.id);
        if ((rule.items ?? []).some((_) => _.kind === kind && _.id === id)) return;
        rule.items = [...(rule.items ?? []), { kind, id, name: item.getName() }];
        this.rules.update((_) => [..._]);
        this.saveRules();
    }

    removeRuleItem(rule: ContactListRule, index: number) {
        rule.items = (rule.items ?? []).filter((__, i) => i !== index);
        this.rules.update((_) => [..._]);
        this.saveRules();
    }

    countriesOf = (rule: ContactListRule): string => (rule.countries ?? []).join(', ');

    setCountries(rule: ContactListRule, value: string) {
        rule.countries = value
            .split(/[\s,;]+/)
            .map((_) => _.trim().toUpperCase())
            .filter((_) => /^[A-Z]{2}$/.test(_));
        this.saveRules();
    }

    saveRules() {
        const list = this.list();
        if (!list || this.rulesLocked()) return;
        list.update({ rules: this.rules() }).subscribe(() => this.reloadRecipients());
    }

    onRecipientSelected(item: Serializable) {
        const list = this.list();
        if (!list) return;
        if (item instanceof CompanyContact) list.setMember(item.company_id, item.id, false).subscribe(() => this.reloadRecipients());
        else if (item instanceof Company) list.setMember(item.id, null, false).subscribe(() => this.reloadRecipients());
    }

    exclude(row: ContactListRecipientDto) {
        this.list()?.setMember(row.company_id, row.company_contact_id, true).subscribe(() => this.reloadRecipients());
    }

    include(row: ContactListRecipientDto) {
        const list = this.list();
        if (!list) return;
        const request = row.source === 'manual' ? list.setMember(row.company_id, row.company_contact_id, false) : list.removeMember(row.company_id, row.company_contact_id);
        request.subscribe(() => this.reloadRecipients());
    }

    removeManual(row: ContactListRecipientDto) {
        this.list()?.removeMember(row.company_id, row.company_contact_id).subscribe(() => this.reloadRecipients());
    }

    companyUrl = (row: ContactListRecipientDto): string => `/customers/${row.company_id}`;
    contactUrl = (row: ContactListRecipientDto): string => `/customers/${row.company_id}/contacts/${row.company_contact_id}`;

    exportCsv(emailOnly: boolean) {
        if (this.exporting()) return;
        this.exporting.set(true);
        this.list()?.exportCsv(emailOnly, () => this.exporting.set(false));
    }

    openLabels(list: ContactList) {
        if (!this.activeRecipients().length) return;
        this.#modal.open(ModalContactListLabelsComponent, list, this.activeRecipients().length);
    }

    openDhl(list: ContactList) {
        if (!this.activeRecipients().length) return;
        this.#modal.open(ModalContactListDhlComponent, list, this.activeRecipients().filter((_) => !_.is_suppressed));
    }

    deleteList(list: ContactList) {
        list.modalConfirm($localize`:@@i18n.common.attention:attention`, $localize`:@@i18n.contactLists.reallyDelete:really delete this list? The contacts themselves are kept.`)
            .then(() => list.delete().subscribe(() => this.#router.navigateByUrl('/customers/lists')))
            .catch(() => undefined);
    }
}
