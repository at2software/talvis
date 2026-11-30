<?php

namespace Tests\Feature\Http;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;
use ZipArchive;

#[Group('database')]
class InvoiceArchiveExportTest extends TestCase {
    use DatabaseTransactions;

    protected function setUp(): void {
        parent::setUp();
        Storage::fake();
        $clerk = User::factory()->create();
        $clerk->assignRole('invoicing');
        $this->actingAs($clerk);
    }
    private function invoice(string $name, string $createdAt, bool $withPdf = true): Invoice {
        $company = Company::factory()->create(['customer_number' => 'K-'.$name]);
        $file    = $withPdf ? "invoices/$name.pdf" : null;
        if ($file) {
            Storage::put($file, "%PDF $name");
        }
        $invoice = Invoice::factory()->for($company)->create(['name' => $name, 'file_dir' => $file, 'created_at' => $createdAt]);
        InvoiceItem::factory()->net(100)->create(['invoice_id' => $invoice->id, 'company_id' => $company->id, 'vat_rate' => 19]);
        return $invoice->refresh();
    }
    private function unzip(string $content): ZipArchive {
        $path = tempnam(sys_get_temp_dir(), 'test');
        file_put_contents($path, $content);
        $zip = new ZipArchive;
        $zip->open($path);
        return $zip;
    }
    public function test_archive_holds_the_period_pdfs_and_an_overview(): void {
        $this->invoice('ZT-0001', '2026-10-05 10:00:00');
        $this->invoice('ZT-0002', '2026-10-31 23:00:00', withPdf: false);
        $this->invoice('ZT-0003', '2026-11-01 08:00:00');

        $response = $this->get('/api/invoices/export?from=2026-10-01&to=2026-10-31');

        $response->assertOk()->assertHeader('Content-Type', 'application/zip');
        $this->assertStringContainsString('Rechnungen_2026-10-01_2026-10-31.zip', $response->headers->get('Content-Disposition'));
        $zip = $this->unzip($response->getContent());
        $this->assertSame('%PDF ZT-0001', $zip->getFromName('ZT-0001.pdf'));
        $this->assertFalse($zip->getFromName('ZT-0003.pdf'));
        $rows  = array_map(fn ($line) => str_getcsv($line, ';', '"', ''), array_filter(explode("\n", $zip->getFromName('Rechnungen.csv'))));
        $names = array_column(array_slice($rows, 1), 0);
        $this->assertSame(['ZT-0001', 'ZT-0002'], array_values(array_intersect($names, ['ZT-0001', 'ZT-0002', 'ZT-0003'])));
        $row = array_values(array_filter($rows, fn ($r) => $r[0] === 'ZT-0001'))[0];
        $this->assertSame(['100,00', '19,00', '119,00'], array_slice($row, 5, 3));
        $this->assertSame('ZT-0001.pdf', $row[12]);
    }
    public function test_period_is_required(): void {
        $this->getJson('/api/invoices/export?from=2026-10-31&to=2026-10-01')->assertStatus(422);
    }
}
