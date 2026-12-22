<?php

namespace Tests\Feature\Http;

use App\Models\Company;
use App\Models\CompanyContact;
use App\Models\Contact;
use App\Models\LeadSource;
use App\Models\MarketingInitiative;
use App\Models\MarketingInitiativeActivity;
use App\Models\MarketingProspect;
use App\Models\MarketingSuppression;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Group;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

#[Group('database')]
class MarketingSuppressionTest extends TestCase {
    use DatabaseTransactions;

    private User $user;
    private MarketingInitiative $callInitiative;
    private MarketingInitiative $mailInitiative;

    protected function setUp(): void {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->user->assignRole('marketing');
        $this->actingAs($this->user);

        $this->callInitiative = $this->initiative('Calls', ['CALL']);
        $this->mailInitiative = $this->initiative('Kaltakquise', ['EMAIL', 'EMAIL']);
    }
    private function initiative(string $name, array $quickActions): MarketingInitiative {
        $initiative = MarketingInitiative::create(['name' => $name, 'status' => 'active']);
        foreach ($quickActions as $i => $quickAction) {
            MarketingInitiativeActivity::create([
                'marketing_initiative_id' => $initiative->id,
                'name'                    => "Step $i",
                'day_offset'              => 1 + $i * 9,
                'description'             => '',
                'quick_action'            => $quickAction,
            ]);
        }
        return $initiative;
    }
    private function prospectPayload(MarketingInitiative $initiative, string $email): array {
        return [
            'marketing_initiative_id' => $initiative->id,
            'lead_source_id'          => LeadSource::firstOrCreate(['name' => 'Other'])->id,
            'vcard'                   => "BEGIN:VCARD\nVERSION:3.0\nFN:Erika Muster\nEMAIL:{$email}\nEND:VCARD",
        ];
    }
    private function suppressDomain(string $domain = 'nakaryu.de', array $extra = []) {
        return $this->postJson('/api/marketing-suppressions', [
            'target'       => 'domain',
            'value'        => $domain,
            'reason'       => 'cease_and_desist',
            'effective_at' => '2026-12-08',
            'reference'    => 'VF6EM',
            ...$extra,
        ])->assertSuccessful();
    }
    public function test_domain_suppression_blocks_every_workflow_including_subdomains_and_case(): void {
        $this->suppressDomain('NAKARYU.de');

        foreach ([$this->callInitiative, $this->mailInitiative] as $initiative) {
            $this->postJson('/api/marketing/prospects', $this->prospectPayload($initiative, 'Test@Mail.Nakaryu.de'))
                ->assertUnprocessable()
                ->assertJsonPath('code', 'marketing_suppressed')
                ->assertJsonPath('suppression.effective_at', '2026-12-08')
                ->assertJsonPath('suppression.reason', 'cease_and_desist');
        }
        $this->getJson('/api/marketing-suppressions/check?address=info@nakaryu.de')->assertOk()
            ->assertJsonPath('allowed.email', false)
            ->assertJsonPath('allowed.other', false);
        $this->getJson('/api/marketing-suppressions/check?address=info@notnakaryu.de')->assertOk()
            ->assertJsonPath('allowed.other', true);
    }
    public function test_new_contact_with_suppressed_address_is_recognized(): void {
        $this->suppressDomain();
        $company = Company::create(['vcard' => "FN:Nakaryu GmbH\nORG:Nakaryu GmbH\nURL:https://www.nakaryu.de\n"]);
        $contact = Contact::create(['vcard' => "FN:Test Person\n"]);
        $cc      = CompanyContact::create(['company_id' => $company->id, 'contact_id' => $contact->id, 'vcard' => "EMAIL:test@mail.nakaryu.de\n"]);

        $this->assertCount(1, MarketingSuppression::forCompanyContact($cc));
        $this->assertCount(1, MarketingSuppression::forCompany($company));
        $this->postJson('/api/marketing-suppressions/status', ['company_ids' => [$company->id], 'company_contact_ids' => [$cc->id]])
            ->assertOk()
            ->assertJsonCount(1, "companies.{$company->id}")
            ->assertJsonCount(1, "company_contacts.{$cc->id}");
    }
    public function test_email_workflow_needs_consent_or_customer(): void {
        $this->postJson('/api/marketing/prospects', $this->prospectPayload($this->mailInitiative, 'anna@example.com'))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'marketing_consent_missing');
        $this->postJson('/api/marketing/prospects', $this->prospectPayload($this->callInitiative, 'anna@example.com'))->assertSuccessful();

