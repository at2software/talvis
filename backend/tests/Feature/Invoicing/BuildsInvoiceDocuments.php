<?php

namespace Tests\Feature\Invoicing;

use App\Models\Company;
use App\Models\InvoiceItem;
use App\Models\Param;
use App\Models\Project;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use horstoeko\zugferd\ZugferdDocumentPdfReaderExt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use ReflectionProperty;
use Smalot\PdfParser\Parser;

trait BuildsInvoiceDocuments {
    private const SMALL_BUSINESS_NOTE = 'Steuerfreier Umsatz nach § 19 Abs. 1 UStG';

    private function setUpSender(array $overrides = []): void {
        Storage::fake();
        (new ReflectionProperty(Param::class, 'paramCache'))->setValue(null, []);
        Company::updateMe([
            'name'   => 'Erika Beispiel', 'street' => 'Atelierweg 5', 'zip' => '10115', 'city' => 'Berlin', 'country' => 'DE',
            'email'  => 'erika@example.com', 'phone' => '+49 30 1234567', 'iban' => 'DE89370400440532013000', 'bic' => 'COBADEFFXXX',
            'tax_id' => '12/345/67890', 'vat_id' => 'DE123456789', 'owners' => 'Erika Beispiel', 'legal_form' => '', 'trade_name' => '',
            ...$overrides,
        ]);
        foreach (['INVOICE_SMALL_BUSINESS' => 0, 'INVOICE_DEFAULT_VAT' => 19, 'INVOICE_NO_PREFIX' => 'T-', 'INVOICE_NO_CURRENT' => 4711] as $key => $value) {
            Param::put($key, $value);
        }
        $clerk = User::factory()->create();
        $clerk->syncRoles(['admin']);
        $this->actingAs($clerk);
    }
    private function becomeSmallBusiness(): void {
        Company::updateMe([...Company::senderData(), 'vat_id' => '', 'legal_form' => 'Einzelunternehmen']);
        Param::put('INVOICE_SMALL_BUSINESS', 1);
    }
    private function customer(string $country = 'DE', ?string $vatId = null, string $language = 'de'): Company {
        return Company::factory()->create([
            'vcard'         => "FN:Kundin GmbH\nORG:Kundin GmbH\nADR;TYPE=work:;;Hauptstr. 1;Musterstadt;;12345;$country\nEMAIL:rechnung@example.org\nX-LANG:$language",
            'vat_id'        => $vatId,
            'invoice_email' => 'rechnung@example.org',
        ]);
    }
    private function openItem(Company|Project $parent, float $net = 100, float $vatRate = 19): InvoiceItem {
        return InvoiceItem::factory()->net($net)->create([
            'text'                                                   => 'Gestaltung', 'vat_rate' => $vatRate, 'stage' => 0, 'position' => 1,
            $parent instanceof Project ? 'project_id' : 'company_id' => $parent->id,
        ])->refresh();
    }
    private function pdfText(TestResponse|string $pdf): string {
        $text = (new Parser)->parseContent($pdf instanceof TestResponse ? $pdf->getContent() : $pdf)->getText();
        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }
    private function invoiceXml(TestResponse|string $pdf): DOMXPath {
        $document = new DOMDocument;
        $document->loadXML(ZugferdDocumentPdfReaderExt::getInvoiceDocumentContentFromContent($pdf instanceof TestResponse ? $pdf->getContent() : $pdf));
        return new DOMXPath($document);
    }
    private function xmlValue(DOMXPath $xml, string $path): string {
        return trim((string)$xml->evaluate("string($path)"));
    }
}
