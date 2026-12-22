<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Document;
use App\Models\File;
use App\Models\Invoice;
use App\Models\Project;
use App\Support\ServicePeriod;
use horstoeko\zugferd\codelists\ZugferdInvoiceType;

class InvoicePdfService {
    public function generateInvoicePdf(
        $items,
        string $title,
        string $prefix,
        string $suffix,
        Company $company,
        string $documentType = ZugferdInvoiceType::INVOICE,
        ?Invoice $invoice = null,
        ?Project $project = null,
        ?ServicePeriod $servicePeriod = null,
        bool $draft = false
    ): array {
        $invoiceNumber = Invoice::getCurrentInvoiceNumber()['value'];
        $vatCategory   = $invoice ? $invoice->vatCategory() : $company->vatCategory();

        [$enhancedItems, $footer, $all, $discounts, $lang, $taxNote] = Invoice::enhancedItemsForPdf($items, $company, $vatCategory);

        $content = $this->buildPdfContent(
            $enhancedItems,
            $footer,
            $discounts,
            $prefix,
            $suffix,
            $lang,
            $taxNote
        );

        $pdfTitle   = $draft ? __('pdf.draft_invoice', [], $lang) : $this->buildPdfTitle($title, $invoiceNumber);
        $zugferdPdf = $this->generatePdfWithZugferd(
            $content,
            $pdfTitle,
            $company,
            $invoice,
            $enhancedItems,
            $invoiceNumber,
            $documentType,
            $project,
            $vatCategory,
            $servicePeriod,
            $draft
        );

        $filename = $draft
            ? __('pdf.draft_invoice', [], $lang).' '.date('Y-m-d').'.pdf'
            : Invoice::MakeFileName($invoiceNumber);
        $filename = File::filename_safe($filename);
        return [$zugferdPdf, $filename, $invoiceNumber];
    }
    private function buildPdfContent(
        $items,
        array $footer,
        array $discounts,
        string $prefix,
        string $suffix,
        string $lang,
        ?string $taxNote
    ): string {
        return $prefix.Invoice::getInvoiceBlade($items, $footer, $discounts, $lang, $taxNote).$suffix;
    }
    private function buildPdfTitle(string $title, string $invoiceNumber): string {
        return $title.' '.$invoiceNumber;
    }
    private function generatePdfWithZugferd(
        string $content,
        string $pdfTitle,
        Company $company,
        ?Invoice $invoice,
        $items,
        string $invoiceNumber,
        string $documentType,
        ?Project $project,
        string $vatCategory,
        ?ServicePeriod $servicePeriod,
        bool $draft = false
    ): string {
        $headers = [];
        if ($servicePeriod) {
            $headers[] = Document::pdfBlockRow($servicePeriod->label($company->getLanguage()), $servicePeriod->format());
        }
        if ($project) {
            $headers[] = Document::pdfBlockRow(__('pdf.project', [], $company->getLanguage()), $project->name);
            if ($project->po_number) {
                $headers[] = Document::pdfBlockRow('', $project->po_number);
            }
        }

        $template = Document::getPdfTemplate($pdfTitle, lang: $company->getLanguage());
        $template = str_replace('[content]', $content, $template);
        $template = Document::personalized($template, $company, $headers, true, $project);

        if ($invoice) {
            $template = Document::replaceInvoiceInformation($template, $invoice);
        }

        $pdfString = Document::renderPdf($template);

        if ($draft) {
            return $pdfString;
        }
        return Document::makeZUGFeRD($pdfString, $items, $company, $invoiceNumber, $documentType, $project, $vatCategory, $servicePeriod, $invoice);
    }
}
