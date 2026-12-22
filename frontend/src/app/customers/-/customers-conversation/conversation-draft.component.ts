import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { ActivatedRoute, Router } from '@angular/router';
import { Company } from '@models/company/company.model';
import { CompanyService } from '@models/company/company.service';
import { ToolbarComponent } from '@app/app/toolbar/toolbar.component';
import { SpinnerComponent } from '@shards/spinner/spinner.component';
import { of, switchMap } from 'rxjs';
import { CustomersConversationComponent } from './customers-conversation.component';

@Component({
    changeDetection: ChangeDetectionStrategy.OnPush,
    selector: 'conversation-draft',
    templateUrl: './conversation-draft.component.html',
    imports: [ToolbarComponent, SpinnerComponent, CustomersConversationComponent],
})
export class ConversationDraftComponent {
    #route = inject(ActivatedRoute);
    #router = inject(Router);
    #companyService = inject(CompanyService);

    draft = signal<Company | undefined>(undefined);
    callerNumber = signal('');

    constructor() {
        this.#route.params.pipe(takeUntilDestroyed()).subscribe((p) => {
            const number = ('number' in p ? String(p['number']) : '').replace(/\D/g, '');
            this.callerNumber.set(number);
            if (number) this.#openDraft(number);
        });
    }

    #openDraft(number: string) {
        this.#companyService
            .getOrCreateDraft(number)
            .pipe(
                switchMap((company) =>
                    company.employees?.length
                        ? of(company)
                        : this.#companyService.createEmployee(company.id).pipe(switchMap(() => this.#companyService.show(company.id))),
                ),
            )
            .subscribe((company) => this.draft.set(company));
    }

    keep() {
        const d = this.draft();
        if (!d) return;
        this.#companyService.keepDraft(d).subscribe(() => this.#router.navigate(['/customers', d.id, 'conversation']));
    }

    discard() {
        const d = this.draft();
        if (!d) return;
        d.modalConfirm($localize`:@@i18n.conversation.discard_caller:discard caller?`, $localize`:@@i18n.conversation.discard_caller_confirm:Discard this caller and everything noted during the call?`)
            .then(() => this.#companyService.discardDraft(d).subscribe(() => this.#router.navigate(['/customers/conversation'])))
            .catch(() => undefined);
    }
}
