<?php

namespace Tests\Feature\Invoicing;

use App\Models\Company;
use App\Models\CompanyContact;
use App\Models\Contact;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceReminder;
use App\Models\Param;
use App\Support\Letterhead;
use App\Support\Salutation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use ReflectionProperty;
use Tests\TestCase;

#[Group('database')]
class DocumentPersonalizationTest extends TestCase {
    use BuildsInvoiceDocuments;
    use DatabaseTransactions;

    private const CLASSIC = 'Sehr geehrte[r] [salutation] [familyName],';

    protected function setUp(): void {
        parent::setUp();
        $this->setUpSender();
    }
    private function contactOf(Company $company, string $name = 'Müller;Max;;;', ?string $gender = 'M'): CompanyContact {
        $contact = Contact::forceCreate(['vcard' => "N:$name\nFN:Max Müller".($gender ? "\nGENDER:$gender" : '')]);
        $link    = CompanyContact::forceCreate(['company_id' => $company->id, 'contact_id' => $contact->id, 'vcard' => '']);
        $company->forceFill(['default_contact_id' => $link->id])->save();
        $company->refresh();
        return $link;
    }
    public function test_an_invoice_to_a_company_addresses_its_contact_person(): void {
        $company = $this->customer();
        $this->contactOf($company);

        $this->assertSame('Sehr geehrter Herr Müller,', Document::personalized(self::CLASSIC, $company, [], false));
        $this->assertSame('Sehr geehrter Herr Müller,', Document::personalized('[salutationLine],', $company, [], false));
    }
    public function test_a_company_without_contact_is_greeted_neutrally(): void {
        $company = $this->customer();

        $this->assertSame('Sehr geehrte Damen und Herren,', Document::personalized(self::CLASSIC, $company, [], false));
        $this->assertSame('Sehr geehrte Damen und Herren,', Document::personalized('Sehr geehrte[r]&nbsp;[salutation]&nbsp;[familyName],', $company, [], false));
        $this->assertSame('Dear Sir or Madam,', Document::personalized('Dear [salutation] [familyName],', $this->customer(language: 'en'), [], false));
        $this->assertSame('Zu Händen ', Document::personalized('Zu Händen [firstName]', $company, [], false));
    }
    public function test_a_contact_without_gender_is_greeted_by_full_name(): void {
        $company = $this->customer();
        $this->contactOf($company, 'Müller;Xq;;;', null);

        $this->assertSame('Guten Tag Xq Müller,', Document::personalized(self::CLASSIC, $company, [], false));
    }
    public function test_informal_greetings_use_the_first_name(): void {
        $contact = $this->contactOf($this->customer(), gender: 'F');

        $this->assertSame('Liebe Max', Salutation::line($contact, 'de', 'informal'));
        $this->assertSame('Hallo', Salutation::line(null, 'de', 'informal'));
    }
    public function test_generated_invoices_contain_no_open_placeholders(): void {
        $company = $this->customer();
        $this->openItem($company);
        Param::put('INVOICE_PREFIX', [['language' => 'de', 'formality' => 'formal', 'text' => '<p>'.self::CLASSIC.'</p>[firstName]']]);

        $text = $this->pdfText($this->get("/api/companies/{$company->id}/invoice")->assertOk());

        $this->assertStringContainsString('Sehr geehrte Damen und Herren', $text);
        $this->assertDoesNotMatchRegularExpression('/\[(salutation|firstName|familyName|r|salutationLine)\]/', $text);
    }
    public function test_reminders_ship_with_a_text_and_address_the_contact_person(): void {
        Param::whereIn('key', ['INVOICE_M1_PREFIX', 'INVOICE_M1_SUFFIX'])->delete();
        (new ReflectionProperty(Param::class, 'paramCache'))->setValue(null, []);
        $company = $this->customer();
        $this->contactOf($company);
        $invoice = Invoice::factory()->for($company)->create(['due_at' => now()->subDays(20)]);
        InvoiceItem::factory()->net(100)->create(['invoice_id' => $invoice->id, 'vat_rate' => 19]);

        $reminder = InvoiceReminder::createForInvoice($invoice->fresh());

        $text = $this->pdfText(Storage::get($reminder->file_dir));
        $this->assertStringContainsString('Sehr geehrter Herr Müller', $text);
        $this->assertStringContainsString('noch keinen Zahlungseingang', $text);
        $this->assertDoesNotMatchRegularExpression('/\[[a-zA-Z+-]+\]/', $text);
    }

