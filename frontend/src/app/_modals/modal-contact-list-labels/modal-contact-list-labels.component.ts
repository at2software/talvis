import { Component, computed, effect, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { NgbModalOptions } from '@ng-bootstrap/ng-bootstrap';
import { ModalBaseComponent } from '@app/_modals/modal-base.component';
import { SpinnerComponent } from '@shards/spinner/spinner.component';
import { finalize } from 'rxjs';
import { notifyHttpError } from '@models/http/file-download';
import { modelResource } from '@models/http/model-resource';
import { LabelSheetDto } from '@models/_core/api-response';
import { ContactList, LabelPrintOptions } from '@models/contact-list/contact-list.model';
import { ContactListService } from '@models/contact-list/contact-list.service';
import { storageGet, storageSet } from '@constants/storage';

const A4_WIDTH = 210;
const A4_HEIGHT = 297;
const CUSTOM = 'custom';
const STORAGE_KEY = 'CONTACT_LIST_LABEL_SETTINGS';

interface LabelSettings {
    sheet: string;
    offsetX: number;
    offsetY: number;
    custom: Omit<LabelSheetDto, 'name'>;
}

interface LabelCell {
    index: number;
    left: number;
    top: number;
    width: number;
    height: number;
    state: 'used' | 'filled' | 'free';
}

@Component({
    selector: 'modal-contact-list-labels',
    templateUrl: './modal-contact-list-labels.component.html',
    styleUrls: ['./modal-contact-list-labels.component.scss'],
    imports: [FormsModule, SpinnerComponent],
})
export class ModalContactListLabelsComponent extends ModalBaseComponent<undefined> {
    static override modalOptions: NgbModalOptions = { size: 'lg' };

    readonly list = signal<ContactList | undefined>(undefined);
    readonly count = signal(0);

    readonly CUSTOM = CUSTOM;
    readonly customFields: { key: keyof LabelSettings['custom']; title: string }[] = [
        { key: 'cols', title: $localize`:@@i18n.contactLists.cols:columns` },
        { key: 'rows', title: $localize`:@@i18n.contactLists.rows:rows` },
        { key: 'width', title: $localize`:@@i18n.contactLists.labelWidth:label width (mm)` },
        { key: 'height', title: $localize`:@@i18n.contactLists.labelHeight:label height (mm)` },
        { key: 'top', title: $localize`:@@i18n.contactLists.marginTop:top margin (mm)` },
        { key: 'left', title: $localize`:@@i18n.contactLists.marginLeft:left margin (mm)` },
        { key: 'h_pitch', title: $localize`:@@i18n.contactLists.hPitch:horizontal pitch (mm)` },
        { key: 'v_pitch', title: $localize`:@@i18n.contactLists.vPitch:vertical pitch (mm)` },
    ];
    #service = inject(ContactListService);

    readonly #sheets = modelResource(() => this.#service.labelSheets());
    readonly sheetOptions = computed(() => Object.entries(this.#sheets.value() ?? {}).map(([key, sheet]) => ({ key, name: sheet.name })));

    readonly #settings = storageGet<LabelSettings>(STORAGE_KEY, {
        sheet: 'zweckform-3475',
        offsetX: 0,
        offsetY: 0,
        custom: { cols: 3, rows: 8, width: 70, height: 36, top: 4.5, left: 0, h_pitch: 70, v_pitch: 36 },
    });
    readonly sheetKey = signal(this.#settings.sheet);
    readonly offsetX = signal(this.#settings.offsetX);
    readonly offsetY = signal(this.#settings.offsetY);
    readonly custom = signal({ ...this.#settings.custom });
    readonly start = signal(1);
    readonly outline = signal(false);
    readonly printing = signal(false);

    readonly sheet = computed<Omit<LabelSheetDto, 'name'> | undefined>(() => (this.sheetKey() === CUSTOM ? this.custom() : this.#sheets.value()?.[this.sheetKey()]));
    readonly perPage = computed(() => {
        const sheet = this.sheet();
        return sheet ? sheet.cols * sheet.rows : 0;
    });
    readonly pages = computed(() => (this.perPage() ? Math.max(1, Math.ceil((this.start() - 1 + this.count()) / this.perPage())) : 0));
    readonly cells = computed<LabelCell[]>(() => {
        const sheet = this.sheet();
        if (!sheet) return [];
        const filledUntil = this.start() - 1 + this.count();
        return Array.from({ length: sheet.cols * sheet.rows }, (_, index) => ({
            index,
            left: ((sheet.left + (index % sheet.cols) * sheet.h_pitch) / A4_WIDTH) * 100,
            top: ((sheet.top + Math.floor(index / sheet.cols) * sheet.v_pitch) / A4_HEIGHT) * 100,
            width: (sheet.width / A4_WIDTH) * 100,
            height: (sheet.height / A4_HEIGHT) * 100,
            state: index < this.start() - 1 ? 'used' : index < filledUntil ? 'filled' : 'free',
        }));
    });

    init(list: ContactList, count: number): void {
        this.list.set(list);
        this.count.set(count);
    }

    onSuccess = (): undefined => undefined;

    constructor() {
        super();
        effect(() => storageSet(STORAGE_KEY, { sheet: this.sheetKey(), offsetX: this.offsetX(), offsetY: this.offsetY(), custom: this.custom() } satisfies LabelSettings));
        effect(() => {
            if (this.start() > this.perPage() && this.perPage()) this.start.set(1);
        });
    }

    setCustom(field: keyof LabelSettings['custom'], value: number) {
        this.custom.update((_) => ({ ..._, [field]: Number(value) || 0 }));
    }

    print() {
        const list = this.list();
        if (!list || !this.sheet()) return;
        const options: LabelPrintOptions = {
            sheet: this.sheetKey(),
            start: this.start(),
            outline: this.outline(),
            offset_x: Number(this.offsetX()) || 0,
            offset_y: Number(this.offsetY()) || 0,
            ...(this.sheetKey() === CUSTOM ? { custom: this.custom() } : {}),
        };
        this.printing.set(true);
        list.printLabels(options)
            .pipe(finalize(() => this.printing.set(false)))
            .subscribe({ error: notifyHttpError });
    }
}
