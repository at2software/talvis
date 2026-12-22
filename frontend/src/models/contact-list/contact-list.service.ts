import { Service } from '@angular/core';
import { Observable } from 'rxjs';
import { TalvisHttpService } from '../http/http.talvis';
import { LabelSheetDto } from '@models/_core/api-response';
import { ContactList } from './contact-list.model';

@Service()
export class ContactListService extends TalvisHttpService<ContactList> {
    apiPath = 'contact-lists';
    override readonly model = ContactList;

    labelSheets = (): Observable<Record<string, LabelSheetDto>> => this.get('contact-lists/label-sheets', null, Object);
}
