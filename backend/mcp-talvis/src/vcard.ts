export interface CompanyCard {
    name?: string;
    street?: string;
    zip?: string;
    city?: string;
    country?: string;
    website?: string;
    email?: string;
    phone?: string;
}

export interface ContactCard {
    title?: string;
    email?: string;
    phone?: string;
    mobile?: string;
}

const ADR = { street: 2, city: 3, zip: 5, country: 6 } as const;

const clean = (value: string) => value.trim().replace(/\r/g, '').replace(/\n/g, ' ').replace(/;/g, ',');

class Card {
    rows: string[];

    constructor(vcard: string | null | undefined) {
        this.rows = (vcard ?? '')
            .split(/\r?\n/)
            .filter((row) => row.trim() !== '')
            .filter((row) => !/^(EMAIL|TEL|URL)\b/i.test(row) || !/^(https?:\/\/)?$/i.test(Card.value(row).trim()));
    }

    static property = (row: string) => row.split(/[;:]/, 1)[0].toUpperCase();
    static value = (row: string) => row.slice(row.indexOf(':') + 1);

    first(property: string): string | undefined {
        return this.rows.find((row) => Card.property(row) === property);
    }

    replace(property: string, row: string): void {
        const index = this.rows.findIndex((existing) => Card.property(existing) === property);
        if (index === -1) {
            this.rows.push(row);
        } else {
            this.rows[index] = row;
        }
    }

    addUnique(property: string, params: string, value: string | undefined): void {
        if (!value?.trim()) return;
        const normalized = clean(value).toLowerCase();
        if (this.rows.some((row) => Card.property(row) === property && Card.value(row).trim().toLowerCase() === normalized)) return;
        this.rows.push(`${property}${params}:${clean(value)}`);
    }

    toString(): string {
        return this.rows.join('\n');
    }
}

export function mergeCompanyCard(vcard: string | null | undefined, data: CompanyCard): string {
    const card = new Card(vcard);
    if (data.name?.trim()) {
        card.replace('FN', `FN:${clean(data.name)}`);
        card.replace('ORG', `ORG:${clean(data.name)}`);
    }
    const address = (Object.keys(ADR) as (keyof typeof ADR)[]).filter((field) => data[field] !== undefined);
    if (address.length) {
        const existing = card.first('ADR');
        const parts = existing ? Card.value(existing).split(';') : [];
        while (parts.length < 7) parts.push('');
        for (const field of address) {
            parts[ADR[field]] = clean(field === 'country' ? data[field]!.toUpperCase() : data[field]!);
        }
        card.replace('ADR', `${existing ? existing.slice(0, existing.indexOf(':')) : 'ADR;type=work'}:${parts.join(';')}`);
    }
    card.addUnique('URL', ';type=work', data.website);
    card.addUnique('EMAIL', ';type=work', data.email);
    card.addUnique('TEL', ';type=voice,work', data.phone);
    return card.toString();
}

export function mergeContactCard(vcard: string | null | undefined, data: ContactCard): string {
    const card = new Card(vcard);
    if (data.title?.trim()) {
        card.replace('TITLE', `TITLE:${clean(data.title)}`);
    }
    card.addUnique('EMAIL', ';type=work', data.email);
    card.addUnique('TEL', ';type=voice,work', data.phone);
    card.addUnique('TEL', ';type=cell,work', data.mobile);
    return card.toString();
}
