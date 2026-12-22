<?php

namespace Tests\Feature\Http;

use App\Models\Param;
use App\Models\User;
use App\Models\UserEmployment;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use ReflectionProperty;
use Tests\TestCase;

#[Group('database')]
class SetupStatusTest extends TestCase {
    use DatabaseTransactions;

    private const DOCUMENT_TEXTS = ['INVOICE_PREFIX', 'INVOICE_SUFFIX', 'INVOICE_CANCEL_PREFIX', 'INVOICE_CANCEL_SUFFIX', 'INVOICE_M1_PREFIX', 'INVOICE_M1_SUFFIX', 'INVOICE_M2_PREFIX', 'INVOICE_M2_SUFFIX', 'PROJECT_PREFIX', 'PROJECT_SUFFIX'];

    private User $owner;

    protected function setUp(): void {
        parent::setUp();
        (new ReflectionProperty(Param::class, 'paramCache'))->setValue(null, []);
        UserEmployment::query()->update(['is_active' => false]);
        $this->owner = $this->employee();
        $this->owner->syncRoles(['admin']);
        $this->actingAs($this->owner);
    }
    private function employee(): User {
        $user = User::factory()->create();
        $user->assignWorkingHours(['mo' => 8.0, 'tu' => 8.0, 'we' => 8.0, 'th' => 8.0, 'fr' => 8.0, 'sa' => 0.0, 'su' => 0.0]);
        return $user;
    }
    private function missingCompanyData(): array {
        return collect($this->getJson('/api/setup/status')->assertOk()->json())->firstWhere('key', 'company')['missing'];
    }
    private function requiredSteps(): array {
        return collect($this->getJson('/api/setup/status')->assertOk()->json())->where('required', true)->pluck('key')->all();
    }
    public function test_a_sole_proprietor_without_staff_may_skip_working_time_and_vacation(): void {
        Param::put('ME_LEGAL_FORM', 'Einzelunternehmen');

        $this->assertSame(['owner', 'company', 'invoicing'], $this->requiredSteps());
    }
    public function test_staff_makes_working_time_and_vacation_mandatory_again(): void {
        Param::put('ME_LEGAL_FORM', 'Einzelunternehmen');
        $this->employee();

        $this->assertContains('working_time', $this->requiredSteps());
        $this->assertContains('vacation', $this->requiredSteps());
    }
    public function test_other_legal_forms_keep_all_steps(): void {
        Param::put('ME_LEGAL_FORM', 'GmbH');

        $this->assertContains('working_time', $this->requiredSteps());
    }
    public function test_the_company_step_requires_a_phone_number(): void {
        Param::put('ME_PHONE', '');
        $this->assertContains('phone', $this->missingCompanyData());

        Param::put('ME_PHONE', '+49 30 1234567');
        $this->assertNotContains('phone', $this->missingCompanyData());

        foreach (['', '-', '12'] as $phone) {
            $this->putJson('/api/setup/company', ['phone' => $phone])->assertUnprocessable()->assertJsonValidationErrors('phone');
        }
        $this->putJson('/api/setup/company', ['phone' => '+49 30 1234567'])->assertJsonMissingValidationErrors('phone');
    }
    public function test_the_small_business_switch_is_stored_by_the_setup(): void {
        $this->putJson('/api/setup/invoicing', ['INVOICE_SMALL_BUSINESS' => true, 'INVOICE_DEFAULT_VAT' => 0, 'INVOICE_PAYMENT_DURATION' => 14, 'INVOICE_NO_PREFIX' => '', 'INVOICE_NO_DIGITS' => 4, 'INVOICE_NO_CURRENT' => 1, 'QUOTE_NO_DIGITS' => 4, 'QUOTE_NO_CURRENT' => 1])
            ->assertOk()->assertJsonPath('INVOICE_SMALL_BUSINESS', 1);
    }
    public static function textVariants(): array {
        return [['de', 'formal', 'Ihr'], ['de', 'informal', 'dein'], ['en', 'formal', 'your'], ['en', 'informal', 'your']];
    }

    #[DataProvider('textVariants')]
    public function test_every_document_text_ships_with_a_default(string $language, string $formality, string $hint): void {
        foreach (self::DOCUMENT_TEXTS as $key) {
            Param::where('key', $key)->delete();
        }
        (new ReflectionProperty(Param::class, 'paramCache'))->setValue(null, []);

        foreach (self::DOCUMENT_TEXTS as $key) {
            $this->assertNotSame('', trim(strip_tags((string)Param::get($key)->localizedValue($language, $formality))), $key);
        }
        $this->assertStringContainsString($hint, Param::get('INVOICE_PREFIX')->localizedValue($language, $formality));
    }

    public function test_stored_texts_win_over_the_defaults_even_when_empty(): void {
        Param::put('INVOICE_PREFIX', [['language' => 'de', 'formality' => 'formal', 'text' => 'Eigener Text']]);
        Param::put('INVOICE_SUFFIX', '');
        (new ReflectionProperty(Param::class, 'paramCache'))->setValue(null, []);

        $this->assertSame('Eigener Text', Param::get('INVOICE_PREFIX')->localizedValue('de', 'formal'));
        $this->assertSame('', (string)Param::get('INVOICE_SUFFIX')->localizedValue('de', 'formal'));
    }
}
