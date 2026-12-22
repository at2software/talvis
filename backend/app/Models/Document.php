<?php

namespace App\Models;

use App\Services\ZugferdInvoiceBuilder;
use App\Support\CountryName;
use App\Support\Letterhead;
use App\Support\Salutation;
use App\Support\ServicePeriod;
use Barryvdh\DomPDF\Facade\Pdf;
use horstoeko\zugferd\codelists\ZugferdInvoiceType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class Document extends BaseModel {
    use HasFactory;

    public static function getPdfTemplate($title = '', $omit = [], ?string $footerContext = null, string $lang = 'de', ?string $html = null, ?string $css = null) {
        $template = str_replace(['[documentTitle]', '[footerContext]'], [$title, $footerContext ?? $title], Letterhead::render($html, $css, $lang));

        if (! empty($omit)) {
            $dom = new \DOMDocument;
            libxml_use_internal_errors(true);
            $dom->loadHTML('<?xml encoding="utf-8" ?>'.$template, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
            libxml_clear_errors();

            $xpath = new \DOMXPath($dom);

            foreach ($omit as $className) {
                $nodes = $xpath->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' {$className} ')]");
                foreach ($nodes as $node) {
                    $node->parentNode->removeChild($node);
                }
            }

            $template = $dom->saveHTML();
        }
        return $template;
    }
    public static function pdfBlockRow($key, $value) {
        if (trim(html_entity_decode(strip_tags((string)$value)), " \n\r\t\u{00A0}") === '') {
            return '';
        }
        return '<table style="width:100%;border-collapse:collapse;margin:0;padding:0;"><tr>'
            .'<td style="font-weight:bold;white-space:nowrap;vertical-align:top;padding:0 4px 0 0;">'.$key.'</td>'
            .'<td style="text-align:right;vertical-align:top;padding:0;">'.$value.'</td>'
            .'</tr></table>';
    }
    public static function personalized($template, CompanyContact|Company|null $contact, $headers = [], $withContactInfo = true, ?Project $project = null, ?CompanyContact $correspondent = null) {
        $company      = $contact instanceof Company ? $contact : ($contact?->company ?? null);
        $lang         = $company?->getLanguage() ?? 'de';
        $correspondent ??= $contact instanceof CompanyContact ? $contact : $company?->correspondent($project);
        $template     = Salutation::apply($template, $correspondent, $lang, $company?->getFormality() ?? 'formal');
        $replacements = self::personalizationArray($contact, $project, $correspondent);
        foreach ($replacements as $k => $v) {
            if (is_string($v)) {
                $template = str_replace("[$k]", $v, $template);
            }
        }
        if (($user = request()->user()) && $withContactInfo) {
            $fn        = $user->vcard->getFirstValue('FN', '');
            $tel       = $user->vcard->getFirstValue('TEL', '');
            $email     = $user->vcard->getFirstValue('EMAIL', '');
            $headers[] = self::pdfBlockRow(__('pdf.contact_person', [], $lang).' ', $fn).
                         self::pdfBlockRow(__('pdf.phone', [], $lang), $tel).
                         self::pdfBlockRow(__('pdf.email', [], $lang).' ', $email);
        }
        if ($contact) {
            $headers[] = self::pdfBlockRow(__('pdf.customer_number', [], $lang), $company->customer_number);
        }
        $template = str_replace('[headerInfo]', implode('<br>', array_filter($headers)), $template);
        $template = str_replace('[pageLabel]', __('pdf.page', [], $lang), $template);
        $template = str_replace('[pageOfLabel]', __('pdf.page_of', [], $lang), $template);
        return $template;
    }
    public static function replaceInvoiceInformation($template, Invoice $invoice) {
        $template = str_replace('[invoice_name]', str_replace('Rechnung ', '', $invoice->name), $template);
        $template = str_replace('[invoice_date]', $invoice->created_at->format('d.m.Y'), $template);
        return $template;
    }
    private static function getPaymentDuration(?Project $project, CompanyContact|Company|null $contact): string {
        return self::cascadingParam('INVOICE_PAYMENT_DURATION', $project, '14');
    }
    public static function getQuoteValidity(?Project $project): string {
        return self::cascadingParam('QUOTE_VALIDITY_DURATION', $project, '30');
    }
    private static function cascadingParam(string $key, ?Project $project, string $default): string {
        return $project ? $project->cascadingParam($key, $default) : (Param::get($key)->value ?? $default);
    }
    public static function personalizationArray(CompanyContact|Company|null $contact = null, ?Project $project = null, ?CompanyContact $correspondent = null) {
        $replaces = [];
        // general - payment duration with cascading logic: project -> customer -> global default
        $INVOICE_PAYMENT_DURATION     = self::getPaymentDuration($project, $contact);
        $replaces['dayNow']           = date('d.m.Y');
        $replaces['day+due']          = date('d.m.Y', strtotime('+'.$INVOICE_PAYMENT_DURATION.' days'));
        $replaces['payment-duration'] = $INVOICE_PAYMENT_DURATION;

        $replaces['warranty-duration'] = self::cascadingParam('PROJECT_WARRANTY_DURATION', $project, Project::DEFAULT_WARRANTY_YEARS);
        $replaces['warranty-until']    = $project?->warranty_until?->format('d.m.Y') ?? '';

        $QUOTE_VALIDITY                 = self::getQuoteValidity($project);
        $replaces['quote-validity']     = $QUOTE_VALIDITY;
        $replaces['quote-valid-until']  = date('d.m.Y', strtotime('+'.$QUOTE_VALIDITY.' days'));
        $replaces['reminder-fee']       = number_format((float)Param::get('INVOICE_REMINDER_FEE')->value, 2, ',', '.').' €';
        $replaces['overdraft-interest'] = number_format((float)Param::get('INVOICE_OVERDRAFT_INTEREST')->value, 2, ',', '.');

        if ($contact) {
            if ($contact instanceof CompanyContact) {
                $replaces['r']              = $contact->is_male() ? 'r' : '';
                $replaces['companyName']    = ''.$contact->company->name;
                $replaces['customerNumber'] = ''.$contact->company->customer_number;
                $replaces['address']        = implode('<br>', self::getDin5008Address($contact));
                $replaces['address_array']  = $contact->vcard->getFirstAttr('ADR', []);
                $replaces                   = array_merge($replaces, $contact->salutationReplacements());
                $replaces['salutationLine'] = Salutation::line($contact, $contact->getLanguage(), $contact->getFormality());
            } else {
                $correspondent ??= $contact->correspondent($project);
                $replaces                   = [...$replaces, ...($correspondent?->salutationReplacements() ?? Salutation::emptyReplacements())];
                $replaces['r']              = $correspondent?->is_male() ? 'r' : '';
                $replaces['customerNumber'] = ''.$contact->customer_number;
                $replaces['companyName']    = ''.$contact->name;
                $replaces['address']        = implode('<br>', self::getDin5008Address($contact));
                $replaces['address_array']  = $contact->vcard->getFirstAttr('ADR', []);
            }
        }
        return $replaces;
    }
    public static function renderPdf(string $template): string {
        $template = preg_replace_callback('/<body\b.*$/is', fn ($_) => self::dropWhiteText($_[0]), $template);
        $pdf      = Pdf::loadHTML($template);
        $output   = $pdf->output();

        if (! str_contains($template, '[pageCount]')) {
            return $output;
        }
        $pages = $pdf->getDomPDF()->getCanvas()->get_page_count();
        return Pdf::loadHTML(str_replace('[pageCount]', (string)$pages, $template))->output();
    }
    private static function dropWhiteText(string $html): string {
        return preg_replace('/(?<![-\w])color\s*:\s*(?:#(?:f{8}|f{6}|f{4}|f{3})(?![0-9a-f])|white\b|rgba?\(\s*255\s*,\s*255\s*,\s*255[^)]*\))\s*;?/i', '', $html);
    }
    public static function getBase64QrCode($text) {
        return 'data:image/png;base64, '.base64_encode(QrCode::size(500)->format('png')->generate($text));
    }
    public static function getDin5008Address($_, $prepend = true) {
        if (! ($_ instanceof Company) && ! ($_ instanceof CompanyContact)) {
            return '';
        }
        $company = $_ instanceof Company ? $_ : $_->company;
        $contact = $_ instanceof CompanyContact ? $_ : null;
        $adr     = $company->vcard->getFirstAttr('ADR');
        if ($adr) {
            $lines = array_filter(self::getAddressFormat($adr, $company, $contact, $company->getLanguage()), fn ($_) => $_ != null);
            while ($prepend && count($lines) < 8) {
                array_unshift($lines, '');
            }
            return $lines;
        }
        return [];
    }
    private static function getAddressFormat($ADR, ?Company $company = null, ?CompanyContact $contact = null, string $lang = 'de') {
        $_  = $ADR;
        $cs = fn () => $contact?->salutationReplacements()['fullSalutation'];
        $cn = fn () => $company?->vcard->getFirstValue('ORG');
        if (count($_) < 7) {
            return '';
        }
        // https://datatracker.ietf.org/doc/html/rfc6350#section-6.3.1
        //   0 the post office box;
        //   1 the extended address (e.g., apartment or suite number);
        //   2 the street address;
        //   3 the locality (e.g., city);
        //   4 the region (e.g., state or province);
        //   5 the postal code;
        //   6 the country name
        $country = CountryName::forAddress((string)$_[6], $lang);
        switch (strtoupper($_[6])) {
            case 'SG': return [$cn(), $cs(), $_[0], $_[2], $_[1], $_[3].' '.$_[5], $country]; // https://www.lingonomad.com/blogs/singapore/address-format
            case 'DE': return [$cn(), $cs(), $_[0], $_[2], $_[1], $_[5].' '.$_[3]];
            case 'US': return [$cn(), $cs(), $_[0], $_[1], $_[2], $_[3].', '.$_[4].' '.$_[5], $country];
            case 'FR':
            case 'NL':
            case 'BE':
            case 'AT':
            case 'CH':
            case 'SE':
            case 'DK':
            case 'NO':
            case 'FI':
            case 'PL':
            case 'CZ':
            case 'HU':
                return [$cn(), $cs(), $_[0], $_[1], $_[2], $_[5].' '.$_[3], $country];
            case 'IT':
            case 'ES':
                return [$cn(), $cs(), $_[0], $_[1], $_[2], $_[5].' '.$_[3].' ('.$_[4].')', $country];
            case 'GB': return [$cn(), $cs(), $_[0], $_[1], $_[2], $_[3], $_[5], $country];
            default:
                return [$cn(), $cs(), $_[0], $_[2], $_[1], $_[5].' '.$_[3], $country];
        }
        return [];
    }

    /**
     * @param $_ string[] address array in RFC6350 order
     * @return string[] address array in FacturX order
     */
    public static function rfc6350toFacturX(array $_): array {
        return [$_[2], $_[1], $_[0], $_[5], $_[3], $_[6], $_[4]];
    }

    public static function makeZUGFeRD($pdf, $items, $company, $id = 0, string $documentTypeCode = ZugferdInvoiceType::INVOICE, ?Project $project = null, ?string $vatCategory = null, ?ServicePeriod $servicePeriod = null, ?Invoice $cancelledInvoice = null) {
        return ZugferdInvoiceBuilder::build($pdf, $items, $company, $id, $documentTypeCode, $project, $vatCategory, $servicePeriod, $cancelledInvoice);
    }
    public static function mergePdfs($relativePath, $uploadedFiles) {
        $finalPdf    = new Fpdi;
        $mainPdfPath = Storage::path($relativePath);

        self::importPdfIntoFpdi($finalPdf, $mainPdfPath);

        $changed = false;
        foreach ($uploadedFiles as $file) {
            $mime         = $file->getMimeType();
            $path         = $file->getPathname();
            $originalName = $file->getClientOriginalName();

            if (str_starts_with($mime, 'image/')) {
                $changed          = true;
                [$width, $height] = getimagesize($path);
                $widthMM          = $width * 0.264583;
                $heightMM         = $height * 0.264583;

                $finalPdf->AddPage('P', [$widthMM, $heightMM]);
                $imageExtension = pathinfo($originalName, PATHINFO_EXTENSION);
                $imageType      = strtolower($imageExtension);
                $finalPdf->Image($path, 0, 0, $widthMM, $heightMM, strtoupper($imageType));
            } elseif ($mime === 'application/pdf') {
                $changed = true;
                self::importPdfIntoFpdi($finalPdf, $path);
            }
        }
        $finalPdf->Output($mainPdfPath, 'F');
        return $changed;
    }
    private static function importPdfIntoFpdi(Fpdi $pdf, string $path): void {
        $pageCount = $pdf->setSourceFile($path);
        for ($i = 1; $i <= $pageCount; $i++) {
            $tplIdx = $pdf->importPage($i);
            $size   = $pdf->getTemplateSize($tplIdx);

            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $pdf->useTemplate($tplIdx);
        }
    }
}
