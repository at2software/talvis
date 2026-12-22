import { ContactListRecipientDto } from '@models/_core/api-response';
import { toAlpha3 } from '@constants/iso/iso3166-alpha3';
import { encodeCp1252 } from '@constants/cp1252';

/**
 * CSV import format of the DHL Online-Frankierung, built from `DHLCSVImport_de.xls`:
 * semicolon separated, CP1252, CRLF, a fixed column order, and at most 100 records per file.
 * Sender columns only have to appear in the first row — later rows inherit the last sender.
 */
export const DHL_MAX_ROWS = 100;
export const DHL_DEFAULT_COUNTRY = 'DEU';

const COLUMNS = [
    'SEND_NAME1', 'SEND_NAME2', 'SEND_STREET', 'SEND_HOUSENUMBER', 'SEND_PLZ', 'SEND_CITY', 'SEND_COUNTRY',
    'RECV_NAME1', 'RECV_NAME2', 'RECV_STREET', 'RECV_HOUSENUMBER', 'RECV_PLZ', 'RECV_CITY', 'RECV_COUNTRY',
    'PRODUCT', 'COUPON', 'SEND_EMAIL',
] as const;

// Maximum field lengths per the specification; longer content is cut by DHL on import anyway.
const LIMITS: Record<(typeof COLUMNS)[number], number> = {
    SEND_NAME1: 35, SEND_NAME2: 35, SEND_STREET: 35, SEND_HOUSENUMBER: 10, SEND_PLZ: 17, SEND_CITY: 35, SEND_COUNTRY: 3,
    RECV_NAME1: 35, RECV_NAME2: 35, RECV_STREET: 35, RECV_HOUSENUMBER: 10, RECV_PLZ: 17, RECV_CITY: 35, RECV_COUNTRY: 3,
    PRODUCT: 30, COUPON: 30, SEND_EMAIL: 70,
};

export interface DhlSender {
    name1: string;
    name2: string;
    street: string;
    housenumber: string;
    zip: string;
    city: string;
    country: string;
    email: string;
}

export interface DhlRow {
    key: string;
    name1: string;
    name2: string;
    street: string;
    housenumber: string;
    zip: string;
    city: string;
    country: string;
    /** No street, postal code or city — DHL rejects the record, so it is left out of the file. */
    incomplete: boolean;
    /** Street without a trailing number: exported, but DHL requires RECV_HOUSENUMBER. */
    missingHouseNumber: boolean;
}

export const EMPTY_SENDER = (): DhlSender => ({ name1: '', name2: '', street: '', housenumber: '', zip: '', city: '', country: DHL_DEFAULT_COUNTRY, email: '' });

export const senderComplete = (sender: DhlSender): boolean =>
    !!(sender.name1.trim() && sender.street.trim() && sender.housenumber.trim() && sender.zip.trim() && sender.city.trim() && sender.email.trim());

/**
 * Splits "Grüner Weg 10a" into street and house number. Handles ranges ("3-5"), suffixes ("10a",
 * "10 a") and house numbers in front of the street ("20 Rue de la Paix"). A street without any
 * number stays whole, which the caller flags rather than guesses around.
 */
export function splitHouseNumber(street: string): { street: string; housenumber: string } {
    const value = (street ?? '').trim().replace(/\s+/g, ' ');
    if (!value) return { street: '', housenumber: '' };

    const number = String.raw`\d+\s?[a-zA-Z]?(?:\s?[-/]\s?\d+\s?[a-zA-Z]?)?`;
    const trailing = value.match(new RegExp(`^(.*?)[\\s,]+(${number})\\.?$`));
    if (trailing) return { street: trailing[1].trim(), housenumber: trailing[2].replace(/\s/g, '') };

    const leading = value.match(new RegExp(`^(${number})[\\s,]+(.*)$`));
    if (leading) return { street: leading[2].trim(), housenumber: leading[1].replace(/\s/g, '') };

    return { street: value, housenumber: '' };
}

export function toDhlRows(recipients: ContactListRecipientDto[]): DhlRow[] {
    return recipients.map((recipient) => {
        const { street, housenumber } = splitHouseNumber(recipient.street);
        const name1 = recipient.company_name?.trim() || recipient.contact_name?.trim() || '';
        const person = recipient.company_contact_id ? recipient.contact_name?.trim() : '';
        const name2 = (person && person !== name1 ? person : recipient.extended?.trim()) || '';
        return {
            key: recipient.key,
            name1,
            name2,
            street,
            housenumber,
            zip: recipient.zip?.trim() ?? '',
            city: recipient.city?.trim() ?? '',
            country: toAlpha3(recipient.country, DHL_DEFAULT_COUNTRY),
            incomplete: !name1 || !street || !recipient.zip?.trim() || !recipient.city?.trim(),
            missingHouseNumber: !!street && !housenumber,
        };
    });
}

const field = (value: string, column: (typeof COLUMNS)[number]): string => {
    // A line break inside a field is invalid for the importer, so it collapses into a space.
    const clean = (value ?? '').replace(/[\r\n]+/g, ' ').trim().slice(0, LIMITS[column]);
    return /[";]/.test(clean) ? `"${clean.replace(/"/g, '""')}"` : clean;
};

/**
 * Builds the CSV body. The sender is written into the first row only, exactly like the template's
 * example sheet; every later row inherits it.
 */
export function buildDhlCsv(sender: DhlSender, rows: DhlRow[], product: string): string {
    const senderCells = (first: boolean): string[] =>
        first
            ? [
                  field(sender.name1, 'SEND_NAME1'),
                  field(sender.name2, 'SEND_NAME2'),
                  field(sender.street, 'SEND_STREET'),
                  field(sender.housenumber, 'SEND_HOUSENUMBER'),
                  field(sender.zip, 'SEND_PLZ'),
                  field(sender.city, 'SEND_CITY'),
                  field(sender.country || DHL_DEFAULT_COUNTRY, 'SEND_COUNTRY'),
              ]
            : ['', '', '', '', '', '', ''];

    const lines = rows.map((row, index) =>
        [
            ...senderCells(index === 0),
            field(row.name1, 'RECV_NAME1'),
            field(row.name2, 'RECV_NAME2'),
            field(row.street, 'RECV_STREET'),
            field(row.housenumber, 'RECV_HOUSENUMBER'),
            field(row.zip, 'RECV_PLZ'),
            field(row.city, 'RECV_CITY'),
            field(row.country, 'RECV_COUNTRY'),
            field(product, 'PRODUCT'),
            '',
            index === 0 ? field(sender.email, 'SEND_EMAIL') : '',
        ].join(';'),
    );

    return [COLUMNS.join(';'), ...lines].join('\r\n') + '\r\n';
}

export const dhlCsvBlob = (csv: string): Blob => new Blob([encodeCp1252(csv)], { type: 'text/csv;charset=windows-1252' });