    #[DataProvider('addresses')]
    public function test_the_country_is_named_in_the_document_language(string $country, string $language, ?string $expected): void {
        $lines = array_values(Document::getDin5008Address($this->customer($country, language: $language), false));

        $this->assertSame($expected ?? '12345 Musterstadt', end($lines));
        $this->assertContains('Hauptstr. 1', $lines);
    }

    public static function addresses(): array {
        return [
            'domestic address omits the country'       => ['DE', 'de', null],
            'domestic address omits it in english too' => ['DE', 'en', null],
            'austria in german'                        => ['AT', 'de', 'ÖSTERREICH'],
            'austria in english'                       => ['AT', 'en', 'AUSTRIA'],
            'country without its own format'           => ['PT', 'de', 'PORTUGAL'],
            'greece in german'                         => ['GR', 'de', 'GRIECHENLAND'],
            'united states'                            => ['US', 'de', 'USA'],
            'great britain in german'                  => ['GB', 'de', 'GROSSBRITANNIEN'],
            'unknown code'                             => ['QX', 'de', '--QX--'],
        ];
    }
    public function test_empty_block_rows_are_dropped(): void {
        $this->assertSame('', Document::pdfBlockRow('Tel', ''));
        $this->assertSame('', Document::pdfBlockRow('Tel', null));
        $this->assertSame('', Document::pdfBlockRow('Tel', '&nbsp;'));
        $this->assertStringContainsString('0', Document::pdfBlockRow('Rabatt', '0'));
    }

    #[DataProvider('stylesheetUrls')]
    public function test_only_relative_stylesheet_urls_are_prefixed(string $url, string $expected): void {
        $this->assertStringContainsString("src: $expected;", Letterhead::render('<head></head>', "@font-face { src: $url; }"));
    }

    public static function stylesheetUrls(): array {
        $keep = fn (string $url) => [$url, $url];
        return [
            'relative'                => ['url(font.ttf)', 'url(pdf/font.ttf)'],
            'relative, single quotes' => ["url('font.ttf')", "url('pdf/font.ttf')"],
            'relative, double quotes' => ['url( "font.ttf")', 'url("pdf/font.ttf")'],
            'data uri'                => $keep('url(data:font/ttf;base64,AAEAAA)'),
            'data uri, double quotes' => $keep('url("data:font/ttf;base64,AAEAAA")'),
            'data uri, single quotes' => $keep("url('data:font/ttf;base64,AAEAAA')"),
            'https, double quotes'    => $keep('url("https://example.com/font.ttf")'),
            'file scheme'             => $keep("url('file:///fonts/font.ttf')"),
            'root relative'           => $keep('url("/fonts/font.ttf")'),
            'fragment'                => $keep("url('#gradient')"),
        ];
    }
    public function test_a_sole_proprietor_is_the_owner_and_shows_the_trade_name(): void {
        Company::updateMe([...Company::senderData(), 'legal_form' => 'Einzelunternehmen', 'trade_name' => 'Studio Farbklang']);

        $tokens = Letterhead::tokens();
        $this->assertSame('Erika Beispiel', $tokens['companyName']);
        $this->assertSame('Studio Farbklang', $tokens['companyTradeName']);
        $this->assertStringContainsString('Inhaber: Erika Beispiel', $tokens['companyRegistration']);
        $this->assertStringStartsWith('Studio Farbklang | Erika Beispiel', $tokens['senderAddress']);
    }
    public function test_a_limited_company_keeps_its_managing_directors(): void {
        Company::updateMe([...Company::senderData(), 'legal_form' => 'GmbH']);

        $tokens = Letterhead::tokens();
        $this->assertSame('Erika Beispiel GmbH', $tokens['companyName']);
        $this->assertStringContainsString(__('pdf.company_owners', [], 'de').': Erika Beispiel', $tokens['companyRegistration']);
    }
    public function test_changing_the_legal_form_replaces_the_former_suffix(): void {
        Company::updateMe([...Company::senderData(), 'legal_form' => 'GmbH']);
        Company::updateMe([...Company::senderData(), 'legal_form' => 'Einzelunternehmen']);

        $this->assertSame('Erika Beispiel', Company::myName());
    }
}
