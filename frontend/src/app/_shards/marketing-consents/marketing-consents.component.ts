import { Component, computed, inject, input, linkedSignal, output, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { DatePipe } from '@angular/common';
import { NgbTooltipModule } from '@ng-bootstrap/ng-bootstrap';
import { GlobalService } from '@models/global.service';
import { modelListResource } from '@models/http/model-resource';
import { CONSENT_METHODS, ConsentMethod } from '@constants/marketing-suppression';
import { MarketingConsent } from '@models/marketing/marketing-suppression.model';
import { MarketingSuppressionService } from '@models/marketing/marketing-suppression.service';
import { dayjs } from '@constants/date/dates';

@Component({
    selector: 'marketing-consents',
    templateUrl: './marketing-consents.component.html',
    imports: [FormsModule, DatePipe, NgbTooltipModule],
})
export class MarketingConsentsComponent {
    #service = inject(MarketingSuppressionService);
    #global = inject(GlobalService);

    readonly emails = input<string[]>([]);
    readonly prospectId = input<string | number | null>(null);
    readonly companyContactId = input<string | number | null>(null);
    readonly isCustomer = input(false);
    readonly changed = output<void>();

    readonly methods = Object.entries(CONSENT_METHODS) as [ConsentMethod, string][];
    readonly canRecord = computed(() => this.#global.user?.hasAnyRole(['marketing', 'project_manager', 'management']) ?? false);

    readonly #consents = modelListResource(
        () => (this.emails().length ? this.emails().join(',') : undefined),
        (emails) => this.#service.consents(emails.split(',')),
    );
    readonly consents = linkedSignal(() => this.#consents.value());
    readonly hasActive = computed(() => this.consents().some((_) => _.is_active));

    readonly adding = signal(false);
    readonly saving = signal(false);
    readonly email = linkedSignal(() => this.emails()[0] ?? '');
    readonly grantedBy = signal('');
    readonly grantedAt = signal(dayjs().format('YYYY-MM-DD'));
    readonly method = signal<ConsentMethod>('phone');
    readonly notes = signal('');

    save() {
        if (this.saving() || !this.email() || !this.grantedBy().trim()) return;
        this.saving.set(true);
        this.#service
            .storeConsent({
                email: this.email(),
                granted_by: this.grantedBy().trim(),
                granted_at: this.grantedAt(),
                method: this.method(),
                notes: this.notes().trim() || null,
                marketing_prospect_id: this.prospectId(),
                company_contact_id: this.companyContactId(),
            })
            .subscribe({
                next: (consent) => {
                    this.consents.update((_) => [consent, ..._]);
                    this.adding.set(false);
                    this.grantedBy.set('');
                    this.notes.set('');
                    this.saving.set(false);
                    this.changed.emit();
                },
                error: () => this.saving.set(false),
            });
    }

    revoke(consent: MarketingConsent) {
        consent.revoke().subscribe((updated) => {
            this.consents.update((_) => _.map((c) => (c.id == updated.id ? updated : c)));
            this.changed.emit();
        });
    }
}