        $consent = $this->postJson('/api/marketing-consents', [
            'email' => 'Anna@example.com', 'granted_by' => 'Anna Beispiel', 'granted_at' => today()->toDateString(), 'method' => 'phone', 'notes' => 'am Telefon zugestimmt',
        ])->assertSuccessful()->assertJsonPath('recorded_by.name', $this->user->name)->json();

        $prospect = $this->postJson('/api/marketing/prospects', $this->prospectPayload($this->mailInitiative, 'anna@example.com'))->assertSuccessful()->json();

        $this->postJson("/api/marketing-consents/{$consent['id']}/revoke")->assertSuccessful();
        $this->assertSame(['blocked'], MarketingProspect::find($prospect['id'])->activities()->pluck('status')->unique()->values()->all());
        $this->postJson('/api/marketing/prospects', $this->prospectPayload($this->initiative('Newsletter', ['EMAIL']), 'anna@example.com'))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'marketing_consent_missing');
    }
    public function test_later_suppression_stops_open_activities(): void {
        $prospect = MarketingProspect::create([...$this->prospectPayload($this->callInitiative, 'info@nakaryu.de'), 'user_id' => $this->user->id]);
        $activity = $prospect->activities()->firstOrFail();

        $this->suppressDomain();

        $this->assertSame('blocked', $activity->fresh()->status);
        $this->putJson("/api/marketing/prospects/activity/{$activity->id}", ['status' => 'completed'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'marketing_activity_blocked');
        $this->putJson("/api/marketing/prospects/activity/{$activity->id}", ['status' => 'pending'])->assertUnprocessable();
    }
    public function test_only_management_lifts_a_cease_and_desist_suppression_and_everything_is_logged(): void {
        $id = $this->suppressDomain()->json('id');

        $this->postJson("/api/marketing-suppressions/{$id}/deactivate", ['reason' => 'Versehen'])->assertForbidden();
        $this->putJson("/api/marketing-suppressions/{$id}", ['scope' => 'email'])->assertForbidden();

        $manager = User::factory()->create();
        Role::firstOrCreate(['name' => 'management']);
        $manager->assignRole('management');
        $this->actingAs($manager)->postJson("/api/marketing-suppressions/{$id}/deactivate", ['reason' => 'Vergleich mit Gegenseite'])
            ->assertSuccessful()
            ->assertJsonPath('is_active', false);

        $logs = $this->getJson("/api/marketing-suppressions/{$id}")->assertOk()->json('logs');
        $this->assertSame(['deactivated', 'created'], array_column($logs, 'action'));
        $this->assertSame($this->user->id, $logs[1]['user']['id']);
        $this->assertSame($id, MarketingSuppression::find($id)?->id);
    }
    public function test_company_suppression_blocks_its_contacts_and_email_scope_only_blocks_email(): void {
        $company = Company::create(['vcard' => "FN:Muster AG\nORG:Muster AG\n"]);
        $contact = Contact::create(['vcard' => "FN:Max Muster\n"]);
        $cc      = CompanyContact::create(['company_id' => $company->id, 'contact_id' => $contact->id, 'vcard' => "EMAIL:max@muster.example\n"]);
        $this->postJson('/api/marketing-suppressions', ['target' => 'company', 'company_id' => $company->id, 'reason' => 'objection', 'scope' => 'email'])->assertSuccessful();

        $payload = [...$this->prospectPayload($this->callInitiative, 'max@muster.example'), 'company_contact_id' => $cc->id];
        $this->postJson('/api/marketing/prospects', $payload)->assertSuccessful();
        $this->postJson('/api/marketing/prospects', [...$payload, 'marketing_initiative_id' => $this->mailInitiative->id])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'marketing_suppressed');
    }
}
