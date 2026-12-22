import { ChangeDetectionStrategy, Component, computed, input } from '@angular/core';
import { NgbTooltipModule } from '@ng-bootstrap/ng-bootstrap';
import { linkedinPeopleSearchUrl } from '@constants/socialmediatypes';
import { Company } from '@models/company/company.model';
import { CompanyContact } from '@models/company/company-contact.model';

@Component({
    changeDetection: ChangeDetectionStrategy.OnPush,
    selector: 'conversation-questions',
    templateUrl: './conversation-questions.component.html',
    imports: [NgbTooltipModule],
})
export class ConversationQuestionsComponent {
    company = input.required<Company>();
    speaker = input<CompanyContact>();

    linkedinSearchUrl = computed(() => linkedinPeopleSearchUrl(this.speaker()?.getName(), this.company().getName()));
}
