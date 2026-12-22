import '@app/nx/nx.static';
import { Component } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { renderComponent } from '@testing/component-test';
import { Company } from '@models/company/company.model';
import { GlobalService } from '@models/global.service';
import { InvoiceItem } from '@models/invoice/invoice-item.model';
import { Product } from '@models/product/product.model';
import { defaultVatRate, isSmallBusiness } from './vat';

@Component({ template: '' })
class HostComponent {}

const withSettings = (settings: Record<string, unknown>) => {
    renderComponent(HostComponent);
    TestBed.inject(GlobalService).settings = settings;
};
const domestic = () => Company.fromJson({ id: '1', needs_vat_handling: true, is_domestic: true });
const reverseCharge = () => Company.fromJson({ id: '2', needs_vat_handling: true, is_domestic: false, vat_id: 'FR12345678901' });

describe('default VAT rate', () => {
    it.each([
        [{ INVOICE_DEFAULT_VAT: 7 }, 7],
        [{ INVOICE_DEFAULT_VAT: '7' }, 7],
        [{ INVOICE_DEFAULT_VAT: 0 }, 0],
        [{ INVOICE_DEFAULT_VAT: '0' }, 0],
        [{ INVOICE_DEFAULT_VAT: '' }, 19],
        [{}, 19],
        [{ INVOICE_DEFAULT_VAT: 19, INVOICE_SMALL_BUSINESS: 1 }, 0],
    ])('%o gives %d', (settings, expected) => {
        withSettings(settings);
        expect(defaultVatRate()).toBe(expected);
        expect(domestic().vatRate()).toBe(expected);
        expect(new InvoiceItem().vat_rate).toBe(expected);
    });

    it('stays zero for reverse charge customers', () => {
        withSettings({ INVOICE_DEFAULT_VAT: 19 });
        expect(reverseCharge().vatRate()).toBe(0);
    });

    it.each([[0, false], ['0', false], [undefined, false], [1, true], ['1', true]])('reads the small business switch %s as %s', (value, expected) => {
        withSettings({ INVOICE_SMALL_BUSINESS: value });
        expect(isSmallBusiness()).toBe(expected);
    });
});

describe('small business invoice items', () => {
    const product = () => Product.fromJson({ id: '3', name: 'Workshop', time_based: 0, invoice_items: [{ id: '4', text: 'Workshop', price: 100, vat_rate: 19 }] });

    it('take no VAT from product templates', () => {
        withSettings({ INVOICE_SMALL_BUSINESS: 1 });
        const item = new InvoiceItem();
        item.applyProduct(product(), domestic());
        expect(item.vat_rate).toBe(0);
        expect(item.price).toBe(100);
    });

    it('keep the template rate for regular taxation', () => {
        withSettings({ INVOICE_DEFAULT_VAT: 7 });
        const item = new InvoiceItem();
        item.applyProduct(product(), domestic());
        expect(item.vat_rate).toBe(19);
    });

    it('are implausible with VAT and plausible without', () => {
        withSettings({ INVOICE_SMALL_BUSINESS: 1 });
        expect(InvoiceItem.fromJson({ vat_rate: 19 }).hasImplausibleVat(domestic())).toBeTruthy();
        expect(InvoiceItem.fromJson({ vat_rate: 0 }).hasImplausibleVat(domestic())).toBeFalsy();
    });

    it('without VAT stay suspicious for regular taxation', () => {
        withSettings({ INVOICE_DEFAULT_VAT: 19 });
        expect(InvoiceItem.fromJson({ vat_rate: 0 }).hasImplausibleVat(domestic())).toBeTruthy();
    });
});
