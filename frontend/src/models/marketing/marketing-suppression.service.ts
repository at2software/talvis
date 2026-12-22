import { Service } from '@angular/core';
import { Observable, map } from 'rxjs';
import { TalvisHttpService } from '../http/http.talvis';
import { MarketingAddressCheckDto } from '@models/_core/api-response';
import { Dictionary } from '@constants/constants';
import { MarketingConsent, MarketingSuppression } from './marketing-suppression.model';

export interface MarketingAddressCheck extends MarketingAddressCheckDto {
    suppressions: MarketingSuppression[];
    consent: MarketingConsent | null;
    consents: MarketingConsent[];
}

@Service()
export class MarketingSuppressionService extends TalvisHttpService<MarketingSuppression> {
    apiPath = 'marketing-suppressions';
    override readonly model = MarketingSuppression;

    list = (withInactive: boolean): Observable<MarketingSuppression[]> => this.aget('marketing-suppressions', { with_inactive: withInactive ? 1 : 0 });

    detail = (id: string | number): Observable<MarketingSuppression> => this.get(`marketing-suppressions/${id}`);

    store = (data: Dictionary): Observable<MarketingSuppression> => this.post('marketing-suppressions', data);

    change = (id: string | number, data: Dictionary): Observable<MarketingSuppression> => this.put(`marketing-suppressions/${id}`, data);

    check = (address: string): Observable<MarketingAddressCheck> =>
        this.get('marketing-suppressions/check', { address }, Object).pipe(
            map((_: MarketingAddressCheckDto & { suppressions?: unknown[]; consent?: unknown; consents?: unknown[] }): MarketingAddressCheck => ({
                ..._,
                suppressions: (_.suppressions ?? []).map((s) => MarketingSuppression.fromJson(s)),
                consent: _.consent ? MarketingConsent.fromJson(_.consent) : null,
                consents: (_.consents ?? []).map((c) => MarketingConsent.fromJson(c)),
            })),
        );

    exportCsv = (done?: () => unknown): void => this.getFile('marketing-suppressions/export', {}, undefined, done);

    consents = (emails: string[]): Observable<MarketingConsent[]> => this.aget('marketing-consents', { emails }, MarketingConsent);

    storeConsent = (data: Dictionary): Observable<MarketingConsent> => this.post('marketing-consents', data, MarketingConsent);
}
