import { Component, inject } from '@angular/core';
import { Router } from '@angular/router';
import { NgbTooltipModule } from '@ng-bootstrap/ng-bootstrap';
import { Nx } from '@app/nx/nx.directive';
import { InputModalService } from '@app/_modals/modal-input/modal-input.service';
import { modelListResource } from '@models/http/model-resource';
import { ContactList } from '@models/contact-list/contact-list.model';
import { ContactListService } from '@models/contact-list/contact-list.service';
import { EmptyStateComponent } from '@shards/empty-state/empty-state.component';
import { SpinnerComponent } from '@shards/spinner/spinner.component';

@Component({
    selector: 'customers-lists',
    templateUrl: './customers-lists.component.html',
    imports: [NgbTooltipModule, Nx, EmptyStateComponent, SpinnerComponent],
})
export class CustomersListsComponent {
    #service = inject(ContactListService);
    #inputModal = inject(InputModalService);
    #router = inject(Router);

    readonly #lists = modelListResource(() => this.#service.index());
    readonly lists = this.#lists.value;
    readonly loading = this.#lists.isLoading;

    reload = () => this.#lists.reload();

    create() {
        this.#inputModal.open($localize`:@@i18n.contactLists.newListName:name of the new list`).then((result) => {
            const name = result?.text.trim();
            if (!name) return;
            this.#service.post<ContactList>('contact-lists', { name }).subscribe((list) => this.#router.navigateByUrl(list.frontendUrl()));
        });
    }
}
