<?php

namespace App\Models;

use App\Actions\CancelInvoiceAction;
use App\Actions\CreateInvoiceAction;
use App\Actions\UpdateInvoiceStatisticsAction;
use App\Builders\InvoiceBuilder;
use App\Casts\CurrencyFormatCast;
use App\Casts\Precomputed;
use App\Casts\PrecomputedAuth;
use App\Enums\InvoiceItemType;
use App\Jobs\SendInvoiceMailJob;
use App\Jobs\SendInvoiceReminderJob;
use App\Jobs\SendInvoiceToAccountingJob;
use App\Mail\InvoiceAccountingMail;
use App\Services\InvoiceItemEnhancementService;
use App\Services\InvoicePdfService;
use App\Support\Iban;
use App\Support\ServicePeriod;
use App\Traits\HasInvoiceItemsTrait;
use App\Traits\LogsDeletionTrait;
use App\Traits\PrecomputedTrait;
use horstoeko\zugferd\codelists\ZugferdInvoiceType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class Invoice extends BaseModel {
    use HasFactory;
    use HasInvoiceItemsTrait;
    use LogsDeletionTrait;
    use PrecomputedTrait;
    use SoftDeletes;

    const STAGE_DOWNPAYMENT       = 2;
    const kNET                    = 'Nettowert';
    const kGROSS                  = 'Bruttowert';
    const FLAG_SENT_TO_ACCOUNTING = 1;
    const FLAG_SEPA_COLLECTED     = 2;
    const ITEMS_WITH_NUMBER       = [InvoiceItemType::Default, InvoiceItemType::Discount];
    const ITEMS_ADDING_TO_PROJECT = [InvoiceItemType::Default, InvoiceItemType::Discount];
    const ITEMS_ADDING_TO_INVOICE = [InvoiceItemType::Default, InvoiceItemType::Discount, InvoiceItemType::Paydown];
    const ITEMS_NEED_INFO         = [...self::ITEMS_ADDING_TO_INVOICE, InvoiceItemType::Optional];

    protected $touches           = ['company'];
    protected $appends           = ['class', 'icon', 'path', 'net', 'gross', 'gross_remaining'];
    protected $fillable          = ['due_at', 'remind_at', 'company_id', 'default_interest', 'file_dir', 'name', 'stage'];
    public array $allowedFilters = ['company_id'];

    protected function casts(): array {
        return [
            'net'                => PrecomputedAuth::class,
            'gross'              => PrecomputedAuth::class,
            'gross_remaining'    => PrecomputedAuth::class,
            'created_at'         => 'date',
            'updated_at'         => 'date',
            'paid_at'            => 'date',
            'due_at'             => 'date',
            'service_from'       => 'date:Y-m-d',
            'service_to'         => 'date:Y-m-d',
            'is_booked'          => 'boolean',
            'is_cancelled'       => 'boolean',
            'accounting_sent_at' => 'datetime',
        ];
    }
    public function precomputeNetAttribute() {
        return $this->invoiceItems()->whereIn('type', InvoiceItemType::Total)->sum('net');
    }
    public function unmaskedNet(): float {
        return (float)(new Precomputed)->get($this, 'net', $this->getRawOriginal('net'), $this->getAttributes());
    }
    public function unmaskedGross(): float {
        return (float)(new Precomputed)->get($this, 'gross', $this->getRawOriginal('gross'), $this->getAttributes());
    }
    public function unmaskedGrossRemaining(): float {
        return (float)(new Precomputed)->get($this, 'gross_remaining', $this->getRawOriginal('gross_remaining'), $this->getAttributes());
    }

    /** @return list<'no_mandate'|'mandate_date_missing'|'iban_invalid'|'nothing_due'> */
    public function sepaDirectDebitIssues(): array {
        $mandate = $this->company?->directDebitMandate();
        if (! $mandate) {
            return ['no_mandate'];
        }
        return array_values(array_filter([
            $mandate['signed_at'] ? null : 'mandate_date_missing',
            Iban::isValid($mandate['iban']) ? null : 'iban_invalid',
            $this->unmaskedGrossRemaining() > 0 ? null : 'nothing_due',
        ]));
    }

    public function precomputeGrossAttribute() {
        return $this->invoiceItems()->whereIn('type', InvoiceItemType::Total)->sum('gross');
    }
    public function precomputeGrossRemainingAttribute() {
        return $this->invoiceItems()->whereIn('type', InvoiceItemType::TotalRemaining)->sum('gross');
    }
    public function getIconAttribute() {
        return 'companies/'.$this->company_id.'/icon';
    }
    public function getPaymentDurationAttribute() {
        return $this->paid_at ? $this->paid_at->diffInDays($this->created_at) : null;
    }
    public function getReminderCountAttribute() {
        return $this->reminders()->count();
    }
    public function company() {
        return $this->belongsTo(Company::class);
    }
    public function cancelledBy() {
        return $this->hasOne(Invoice::class, 'cancellation_invoice_id');
    }
    public function cancelles() {
        return $this->hasOne(Invoice::class, 'id', 'cancellation_invoice_id');
    }
    public function reminders() {
        return $this->hasMany(InvoiceReminder::class);
    }
    public function project(): ?Project {
        return Project::find($this->invoiceItems()->whereNotNull('project_id')->value('project_id'));
    }
    public function servicePeriod(): ?ServicePeriod {
        if ($this->service_from) {
            return new ServicePeriod($this->service_from, $this->service_to);
        }
        return $this->stage === self::STAGE_DOWNPAYMENT || ! $this->created_at ? null : new ServicePeriod($this->created_at);
    }
    public function vatCategory(): string {
        return $this->vat_category ?? $this->company->regularVatCategory();
    }
    public function indexedItems() {
        return $this->invoiceItems()->with('productSource')->oldest('position');
    }
    public function newEloquentBuilder($query) {
        return new InvoiceBuilder($query);
    }
    public static function format($value): string {
        return CurrencyFormatCast::format($value);
    }
    public static function formatQty($value): string {
        $value = (float)$value;
        if (fmod($value, 1) === 0.0) {
            return number_format($value, 0, ',', '.');
        }
        return rtrim(number_format($value, 2, ',', '.'), '0');
    }
    public function setCancelledAttributes() {
        $this->is_cancelled = true;
        $this->paid_at      = now();
        $this->resetPrecomputedAttributes();
    }
    public function isSettled(): bool {
        return $this->paid_at || $this->is_cancelled;
    }
    public function hasPdf(): bool {
        return $this->file_dir && Storage::exists($this->file_dir);
    }
    public function cancel() {
        abort_if($this->is_cancelled, 409, 'Invoice is already cancelled');
        [$zugferdPdf, $filename] = app(CancelInvoiceAction::class)->execute($this);
        return response($zugferdPdf)->withHeaders(File::headers($filename, 'application/pdf'));
    }
    public function sendMail() {
        abort_unless($this->hasPdf(), 409, 'Invoice has no PDF to send');
        $this->sent = 1;
        $this->save();
        SendInvoiceMailJob::dispatch($this);
        if (Param::get('ACCOUNTING_MAIL_ON_SEND')->value && ! $this->getFlag(self::FLAG_SENT_TO_ACCOUNTING) && self::accountingMail()) {
            rescue(fn () => Bus::dispatch(new SendInvoiceToAccountingJob($this)));
        }
        return $this;
    }
    public function sendToAccounting(): static {
        abort_unless($this->hasPdf(), 409, 'Invoice has no PDF to send');
        abort_unless(self::accountingMail(), 422, 'No accounting mail address configured');
        Bus::dispatch(new SendInvoiceToAccountingJob($this));
        return $this->refresh();
    }
    public function deliverToAccounting(): void {
        Mail::to(self::accountingMail())->send(new InvoiceAccountingMail($this));
        $this->setFlag(self::FLAG_SENT_TO_ACCOUNTING);
        $this->accounting_sent_at = now();
        $this->accounting_error   = null;
        $this->saveWithoutPropagation();
    }
    public function recordAccountingError(string $error): void {
        $this->accounting_error = $error;
        $this->saveWithoutPropagation();
    }
    private static function accountingMail(): ?string {
        return Param::get('ACCOUNTING_MAIL')->value ?: null;
    }
    private function saveWithoutPropagation(): void {
        static::disablePropagation();
        try {
            $this->save();
        } finally {
            static::enablePropagation();
        }
    }
    public function sendReminder() {
        abort_unless($this->hasPdf(), 409, 'Invoice has no PDF to attach to the reminder');
        $this->sent = 1;

        $projectId       = $this->invoiceItems()->whereNotNull('project_id')->value('project_id');
        $paymentDuration = $projectId
            ? Project::find($projectId)?->param('INVOICE_PAYMENT_DURATION', true)->value
            : Param::get('INVOICE_PAYMENT_DURATION')->value;
        $this->remind_at = now()->addDays($paymentDuration);

        $this->save();
        SendInvoiceReminderJob::dispatch($this);

        $this->load('reminders');
        return $this;
    }
    public static function getCurrentInvoiceNumber($offset = 0) {
        $prefix  = Param::get('INVOICE_NO_PREFIX')->value;
        $suffix  = Param::get('INVOICE_NO_SUFFIX')->value;
        $number  = (int)Param::get('INVOICE_NO_DIGITS')->value;
        $current = (string)((int)Param::get('INVOICE_NO_CURRENT')->value + $offset);
        while (strlen($current) < $number) {
            $current = '0'.$current;
        }
        return ['value' => $prefix.$current.$suffix];
    }
    public static function getCurrentInvoiceNumberInt(): int {
        return (int)Param::get('INVOICE_NO_CURRENT')->value;
    }
    public static function batchAssign($items, $invoice_id, $company_id) {
        $ss1 = new SmartSql('invoice_items', 'invoice_id');
        $ss2 = new SmartSql('invoice_items', 'company_id');
        foreach ($items as $i) {
            $ss1->add($i->id, $invoice_id);
            $ss2->add($i->id, $company_id);
        }
        $ss1->save();
        $ss2->save();
    }
    public function releaseItems(): void {
        $this->invoiceItems()->whereNull('project_id')->update(['company_id' => $this->company_id]);
        $this->invoiceItems()->update(['invoice_id' => null]);
    }
    public static function getInvoiceBlade($items, $footers = [], $discounts = [], string $lang = 'de', ?string $taxNote = null): string {
        return view('InvoiceTable', ['items' => $items, 'footers' => $footers, 'discounts' => $discounts, 'lang' => $lang, 'taxNote' => $taxNote])->render();
    }
    public static function enhancedItemsForPdf($items, Company $company, ?string $vatCategory = null): array {
        return app(InvoiceItemEnhancementService::class)->enhanceItemsForPdf($items, $company, $vatCategory);
    }
    public static function circledNumber(int $n): ?string {
        if ($n >= 1 && $n <= 20) {
            return mb_convert_encoding('&#'.(9311 + $n).';', 'UTF-8', 'HTML-ENTITIES');
        }
        return null;
    }
    public static function getSepaQr($amount, $title): string {
        $amount      = number_format($amount, 2, '.', '');
        $bic         = Param::get('ME_BIC')->value ?? '';
        $companyName = Company::myName();
        $iban        = Param::get('ME_IBAN')->value ?? '';
        $qr          = 'BCD'.PHP_EOL.'002'.PHP_EOL.'2'.PHP_EOL.'SCT'.PHP_EOL
                      .$bic.PHP_EOL.$companyName.PHP_EOL.$iban.PHP_EOL
                      .'EUR'.$amount.PHP_EOL.PHP_EOL.PHP_EOL.$title.PHP_EOL.PHP_EOL;
        return Document::getBase64QrCode($qr);
    }
    public static function MakeFileName($invoiceNumber) {
        return date('Y').'-'.$invoiceNumber.'.pdf';
    }
    public static function makeInvoiceFor($entity) {
        Invoice::disablePropagation();

        [$company, $project, $items, $stage] = self::extractContext($entity);

        $servicePeriod = ServicePeriod::fromRequest(request()) ?? ($stage === self::STAGE_DOWNPAYMENT ? null : ServicePeriod::today());
        if (Company::isSmallBusiness()) {
            $items = InvoiceItem::withoutVat($items);
        }

        if ($error = self::validateCompanyVat($company)) {
            return $error;
        }

        $prefix = $company->param('INVOICE_PREFIX', true)->localizedValue($company->getLanguage(), $company->getFormality()) ?? '';
        $suffix = $company->param('INVOICE_SUFFIX', true)->localizedValue($company->getLanguage(), $company->getFormality()) ?? '';

        $documentType = match ($stage) {
            self::STAGE_DOWNPAYMENT => ZugferdInvoiceType::PREPAYMENTINVOICE,
            default                 => ZugferdInvoiceType::INVOICE,
        };

        if (request()->boolean('draft')) {
            Invoice::enablePropagation();
            return self::makeDraftInvoiceFor($items, $prefix, $suffix, $company, $documentType, $project, $servicePeriod);
        }

        [$invoice, $zugferdPdf, $filename] = app(CreateInvoiceAction::class)->execute(
            $items,
            __('pdf.invoice', [], $company->getLanguage()),
            $prefix,
            $suffix,
            $company,
            $documentType,
            null,
            $project,
            $servicePeriod
        );

        Invoice::batchAssign($items, $invoice->id, null);
        $invoice->stage = $stage;
        $invoice->save();

        $company->invoice_correction = '';
        $company->save();

        app(UpdateInvoiceStatisticsAction::class)->execute($company);
        app(UpdateInvoiceStatisticsAction::class)->execute();

        $company->activateRepeatingItems();

        Invoice::enablePropagation();
        $company->propagateDirty();
        return response($zugferdPdf)->withHeaders(File::headers($filename, 'application/pdf'));
    }
    private static function makeDraftInvoiceFor($items, string $prefix, string $suffix, Company $company, string $documentType, ?Project $project, ?ServicePeriod $servicePeriod) {
        [$pdf, $filename] = app(InvoicePdfService::class)->generateInvoicePdf(
            $items,
            __('pdf.invoice', [], $company->getLanguage()),
            $prefix,
            $suffix,
            $company,
            $documentType,
            null,
            $project,
            $servicePeriod,
            draft: true
        );
        return response($pdf)->withHeaders(File::headers($filename, 'application/pdf'));
    }
    private static function extractContext($entity): array {
        if ($entity instanceof Project) {
            $project = $entity;
            $company = $project->company;
            $stage   = intval(request('type', 0));
            $items   = self::collectProjectItems($project, $stage);
            return [$company, $project, $items, $stage];
        }
        return [$entity, null, $entity->preparedInvoiceItems()->get(), 0];
    }
    private static function collectProjectItems(Project $project, int $stage) {
        return match ($stage) {
            1       => $project->supportInvoiceItems()->get(),
            2       => $project->downpaymentInvoiceItems()->get(),
            default => $project->preparedInvoiceItems()->get(),
        };
    }
    private static function validateCompanyVat(Company $company) {
        if (! $company->vat_id) {
            return null;
        }
        Artisan::call('vat_id:check', ['company' => $company]);
        $output = json_decode(Artisan::output());
        return $output->is_valid ? null : response()->json(['message' => $output->error_description], 400);
    }
}
