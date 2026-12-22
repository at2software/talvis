import { ContactListRecipientDto } from '@models/_core/api-response';
import { DhlSender, buildDhlCsv, splitHouseNumber, toDhlRows } from '@models/contact-list/dhl-csv';
import { encodeCp1252 } from '@constants/cp1252';

const recipient = (overrides: Partial<ContactListRecipientDto> = {}): ContactListRecipientDto => ({
    key: 'c1',
    source: 'rule',
    is_excluded: false,
    company_id: 1,
    company_contact_id: 2,
    company_name: 'Mustermann GmbH',
    customer_number: '1000',
    salutation: 'Herr',
    first_name: 'Max',
    last_name: 'Mustermann',
    contact_name: 'Max Mustermann',
    email: 'max@example.com',
    street: 'Grüner Weg 10',
    extended: '',
    zip: '53175',
    city: 'Bonn',
    country: 'DE',
    language: 'de',
    address: ['Mustermann GmbH'],
    suppression: null,
    is_suppressed: false,
    ...overrides,
});

const sender = (): DhlSender => ({
    name1: 'Selma Sender',
    name2: 'DHL Online Frankierung',
    street: 'Charles-de-Gaulle-Str.',
    housenumber: '20',
    zip: '53113',
    city: 'Bonn',
    country: 'DEU',
    email: 'selma.sender@domain.de',
});

describe('splitHouseNumber', () => {
    it.each([
        ['Grüner Weg 10', 'Grüner Weg', '10'],
        ['Charles-de-Gaulle-Str. 20', 'Charles-de-Gaulle-Str.', '20'],
        ['Hauptstraße 10a', 'Hauptstraße', '10a'],
        ['Hauptstraße 10 a', 'Hauptstraße', '10a'],
        ['Am Markt 3-5', 'Am Markt', '3-5'],
        ['Musterweg 12/3', 'Musterweg', '12/3'],
        ['Bundeskanzlerplatz, 2', 'Bundeskanzlerplatz', '2'],
        ['20 Rue de la Paix', 'Rue de la Paix', '20'],
    ])('splits %s', (input, street, housenumber) => {
        expect(splitHouseNumber(input)).toEqual({ street, housenumber });
    });

    it('keeps a street without a number whole', () => {
        expect(splitHouseNumber('Postfach')).toEqual({ street: 'Postfach', housenumber: '' });
    });

    it('survives an empty street', () => {
        expect(splitHouseNumber('')).toEqual({ street: '', housenumber: '' });
    });
});

describe('toDhlRows', () => {
    it('puts the company into NAME1 and the contact into NAME2', () => {
        const [row] = toDhlRows([recipient()]);
        expect(row.name1).toBe('Mustermann GmbH');
        expect(row.name2).toBe('Max Mustermann');
        expect(row.street).toBe('Grüner Weg');
        expect(row.housenumber).toBe('10');
        expect(row.country).toBe('DEU');
        expect(row.incomplete).toBe(false);
    });

    it('falls back to the address extension when the row is a company address', () => {
        const [row] = toDhlRows([recipient({ company_contact_id: null, extended: 'Hinterhof' })]);
        expect(row.name2).toBe('Hinterhof');
    });

    it('defaults an unknown country to DEU and flags a missing house number', () => {
        const [row] = toDhlRows([recipient({ country: '', street: 'Postfach' })]);
        expect(row.country).toBe('DEU');
        expect(row.missingHouseNumber).toBe(true);
    });

    it('maps alpha-2 countries to alpha-3', () => {
        expect(toDhlRows([recipient({ country: 'NL' })])[0].country).toBe('NLD');
    });

    it('flags a row without street, postal code or city as incomplete', () => {
        expect(toDhlRows([recipient({ street: '', zip: '', city: '' })])[0].incomplete).toBe(true);
    });
});

describe('buildDhlCsv', () => {
    const rows = toDhlRows([recipient(), recipient({ key: 'c2', company_name: 'Sciosense B.V.', contact_name: 'Frank Lemke', street: 'High Tech Campus 10', zip: '5656 AE', city: 'Eindhoven', country: 'NL' })]);

    it('writes the documented header in the documented order', () => {
        const [header] = buildDhlCsv(sender(), rows, '').split('\r\n');
        expect(header).toBe('SEND_NAME1;SEND_NAME2;SEND_STREET;SEND_HOUSENUMBER;SEND_PLZ;SEND_CITY;SEND_COUNTRY;RECV_NAME1;RECV_NAME2;RECV_STREET;RECV_HOUSENUMBER;RECV_PLZ;RECV_CITY;RECV_COUNTRY;PRODUCT;COUPON;SEND_EMAIL');
    });

    it('writes the sender into the first row only', () => {
        const [, first, second] = buildDhlCsv(sender(), rows, 'PAECK').split('\r\n');
        expect(first.startsWith('Selma Sender;DHL Online Frankierung;Charles-de-Gaulle-Str.;20;53113;Bonn;DEU;')).toBe(true);
        expect(first.endsWith(';PAECK;;selma.sender@domain.de')).toBe(true);
        expect(second.startsWith(';;;;;;;Sciosense B.V.;Frank Lemke;High Tech Campus;10;5656 AE;Eindhoven;NLD;PAECK;;')).toBe(true);
    });

    it('quotes a field containing the separator and doubles inner quotes', () => {
        const csv = buildDhlCsv(sender(), toDhlRows([recipient({ company_name: 'A; B "C"' })]), '');
        expect(csv).toContain('"A; B ""C"""');
    });

    it('collapses line breaks, which the importer rejects', () => {
        const csv = buildDhlCsv(sender(), toDhlRows([recipient({ company_name: 'Line\nBreak' })]), '');
        expect(csv).toContain('Line Break');
        expect(csv.split('\r\n')).toHaveLength(3);
    });

    it('cuts a field to its documented maximum length', () => {
        const csv = buildDhlCsv(sender(), toDhlRows([recipient({ company_name: 'x'.repeat(50) })]), '');
        expect(csv).toContain('x'.repeat(35) + ';');
        expect(csv).not.toContain('x'.repeat(36));
    });
});

describe('encodeCp1252', () => {
    it('encodes umlauts as single CP1252 bytes', () => {
        expect(Array.from(encodeCp1252('Grüner Weg'))).toEqual([71, 114, 252, 110, 101, 114, 32, 87, 101, 103]);
    });

    it('maps the 0x80 block', () => {
        expect(Array.from(encodeCp1252('€–’'))).toEqual([0x80, 0x96, 0x92]);
    });

    it('strips diacritics that CP1252 cannot carry and keeps the ones it can', () => {
        // ó is CP1252 0xF3 and survives; č and ź have no byte, Ł carries no combining mark at all.
        expect(new TextDecoder('windows-1252').decode(encodeCp1252('Čačak Łódź'))).toBe('Cacak Lódz');
    });

    it('falls back to a question mark for unmappable characters', () => {
        expect(Array.from(encodeCp1252('東'))).toEqual([0x3f]);
    });
});
