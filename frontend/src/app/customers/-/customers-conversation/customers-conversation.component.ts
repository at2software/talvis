import { ChangeDetectionStrategy, Component, computed, inject, input, effect, linkedSignal, signal, untracked, afterNextRender } from '@angular/core';
import { ToolbarComponent } from '@app/app/toolbar/toolbar.component';
import { CustomerQuickstatsComponent } from '@app/customers/_shards/customer-quickstats/customer-quickstats.component';
import { Nx } from '@app/nx/nx.directive';
import { AvatarComponent } from '@shards/avatar/avatar.component';
import { ProjectComponent } from '@shards/project/project.component';
import { EchartsRangeCardComponent } from '@charts/echarts-card/echarts-range-card.component';
import { Company } from '@models/company/company.model';
import { CompanyContact } from '@models/company/company-contact.model';
import { CompanyService } from '@models/company/company.service';
import { Connection } from '@models/company/connection.model';
import { Project } from '@models/project/project.model';
import { ProjectService } from '@models/project/project.service';
import { NgbPopoverModule, NgbDropdownModule, NgbTooltipModule } from '@ng-bootstrap/ng-bootstrap';
import { EmptyStateComponent } from '@shards/empty-state/empty-state.component';
import { InputModalService } from '@app/_modals/modal-input/modal-input.service';
import { ModalBaseService } from '@app/_modals/modal-base-service';
import { ModalEditVcardComponent } from '@app/_modals/modal-edit-vcard/modal-edit-vcard.component';
import { RteComponent } from '@shards/rte/rte.component';
import { SearchInputComponent } from '@shards/search-input/search-input.component';
import { MoneyPipe } from '@pipes/money.pipe';
import { ActivityService } from '@app/_activity/activity.service';
import { Serializable } from '@models/_core/serializable';
import { CompactItemDirective } from '@shards/ul-compact/CompactItemDirective';
import { UlCompactComponent } from '@shards/ul-compact/ul-compact.component';
import { ConversationCallerCardsComponent } from './conversation-caller-cards.component';
import { ConversationQuestionsComponent } from './conversation-questions.component';
import { modelListResource, modelResource } from '@models/http/model-resource';
import { ProgressBarComponent } from '@shards/progress-bar/progress-bar.component';
import { WorkloadTimelineChartComponent } from '@shards/workload-timeline-chart/workload-timeline-chart.component';
import { DecimalPipe } from '@angular/common';
import { ValueUnitComponent } from '@shards/value-unit/value-unit.component';
import { SpinnerComponent } from '@shards/spinner/spinner.component';

@Component({
    changeDetection: ChangeDetectionStrategy.OnPush,
    selector: 'customers-conversation',
    templateUrl: './customers-conversation.component.html',
    styleUrls: ['./customers-conversation.component.scss'],
    imports: [ValueUnitComponent, ToolbarComponent, Nx, AvatarComponent, ProjectComponent, NgbPopoverModule, NgbDropdownModule, NgbTooltipModule, SearchInputComponent, EchartsRangeCardComponent, CustomerQuickstatsComponent, EmptyStateComponent, UlCompactComponent, CompactItemDirective, MoneyPipe, RteComponent, ConversationCallerCardsComponent, ConversationQuestionsComponent, SpinnerComponent, ProgressBarComponent, WorkloadTimelineChartComponent, DecimalPipe],
})
export class CustomersConversationComponent {
    company = input.required<Company>();
    autoSelectContact = input(false);
    callerNumber = input('');
    #companyService = inject(CompanyService);
    #projectService = inject(ProjectService);
    #inputModalService = inject(InputModalService);
    #modalService = inject(ModalBaseService);
    #activityService = inject(ActivityService);
    customer = signal<Company | undefined>(undefined);
    speakerId = signal<string | undefined>(undefined);
    favoritesOnly = signal(true);
    selectedProjectId = signal<string | undefined>(undefined);

