import { Observable, map } from 'rxjs';
import { Serializable } from '@models/_core/serializable';
import { Type } from '@models/_core/hydrate';
import { Model } from '@constants/model/type-discriminators';
import { Company } from '@models/company/company.model';
import { User } from '@models/user/user.model';
import { File } from '@models/file/file.model';
import { CONSENT_METHODS, SUPPRESSION_REASONS, SUPPRESSION_SCOPES, type ConsentMethod, type SuppressionReason, type SuppressionScope, type SuppressionTarget } from '@constants/marketing-suppression';

export type { SuppressionTarget, SuppressionReason, SuppressionScope, ConsentMethod } from '@constants/marketing-suppression';

export interface MarketingSuppressionLogDto {
    id: number;
    action: 'created' | 'updated' | 'deactivated';
    changes: Record<string, unknown> | null;
    created_at: string;
    user?: { id: number; name: string } | null;
}

@Model('MarketingConsent')
export class MarketingConsent extends Serializable {
    static API_PATH = (): string => 'marketing-consents';

    email: string = '';
    company_contact_id: string | null = null;
    marketing_prospect_id: string | null = null;
    granted_by: string = '';
    granted_at: string = '';
    method: ConsentMethod = 'phone';
    notes: string | null = null;
    revoked_at: string | null = null;
    is_active: boolean = true;

    @Type(() => User) recorded_by?: User;
    @Type(() => User) revoked_by?: User;

    methodLabel = (): string => CONSENT_METHODS[this.method] ?? this.method;

    revoke = (): Observable<MarketingConsent> => this.httpService.post(`${this.apiPathWithId()}/revoke`, {}, (_) => MarketingConsent.fromJson(_));
}

@Model('MarketingSuppression')
export class MarketingSuppression extends Serializable {
    static API_PATH = (): string => 'marketing-suppressions';

    target: SuppressionTarget = 'domain';
    value: string | null = null;
    company_id: string | null = null;
    marketing_prospect_id: string | null = null;
    file_id: string | null = null;
    reason: SuppressionReason = 'objection';
    scope: SuppressionScope = 'all';
    effective_at: string = '';
    expires_at: string | null = null;
    reference: string | null = null;
    deactivated_at: string | null = null;
    deactivation_reason: string | null = null;
    is_active: boolean = true;
    logs: MarketingSuppressionLogDto[] = [];

    @Type(() => Company) company?: Company;
    @Type(() => File) file?: File;
    @Type(() => User) created_by?: User;
    @Type(() => User) deactivated_by?: User;

    frontendUrl = (): string => `/customers/suppressions`;

    isPermanent = (): boolean => this.reason === 'cease_and_desist';
    reasonLabel = (): string => SUPPRESSION_REASONS[this.reason] ?? this.reason;
    scopeLabel = (): string => SUPPRESSION_SCOPES[this.scope] ?? this.scope;
    subject = (): string => (this.target === 'company' ? (this.company?.getName() ?? '') : (this.value ?? ''));

    deactivate = (reason: string): Observable<MarketingSuppression> => this.httpService.post(`${this.apiPathWithId()}/deactivate`, { reason }, (_) => MarketingSuppression.fromJson(_));

    uploadDocument = (file: Blob, name: string): Observable<MarketingSuppression> => {
        const data = new FormData();
        data.append('file', file, name);
        return this.httpService.upload(`${this.apiPathWithId()}/document`, data).pipe(map((_) => MarketingSuppression.fromJson(_)));
    };
}
