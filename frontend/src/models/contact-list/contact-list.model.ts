import { Observable, tap } from 'rxjs';
import { saveBlobResponse } from '@models/http/file-download';
import { Serializable } from '@models/_core/serializable';
import { Model } from '@constants/model/type-discriminators';
import { NxAction } from '@models/_core/nx.actions';
import { ContactListRecipientDto, LabelSheetDto } from '@models/_core/api-response';
import { getContactListActions } from './contact-list.actions';

export type ContactListRuleType = 'purchased' | 'revenue' | 'region' | 'status';
export type ContactListStatus = 'key_account' | 'running_project' | 'active_subscription';

export interface ContactListRuleItem {
    kind: 'product' | 'group';
    id: number;
    name: string;
}

export interface ContactListRule {
    type: ContactListRuleType;
    negate?: boolean;
    months?: number;
    items?: ContactListRuleItem[];
    min?: number | null;
    max?: number | null;
    zip?: string;
    countries?: string[];
    status?: ContactListStatus;
}

export interface LabelPrintOptions {
    sheet: string;
    start: number;
    outline: boolean;
    offset_x: number;
    offset_y: number;
    custom?: Omit<LabelSheetDto, 'name'>;
}

@Model('ContactList')
export class ContactList extends Serializable {
    static API_PATH = (): string => 'contact-lists';

    protected override buildActions(): NxAction[] { return getContactListActions(this) }

    name: string = '';
    description: string | null = null;
    rules: ContactListRule[] | null = null;
    per_company: boolean = false;
    created_by_id?: string;

    frontendUrl = (): string => `/customers/lists/${this.id}`;

    hasRevenueRule = (): boolean => (this.rules ?? []).some((_) => _.type === 'revenue');

    recipients = (): Observable<ContactListRecipientDto[]> => this.httpService.aget<ContactListRecipientDto>(`${this.apiPathWithId()}/recipients`);

    setMember = (companyId: number | string, companyContactId: number | string | null, isExcluded: boolean): Observable<unknown> =>
        this.httpService.post(`${this.apiPathWithId()}/members`, { company_id: companyId, company_contact_id: companyContactId, is_excluded: isExcluded });

    // Query params stringify, so a null contact must be left out rather than sent as "" or "null":
    // a company-address row has no company_contact_id at all.
    removeMember = (companyId: number | string, companyContactId: number | string | null): Observable<unknown> =>
        this.httpService.delete(`${this.apiPathWithId()}/members`, {
            company_id: companyId,
            ...(companyContactId === null || companyContactId === undefined ? {} : { company_contact_id: companyContactId }),
        });

    exportCsv = (emailOnly: boolean, done?: () => unknown): void => this.httpService.getFile(`${this.apiPathWithId()}/export`, { email_only: emailOnly ? 1 : 0 }, undefined, done);

    printLabels = (options: LabelPrintOptions): Observable<unknown> => this.httpService.postBlobResponse(`${this.apiPathWithId()}/labels`, options).pipe(tap((_) => saveBlobResponse(_)));
}