    #activeContacts = computed(() => (this.customer()?.employees ?? []).filter((_) => !_.isRetired()));
    speaker = computed(() => this.#activeContacts().find((_) => _.id === this.speakerId()));
    visibleContacts = computed(() => {
        const contacts = this.#activeContacts();
        if (!this.favoritesOnly()) return contacts;
        const speakerId = this.speakerId();
        return contacts.filter((_) => _.snapshot().is_favorite || _.id === speakerId);
    });

    #projects = modelListResource(
        () => this.customer()?.id || undefined,
        () => this.#projectService.indexForCompany(untracked(this.customer)!, { append: 'uninvoiced_hours' }),
    );
    #selectedProject = modelResource(
        () => this.selectedProjectId(),
        (id) => this.#projectService.show(id),
    );
    selectedProject = computed(() => (this.selectedProjectId() ? this.#selectedProject.value() : undefined));
    #connections = modelListResource(
        () => this.customer()?.id || undefined,
        (companyId) => this.#companyService.showConnections(companyId),
    );
    projects = linkedSignal(() => this.#projects.value());
    projectsLoaded = this.#projects.hasValue;
    maxUninvoicedHours = computed(() => Math.max(1, ...this.projects().filter((_) => _.is_time_based).map((_) => _.uninvoiced_hours)));
    connections = linkedSignal<Connection[], Connection[]>({
        source: this.#connections.value,
        computation: (rows) => {
            const company = untracked(this.customer);
            if (company) rows.forEach((_) => _.addCompanyAction(_.otherCompany(company)));
            return rows;
        },
    });

    constructor() {
        effect(() => {
            this.setCustomer(this.company());
        });
        afterNextRender(() => {
            const commentsTab = this.#activityService.tabs().find((tab) => tab.icon() === 'chat');
            if (commentsTab) {
                commentsTab.focus();
            }
        });
    }

    setCustomer(company: Company) {
        untracked(() => {
            this.customer.set(company);
            this.selectedProjectId.set(undefined);
            this.speakerId.set(this.autoSelectContact() ? company.employees?.find((_) => !_.is_retired)?.id : undefined);
        });
    }

    #reloadCustomer = () => this.#companyService.show(this.customer()!.id).subscribe((_) => this.customer.set(_));

    onContactActions = () => this.#reloadCustomer();

    toggleFavoritesOnly = () => this.favoritesOnly.update((_) => !_);

    toggleSpeaker = (contact: CompanyContact) => this.speakerId.update((id) => (id === contact.id ? undefined : contact.id));

    toggleFavorite(contact: CompanyContact, event: Event) {
        event.stopPropagation();
        contact.update({ is_favorite: !contact.snapshot().is_favorite }).subscribe();
    }

    editVcard = (object: Company | CompanyContact) => this.#modalService.open(ModalEditVcardComponent, object, this.customer());

    isSelectedProject = (project: Project): boolean => this.selectedProjectId() === project.id;

    toggleProject(project: Project, event?: Event): void {
        event?.stopPropagation();
        this.selectedProjectId.update((id) => (id === project.id ? undefined : project.id));
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    createProject = (event: Event) => {
        event.stopPropagation();
        this.#inputModalService.open($localize`:@@i18n.customers.project_name:Project name`).confirmed(({ text }) => {
            this.#projectService.addProject(this.customer()!.id, text).subscribe((x) => this.projects.update((p) => [...p, x]));
        });
    };

    createSubProject = (event: Event, parentProject: Project) => {
        event.stopPropagation();
        this.#inputModalService.open($localize`:@@i18n.customers.project_name:Project name`).confirmed(({ text }) => {
            this.#projectService.post(`companies/${this.customer()!.id}/projects`, { name: text, project_id: parentProject.id }).subscribe((x) => this.projects.update((p) => [...p, x]));
        });
    };

    createContact = () => {
        const company = this.customer()!;
        this.#companyService.promptAddEmployee(company, (created) => {
            this.speakerId.set(created.id);
            this.#companyService.show(company.id).subscribe((reloaded) => {
                this.customer.set(reloaded);
                const contact = reloaded.employees.find((_) => _.id === created.id);
                if (contact) this.editVcard(contact);
            });
        });
    };

    createCompany = () => {
        this.#inputModalService.open($localize`:@@i18n.customers.company_name:company name`).confirmed(({ text }) => {
            this.#companyService.create(text).subscribe((x) => {
                this.onCompanySelect(x);
            });
        });
    };

    onCompanySelect(x: Serializable) {
        const company = x.assert(Company);
        if (!company) return;
        Connection.fromJson({
            company1_id: this.customer()!.id,
            company2_id: company.id,
        })
            .store()
            .subscribe((_) => {
                this.connections.update((cons) => [...cons, Connection.fromJson(_)]);
            });
    }

    isFinishedProject = (_: Serializable) => !!(_ as Project).state?.isFinishedAny();
}
