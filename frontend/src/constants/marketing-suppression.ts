import type { MarketingBlockDto } from '@models/_core/api-response';

export type SuppressionTarget = 'email' | 'domain' | 'company';
export type SuppressionReason = 'cease_and_desist' | 'objection' | 'unsubscribe' | 'internal';
export type SuppressionScope = 'all' | 'email';
export type ConsentMethod = 'phone' | 'email' | 'in_person' | 'written' | 'form' | 'other';

export const SUPPRESSION_REASONS: Record<SuppressionReason, string> = {
    cease_and_desist: $localize`:@@i18n.suppression.reason.ceaseAndDesist:cease-and-desist declaration`,
    objection: $localize`:@@i18n.suppression.reason.objection:objection by the recipient`,
    unsubscribe: $localize`:@@i18n.suppression.reason.unsubscribe:unsubscribed`,
    internal: $localize`:@@i18n.suppression.reason.internal:internal`,
};

export const SUPPRESSION_SCOPES: Record<SuppressionScope, string> = {
    all: $localize`:@@i18n.suppression.scope.all:all marketing channels`,
    email: $localize`:@@i18n.suppression.scope.email:marketing e-mails only`,
};

export const SUPPRESSION_TARGETS: Record<SuppressionTarget, string> = {
    email: $localize`:@@i18n.suppression.target.email:e-mail address`,
    domain: $localize`:@@i18n.suppression.target.domain:domain incl. subdomains`,
    company: $localize`:@@i18n.suppression.target.company:company incl. all contacts`,
};

export const CONSENT_METHODS: Record<ConsentMethod, string> = {
    phone: $localize`:@@i18n.consent.method.phone:on the phone`,
    email: $localize`:@@i18n.consent.method.email:by e-mail`,
    in_person: $localize`:@@i18n.consent.method.inPerson:in person`,
    written: $localize`:@@i18n.consent.method.written:in writing`,
    form: $localize`:@@i18n.consent.method.form:via form`,
    other: $localize`:@@i18n.consent.method.other:other`,
};

const localDate = (date: string | null | undefined): string => (date ? new Date(`${date.slice(0, 10)}T12:00:00`).toLocaleDateString() : '');

export const suppressionSubject = (_: { target: SuppressionTarget; value?: string | null; company?: { name?: string } | null }): string =>
    _.target === 'company' ? (_.company?.name ?? '') : (_.value ?? '');

export function marketingBlockMessage(body: unknown): string | undefined {
    const block = body as Partial<MarketingBlockDto> | null;
    switch (block?.code) {
        case 'marketing_suppressed': {
            const s = block.suppression;
            if (!s) return undefined;
            return $localize`:@@i18n.suppression.blocked:${suppressionSubject(s)}:subject: is on the marketing suppression list since ${localDate(s.effective_at)}:date: (${SUPPRESSION_REASONS[s.reason]}:reason:, ${SUPPRESSION_SCOPES[s.scope]}:scope:${s.reference ? ', ' + s.reference : ''}:reference:). It cannot be added to this workflow.`;
        }
        case 'marketing_consent_missing':
            return $localize`:@@i18n.suppression.consentMissing:This workflow sends marketing e-mails. Record the recipient's consent first – or the recipient must be an existing customer.`;
        case 'marketing_activity_blocked':
            return $localize`:@@i18n.suppression.activityBlocked:This activity was stopped by a marketing suppression and can no longer be completed.`;
        default:
            return undefined;
    }
}
