<?php

namespace App\Jobs;

use App\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class SendInvoiceToAccountingJob implements ShouldQueue {
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries     = 3;
    public array $backoff = [60, 600];

    public function __construct(
        private Invoice $invoice
    ) {}

    public function handle(): void {
        $this->invoice->deliverToAccounting();
    }
    public function failed(Throwable $e): void {
        $this->invoice->recordAccountingError($e->getMessage());
    }
}
