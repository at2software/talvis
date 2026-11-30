<?php

namespace App\Actions;

use App\Models\Invoice;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

class ExportInvoicesArchiveAction {
    private const CSV_HEADER = ['Rechnungsnummer', 'Rechnungsdatum', 'Kunde', 'Kundennummer', 'USt-IdNr.', 'Netto', 'USt', 'Brutto', 'Fällig am', 'Bezahlt am', 'Storniert', 'Storno zu', 'Datei'];

    public function execute(CarbonInterface $from, CarbonInterface $to): string {
        $invoices = Invoice::whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->with('company', 'cancelles')
            ->oldest()
            ->oldest('id')
            ->get();

        $path = tempnam(sys_get_temp_dir(), 'invoices');
        $zip  = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create invoice archive');
        }
        $files = $this->addPdfs($zip, $invoices);
        $zip->addFromString('Rechnungen.csv', $this->csv($invoices, $files));
        $zip->close();
        return $path;
    }

    /**
     * @param Collection<int, Invoice> $invoices
     * @return array<int, string>
     */
    private function addPdfs(ZipArchive $zip, Collection $invoices): array {
        $files = [];
        foreach ($invoices as $invoice) {
            if (! $invoice->hasPdf()) {
                continue;
            }
            $name = trim(preg_replace('/[^\w.-]+/u', '_', $invoice->name), '_') ?: 'invoice';
            while (in_array("$name.pdf", $files, true)) {
                $name .= '_'.$invoice->id;
            }
            $files[$invoice->id] = "$name.pdf";
            $zip->addFromString($files[$invoice->id], Storage::get($invoice->file_dir));
        }
        return $files;
    }

    /**
     * @param Collection<int, Invoice> $invoices
     * @param array<int, string> $files
     */
    private function csv(Collection $invoices, array $files): string {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\u{FEFF}");
        fputcsv($handle, self::CSV_HEADER, ';', '"', '');
        foreach ($invoices as $invoice) {
            $net   = $invoice->unmaskedNet();
            $gross = $invoice->unmaskedGross();
            fputcsv($handle, [
                $invoice->name,
                $invoice->created_at?->format('d.m.Y'),
                $invoice->company?->name,
                $invoice->company?->customer_number,
                $invoice->company?->vat_id,
                $this->amount($net),
                $this->amount($gross - $net),
                $this->amount($gross),
                $invoice->due_at?->format('d.m.Y'),
                $invoice->paid_at?->format('d.m.Y'),
                $invoice->is_cancelled ? 'ja' : 'nein',
                $invoice->cancelles?->name,
                $files[$invoice->id] ?? '',
            ], ';', '"', '');
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);
        return $csv;
    }

    private function amount(float $value): string {
        return number_format($value, 2, ',', '');
    }
}
