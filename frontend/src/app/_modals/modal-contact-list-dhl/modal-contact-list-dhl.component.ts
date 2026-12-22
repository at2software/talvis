import { Component, computed, effect, inject, signal, untracked } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { NgbModalOptions } from '@ng-bootstrap/ng-bootstrap';
import { ModalBaseComponent } from '@app/_modals/modal-base.component';
import { ContactListRecipientDto } from '@models/_core/api-response';
import { ContactList } from '@models/contact-list/contact-list.model';
import { DHL_MAX_ROWS, DhlSender, EMPTY_SENDER, buildDhlCsv, dhlCsvBlob, senderComplete, splitHouseNumber, toDhlRows } from '@models/contact-list/dhl-csv';
import { Company } from '@models/company/company.model';
import { CompanyService } from '@models/company/company.service';
import { GlobalService } from '@models/global.service';
import { modelResource } from '@models/http/model-resource';
import { toAlpha3 } from '@constants/iso/iso3166-alpha3';
import { storageGet, storageSet } from '@constants/storage';

const STORAGE_KEY = 'CONTACT_LIST_DHL_SENDER';

interface SenderField {
    key: keyof DhlSender;
    title: string;
    cols: string;
    required?: boolean;
}

// Product keys of the DHL Online-Frankierung. An empty key means the product is picked inside DHL
// after the import, which the format explicitly allows.
interface DhlProduct {
    key: string;
    title: string;
}

@Component({
    selector: 'modal-contact-list-dhl',
    templateUrl: './modal-contact-list-dhl.component.html',
    styleUrls: ['./modal-contact-list-dhl.component.scss'],
    imports: [FormsModule],
})
export class ModalContactListDhlComponent extends ModalBaseComponent<undefined> {
    static override modalOptions: NgbModalOptions = { size: 'lg' };

    readonly MAX = DHL_MAX_ROWS;

    readonly senderFields: SenderField[] = [
        { key: 'name1', title: $localize`:@@i18n.contactLists.dhl.name1:name / company`, cols: 'col-12', required: true },
        { key: 'name2', title: $localize`:@@i18n.contactLists.dhl.name2:address detail (optional)`, cols: 'col-12' },
        { key: 'street', title: $localize`:@@i18n.contactLists.dhl.street:street`, cols: 'col-8', required: true },
        { key: 'housenumber', title: $localize`:@@i18n.contactLists.dhl.houseNumber:house no.`, cols: 'col-4', required: true },
        { key: 'zip', title: $localize`:@@i18n.contactLists.dhl.zip:postal code`, cols: 'col-4', required: true },
        { key: 'city', title: $localize`:@@i18n.common.city:city`, cols: 'col-5', required: true },
        { key: 'country', title: $localize`:@@i18n.contactLists.dhl.countryIso3:country (ISO3)`, cols: 'col-3' },
        { key: 'email', title: $localize`:@@i18n.contactLists.dhl.email:email`, cols: 'col-12', required: true },
    ];

    readonly domesticProducts: DhlProduct[] = [
        { key: 'PAECKS', title: 'Päckchen S' },
        { key: 'PAECK', title: 'Päckchen M' },
        { key: 'PAK02', title: 'Paket 2 kg' },
        { key: 'PAK05', title: 'Paket 5 kg' },
        { key: 'PAK10', title: 'Paket 10 kg' },
        { key: 'PAK20', title: 'Paket 20 kg' },
        { key: 'PAK31', title: 'Paket 31,5 kg' },
    ];
    readonly internationalProducts: DhlProduct[] = [
        { key: 'PAECKXS', title: 'Päckchen XS' },
        { key: 'PAECK', title: 'Päckchen' },
        { key: 'PAK02', title: 'Paket 2 kg' },
        { key: 'PAK05', title: 'Paket 5 kg' },
        { key: 'PAK10', title: 'Paket 10 kg' },
        { key: 'PAK20', title: 'Paket 20 kg' },
        { key: 'PAK315', title: 'Paket 31,5 kg' },
    ];

