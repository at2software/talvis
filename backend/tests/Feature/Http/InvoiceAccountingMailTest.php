<?php

namespace Tests\Feature\Http;

use App\Jobs\SendInvoiceToAccountingJob;
use App\Mail\InvoiceAccountingMail;
use App\Mail\InvoiceMail;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Param;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use ReflectionProperty;
use RuntimeException;
use Tests\TestCase;

#[Group('database')]
class InvoiceAccountingMailTest extends TestCase {
    use DatabaseTransactions;

    private const INBOX = 'belege@example.test';

    protected function setUp(): void {
        parent::setUp();
        (new ReflectionProperty(Param::class, 'paramCache'))->setValue(null, []);
        Storage::fake();
        Mail::fake();
        $clerk = User::factory()->create();
        $clerk->assignRole('invoicing');
        $this->actingAs($clerk);
        config(['app.talvis_debug' => false]);
    }
    private function invoice(): Invoice {
        $company = Company::factory()->create(['invoice_email' => 'kunde@example.test']);
        Storage::put('invoices/test.pdf', '%PDF-1.7');
        return Invoice::factory()->for($company)->create(['file_dir' => 'invoices/test.pdf', 'flags' => 0]);
    }
    public function test_sending_mails_the_pdf_and_records_when(): void {
        Param::put('ACCOUNTING_MAIL', self::INBOX);
        $invoice = $this->invoice();

        $this->postJson("/api/invoices/{$invoice->id}/accounting")->assertOk()->assertJsonPath('accounting_error', null);

        Mail::assertSent(InvoiceAccountingMail::class, fn ($mail) => $mail->hasTo(self::INBOX) && $mail->invoice->is($invoice));
        $invoice->refresh();
        $this->assertTrue((bool)$invoice->getFlag(Invoice::FLAG_SENT_TO_ACCOUNTING));
        $this->assertNotNull($invoice->accounting_sent_at);
    }
    public function test_sending_without_an_address_is_rejected(): void {
        Param::put('ACCOUNTING_MAIL', '');
        $invoice = $this->invoice();

        $this->postJson("/api/invoices/{$invoice->id}/accounting")->assertStatus(422);

        Mail::assertNothingSent();
    }
    public function test_a_failed_delivery_is_recorded_on_the_invoice(): void {
        $invoice = $this->invoice();

        (new SendInvoiceToAccountingJob($invoice))->failed(new RuntimeException('mailbox full'));

        $invoice->refresh();
        $this->assertSame('mailbox full', $invoice->accounting_error);
        $this->assertFalse((bool)$invoice->getFlag(Invoice::FLAG_SENT_TO_ACCOUNTING));
    }
    public function test_mailing_the_customer_forwards_to_accounting_only_when_enabled(): void {
        Param::put('ACCOUNTING_MAIL', self::INBOX);
        Param::put('ACCOUNTING_MAIL_ON_SEND', 0);
        $invoice = $this->invoice();

        $this->postJson("/api/invoices/{$invoice->id}/send-mail")->assertOk();
        Mail::assertSent(InvoiceMail::class);
        Mail::assertNotSent(InvoiceAccountingMail::class);

        Param::put('ACCOUNTING_MAIL_ON_SEND', 1);
        $this->postJson("/api/invoices/{$invoice->id}/send-mail")->assertOk();
        Mail::assertSent(InvoiceAccountingMail::class, 1);
    }
    public function test_the_index_can_list_invoices_not_yet_sent_to_accounting(): void {
        $open = $this->invoice();
        $sent = $this->invoice();
        $sent->setFlag(Invoice::FLAG_SENT_TO_ACCOUNTING);
        $sent->save();

        $ids = collect($this->getJson('/api/invoices?onlyNotSentToAccounting=true')->assertOk()->json('data'))->pluck('id');

        $this->assertContains($open->id, $ids);
        $this->assertNotContains($sent->id, $ids);
    }
    public function test_the_index_can_list_invoices_not_yet_sent_to_the_customer(): void {
        $unsent       = $this->invoice();
        $mailed       = $this->invoice();
        $mailed->sent = 1;
        $mailed->save();

        $ids = collect($this->getJson('/api/invoices?onlyUnsent=true')->assertOk()->json('data'))->pluck('id');

        $this->assertContains($unsent->id, $ids);
        $this->assertNotContains($mailed->id, $ids);
    }
}
