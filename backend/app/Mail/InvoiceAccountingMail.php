<?php

namespace App\Mail;

use App\Models\Invoice;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class InvoiceAccountingMail extends Mailable {
    public function __construct(
        public Invoice $invoice
    ) {}

    public function envelope(): Envelope {
        return new Envelope(subject: $this->invoice->name);
    }
    public function content(): Content {
        return new Content(htmlString: e($this->invoice->name));
    }
    public function attachments(): array {
        return [Attachment::fromStorage($this->invoice->file_dir)->as($this->invoice->name.'.pdf')->withMime('application/pdf')];
    }
}