    #global = inject(GlobalService);
    #companies = inject(CompanyService);

    readonly list = signal<ContactList | undefined>(undefined);
    readonly recipients = signal<ContactListRecipientDto[]>([]);

    readonly sender = signal<DhlSender>({ ...EMPTY_SENDER(), ...storageGet<Partial<DhlSender>>(STORAGE_KEY, {}) });
    readonly product = signal('');
    readonly block = signal(0);

    readonly #ownCompany = modelResource(
        () => this.#global.me_id || undefined,
        (id) => this.#companies.show(id),
    );

    readonly allRows = computed(() => toDhlRows(this.recipients()));
    readonly rows = computed(() => this.allRows().filter((_) => !_.incomplete));
    readonly skipped = computed(() => this.allRows().length - this.rows().length);
    readonly withoutHouseNumber = computed(() => this.rows().filter((_) => _.missingHouseNumber).length);

    readonly blocks = computed(() => {
        const total = this.rows().length;
        if (total <= DHL_MAX_ROWS) return [];
        return Array.from({ length: Math.ceil(total / DHL_MAX_ROWS) }, (_, index) => ({
            index,
            title: `${index * DHL_MAX_ROWS + 1} – ${Math.min((index + 1) * DHL_MAX_ROWS, total)}`,
        }));
    });
    readonly blockRows = computed(() => this.rows().slice(this.block() * DHL_MAX_ROWS, (this.block() + 1) * DHL_MAX_ROWS));
    readonly senderMissing = computed(() => !senderComplete(this.sender()));
    readonly canExport = computed(() => !!this.blockRows().length && !this.senderMissing());

    init(list: ContactList, recipients: ContactListRecipientDto[]): void {
        this.list.set(list);
        this.recipients.set(recipients);
    }

    onSuccess = (): undefined => undefined;

    constructor() {
        super();
        // Prefills blank fields from the own company (settings › general) once it arrives, so an
        // edited sender is never overwritten.
        effect(() => {
            const company = this.#ownCompany.value();
            if (!company) return;
            untracked(() => this.sender.update((_) => this.#fill(_, company)));
        });
        effect(() => storageSet(STORAGE_KEY, this.sender()));
        effect(() => {
            if (this.block() >= Math.max(1, this.blocks().length)) this.block.set(0);
        });
    }

    setSender(key: keyof DhlSender, value: string) {
        this.sender.update((_) => ({ ..._, [key]: key === 'country' ? value.toUpperCase() : value }));
    }

    download() {
        const rows = this.blockRows();
        if (!rows.length || this.senderMissing()) return;
        const csv = buildDhlCsv(this.sender(), rows, this.product());
        const link = document.createElement('a');
        const url = URL.createObjectURL(dhlCsvBlob(csv));
        link.href = url;
        link.download = this.#fileName();
        document.body.appendChild(link);
        link.click();
        setTimeout(() => {
            URL.revokeObjectURL(url);
            document.body.removeChild(link);
        });
    }

    #fileName(): string {
        const name = (this.list()?.name ?? 'liste').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'liste';
        const suffix = this.blocks().length ? `_${this.block() + 1}` : '';
        return `dhl-import_${name}${suffix}.csv`;
    }

    #fill(sender: DhlSender, company: Company): DhlSender {
        const address = company.card()?.getAddress()?.[0];
        const { street, housenumber } = splitHouseNumber(address?.street ?? '');
        const defaults: DhlSender = {
            name1: company.getName(),
            name2: address?.extended ?? '',
            street,
            housenumber,
            zip: address?.zip ?? '',
            city: address?.city ?? '',
            country: toAlpha3(address?.country, ''),
            email: company.card()?.first('EMAIL')?.val() ?? this.#global.user?.email ?? '',
        };
        const filled = Object.fromEntries(Object.entries(sender).map(([key, value]) => [key, value || defaults[key as keyof DhlSender] || value])) as DhlSender;
        return Object.keys(filled).every((key) => filled[key as keyof DhlSender] === sender[key as keyof DhlSender]) ? sender : filled;
    }
}
