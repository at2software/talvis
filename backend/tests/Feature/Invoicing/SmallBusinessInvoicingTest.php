<?php

namespace Tests\Feature\Invoicing;

use App\Actions\CancelInvoiceAction;
use App\Actions\CreateInvoiceAction;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Param;
use App\Models\Product;
use App\Models\Project;
use horstoeko\zugferd\codelists\ZugferdInvoiceType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('database')]
class SmallBusinessInvoicingTest extends TestCase {
    use BuildsInvoiceDocuments;
    use DatabaseTransactions;

    private const TAX         = '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax';
    private const LINE_TAX    = '//ram:IncludedSupplyChainTradeLineItem//ram:ApplicableTradeTax';
    private const GRAND_TOTAL = '//ram:GrandTotalAmount';

    protected function setUp(): void {
        parent::setUp();
        $this->setUpSender();
    }
    private function latestInvoiceOf(Company $company): Invoice {
        return Invoice::where('company_id', $company->id)->latest('id')->firstOrFail();
    }
    private function issueDirectly(Company $company): string {
        [, $pdf] = app(CreateInvoiceAction::class)->execute($company->preparedInvoiceItems()->get(), 'Rechnung', '', '', $company, ZugferdInvoiceType::INVOICE);
        return $pdf;
    }
    public function test_small_business_invoice_states_one_total_and_the_exemption(): void {
        $this->becomeSmallBusiness();
        $company = $this->customer();
        $this->openItem($company);

        $response = $this->get("/api/companies/{$company->id}/invoice")->assertOk();

        $text = $this->pdfText($response);
        $this->assertStringContainsString('Gesamtbetrag', $text);
        $this->assertStringContainsString('100,00', $text);
        $this->assertStringContainsString(self::SMALL_BUSINESS_NOTE, $text);
        foreach (['Netto', 'Brutto', 'MwSt', '①', '119,00'] as $unwanted) {
            $this->assertStringNotContainsStringIgnoringCase($unwanted, $text);
        }

        $xml = $this->invoiceXml($response);
        $this->assertSame('E', $this->xmlValue($xml, self::TAX.'/ram:CategoryCode'));
        $this->assertSame('E', $this->xmlValue($xml, self::LINE_TAX.'/ram:CategoryCode'));
        $this->assertStringContainsString('§ 19', $this->xmlValue($xml, self::TAX.'/ram:ExemptionReason'));
        $this->assertSame('', $this->xmlValue($xml, self::TAX.'/ram:ExemptionReasonCode'));
        $this->assertEquals(0, $this->xmlValue($xml, self::TAX.'/ram:RateApplicablePercent'));
        $this->assertEquals(100, $this->xmlValue($xml, self::GRAND_TOTAL));
        $this->assertSame('', $this->xmlValue($xml, '//ram:SellerTradeParty//ram:ID[@schemeID="VA"]'));
        $this->assertSame('12/345/67890', $this->xmlValue($xml, '//ram:SellerTradeParty//ram:ID[@schemeID="FC"]'));

        $invoice = $this->latestInvoiceOf($company);
        $this->assertSame('E', $invoice->vat_category);
        $this->assertEquals(0, $invoice->invoiceItems->first()->vat_rate);
    }
    public function test_small_business_cancellation_mirrors_the_exempt_invoice(): void {
        $this->becomeSmallBusiness();
        $company = $this->customer();
        $this->openItem($company);
        $this->get("/api/companies/{$company->id}/invoice?service_from=2026-11-02&service_to=2026-11-20")->assertOk();
        $invoice = $this->latestInvoiceOf($company);
        Param::put('INVOICE_SMALL_BUSINESS', 0);

        [$pdf] = app(CancelInvoiceAction::class)->execute($invoice);

        $text = $this->pdfText($pdf);
        $this->assertStringContainsString('Gesamtbetrag', $text);
        $this->assertStringContainsString('-100,00', $text);
        $this->assertStringContainsString(self::SMALL_BUSINESS_NOTE, $text);
        $this->assertStringContainsString('02.11.2026 – 20.11.2026', $text);
        $xml = $this->invoiceXml($pdf);
        $this->assertSame('E', $this->xmlValue($xml, self::TAX.'/ram:CategoryCode'));
        $this->assertEquals(-100, $this->xmlValue($xml, self::GRAND_TOTAL));
        $this->assertSame($invoice->name, $this->xmlValue($xml, '//ram:InvoiceReferencedDocument/ram:IssuerAssignedID'));
        $this->assertSame('E', $this->latestInvoiceOf($company)->vat_category);
    }
    public function test_cancelling_a_taxed_invoice_keeps_its_vat_after_switching_to_small_business(): void {
        $company = $this->customer();
        $this->openItem($company);
        $this->get("/api/companies/{$company->id}/invoice")->assertOk();
        $invoice = $this->latestInvoiceOf($company);
        Invoice::whereKey($invoice->id)->update(['vat_category' => null]);
        $this->becomeSmallBusiness();

        [$pdf] = app(CancelInvoiceAction::class)->execute($invoice->fresh());

        $this->assertStringNotContainsString(self::SMALL_BUSINESS_NOTE, $this->pdfText($pdf));
        $xml = $this->invoiceXml($pdf);
        $this->assertSame('S', $this->xmlValue($xml, self::TAX.'/ram:CategoryCode'));
        $this->assertEquals(-119, $this->xmlValue($xml, self::GRAND_TOTAL));
    }
    public function test_small_business_quote_states_one_total_and_the_exemption(): void {
        $this->becomeSmallBusiness();
        $project = Project::factory()->create(['company_id' => $this->customer()->id]);
        InvoiceItem::withoutEvents(fn () => $this->openItem($project));

        $text = $this->pdfText($this->get("/api/projects/{$project->id}/pdf")->assertOk());

        $this->assertStringContainsString('Gesamtbetrag', $text);
        $this->assertStringContainsString(self::SMALL_BUSINESS_NOTE, $text);
        foreach (['Netto', 'Brutto', 'MwSt', '①', '119,00'] as $unwanted) {
            $this->assertStringNotContainsStringIgnoringCase($unwanted, $text);
        }
    }
    public function test_small_business_draft_shows_the_same_tax_treatment(): void {
        $this->becomeSmallBusiness();
        $company = $this->customer();
        InvoiceItem::withoutEvents(fn () => $this->openItem($company));

        $text = $this->pdfText($this->get("/api/companies/{$company->id}/invoice?draft=1")->assertOk());

        $this->assertStringContainsString(self::SMALL_BUSINESS_NOTE, $text);
        $this->assertStringNotContainsString('119,00', $text);
    }
    public function test_small_business_items_never_carry_vat_but_product_templates_keep_their_rate(): void {
        $this->becomeSmallBusiness();
        $company  = $this->customer();
        $product  = Product::create(['name' => 'Workshop']);
        $template = InvoiceItem::factory()->net(100)->create(['product_id' => $product->id, 'vat_rate' => 19]);
        $item     = $this->openItem($company);

        $this->assertEquals(0, $item->vat_rate);
        $this->assertEquals(100, $item->gross);
        $this->assertEquals(19, $template->fresh()->vat_rate);

        $this->putJson("/api/invoice_items/{$item->id}", ['vat_rate' => 19])->assertSuccessful();
        $this->assertEquals(0, $item->fresh()->vat_rate);
    }
    public function test_already_invoiced_items_keep_their_vat(): void {
        $invoice = Invoice::factory()->for($this->customer())->create();
        $item    = InvoiceItem::factory()->net(100)->create(['invoice_id' => $invoice->id, 'vat_rate' => 19]);
        $this->becomeSmallBusiness();

        InvoiceItem::withoutVat([$item->fresh()]);
        $item->fresh()->update(['text' => 'Korrektur']);

        $this->assertEquals(19, $item->fresh()->vat_rate);
    }
    public function test_regular_invoice_still_shows_net_vat_and_gross(): void {
        $company = $this->customer();
        $this->openItem($company);

        $response = $this->get("/api/companies/{$company->id}/invoice")->assertOk();

        $text = $this->pdfText($response);
        $this->assertStringContainsString('119,00', $text);
        $this->assertStringContainsString('19,00', $text);
        $this->assertStringNotContainsString('Gesamtbetrag', $text);
        $this->assertStringNotContainsString('§ 19', $text);
        $xml = $this->invoiceXml($response);
        $this->assertSame('S', $this->xmlValue($xml, self::TAX.'/ram:CategoryCode'));
        $this->assertEquals(19, $this->xmlValue($xml, self::TAX.'/ram:RateApplicablePercent'));
        $this->assertEquals(119, $this->xmlValue($xml, self::GRAND_TOTAL));
        $this->assertSame('DE123456789', $this->xmlValue($xml, '//ram:SellerTradeParty//ram:ID[@schemeID="VA"]'));
        $this->assertSame('S', $this->latestInvoiceOf($company)->vat_category);
    }
    public function test_reverse_charge_is_unchanged_and_wins_over_the_small_business_exemption(): void {
        $company = $this->customer('FR', 'FR12345678901');
        foreach ([0, 1] as $smallBusiness) {
            Param::put('INVOICE_SMALL_BUSINESS', $smallBusiness);
            $this->openItem($company, vatRate: 0);

            $pdf = $this->issueDirectly($company);

            $xml = $this->invoiceXml($pdf);
            $this->assertSame('AE', $this->xmlValue($xml, self::TAX.'/ram:CategoryCode'));
            $this->assertSame('VATEX-EU-AE', $this->xmlValue($xml, self::TAX.'/ram:ExemptionReasonCode'));
            $text = $this->pdfText($pdf);
            $this->assertStringContainsString('FR12345678901', $text);
            $this->assertStringContainsString('DE123456789', $text);
            $this->assertStringNotContainsString(self::SMALL_BUSINESS_NOTE, $text);
            InvoiceItem::where('company_id', $company->id)->delete();
        }
    }
    public function test_supplies_outside_the_tax_scope_are_unchanged_for_both_regimes(): void {
        $company = $this->customer('CH');
        foreach ([0, 1] as $smallBusiness) {
            Param::put('INVOICE_SMALL_BUSINESS', $smallBusiness);
            $this->openItem($company, vatRate: 0);

            $xml = $this->invoiceXml($this->issueDirectly($company));

            $this->assertSame('O', $this->xmlValue($xml, self::TAX.'/ram:CategoryCode'));
            $this->assertSame('VATEX-EU-O', $this->xmlValue($xml, self::TAX.'/ram:ExemptionReasonCode'));
            InvoiceItem::where('company_id', $company->id)->delete();
        }
    }
    public function test_the_service_period_reaches_pdf_xml_and_record(): void {
        $company = $this->customer();
        $this->openItem($company);

        $response = $this->get("/api/companies/{$company->id}/invoice?service_from=2026-11-02&service_to=2026-11-20")->assertOk();

        $this->assertStringContainsString('Leistungszeitraum 02.11.2026 – 20.11.2026', $this->pdfText($response));
        $xml = $this->invoiceXml($response);
        $this->assertSame('20261102', $this->xmlValue($xml, '//ram:BillingSpecifiedPeriod/ram:StartDateTime'));
        $this->assertSame('20261120', $this->xmlValue($xml, '//ram:BillingSpecifiedPeriod/ram:EndDateTime'));
        $invoice = $this->latestInvoiceOf($company);
        $this->assertSame(['2026-11-02', '2026-11-20'], [$invoice->service_from->format('Y-m-d'), $invoice->service_to->format('Y-m-d')]);
    }
    public function test_a_single_service_day_is_the_delivery_date_and_defaults_to_today(): void {
        $company = $this->customer();
        $this->openItem($company);
        $draft = $this->get("/api/companies/{$company->id}/invoice?draft=1&service_from=2026-11-02")->assertOk();
        $this->assertStringContainsString('Leistungsdatum 02.11.2026', $this->pdfText($draft));

        $response = $this->get("/api/companies/{$company->id}/invoice")->assertOk();
        $this->assertStringContainsString('Leistungsdatum '.now()->format('d.m.Y'), $this->pdfText($response));
        $this->assertSame(now()->format('Ymd'), $this->xmlValue($this->invoiceXml($response), '//ram:ActualDeliverySupplyChainEvent//udt:DateTimeString'));
    }
    public function test_a_missing_phone_number_does_not_block_invoicing(): void {
        Param::put('ME_PHONE', '');
        $company = $this->customer();
        $this->openItem($company);

        $this->get("/api/companies/{$company->id}/invoice")->assertOk();
    }
    public function test_an_inverted_service_period_is_rejected(): void {
        $company = $this->customer();
        $this->openItem($company);

        $this->getJson("/api/companies/{$company->id}/invoice?service_from=2026-11-20&service_to=2026-11-02")->assertUnprocessable();
        $this->assertSame(0, Invoice::where('company_id', $company->id)->count());
    }
}
