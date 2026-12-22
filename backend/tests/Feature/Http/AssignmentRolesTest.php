<?php

namespace Tests\Feature\Http;

use App\Models\AssignmentRole;
use App\Models\Company;
use App\Models\CompanyContact;
use App\Models\Contact;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use PHPUnit\Framework\Attributes\Group;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

#[Group('database')]
class AssignmentRolesTest extends TestCase {
    use DatabaseTransactions;

    protected function setUp(): void {
        parent::setUp();
        Bus::fake();
        Role::findOrCreate('project_manager', 'api');
    }
    private function roleIds(string ...$names): array {
        return collect($names)->map(fn ($name) => AssignmentRole::firstOrCreate(['name' => $name])->id)->sort()->values()->all();
    }
    public function test_the_creator_of_a_new_project_is_its_project_manager(): void {
        $creator = User::factory()->create();
        $this->actingAs($creator);

        $project = Company::factory()->create()->createProject('Shop');

        $this->assertSame([AssignmentRole::PROJECT_MANAGER], $project->assignees()->whereAssignee($creator)->sole()->role_names);
    }
    private function manager(): User {
        $manager = User::factory()->create();
        $manager->assignRole('project_manager');
        return $manager;
    }
    private function addUserTo(string $path, User $user): array {
        return $this->actingAs($this->manager())
            ->postJson($path, ['class' => 'user', 'id' => $user->id])
            ->assertSuccessful()
            ->json('role_names');
    }
    public function test_a_user_added_to_a_project_with_a_lead_developer_becomes_a_developer(): void {
        $project = Project::factory()->create();
        $project->addAssignee(User::factory()->create(), AssignmentRole::LEAD_DEVELOPER);

        $roleNames = $this->addUserTo("/api/projects/{$project->id}/assignees", User::factory()->create());

        $this->assertSame([AssignmentRole::DEVELOPER], $roleNames);
    }
    public function test_the_first_user_added_to_a_project_without_a_lead_developer_also_becomes_lead_developer(): void {
        $project = Project::factory()->create();

        $first  = $this->addUserTo("/api/projects/{$project->id}/assignees", User::factory()->create());
        $second = $this->addUserTo("/api/projects/{$project->id}/assignees", User::factory()->create());

        $this->assertEqualsCanonicalizing([AssignmentRole::DEVELOPER, AssignmentRole::LEAD_DEVELOPER], $first);
        $this->assertSame([AssignmentRole::DEVELOPER], $second);
    }
    public function test_a_user_added_to_a_company_becomes_a_developer_only(): void {
        $company = Company::factory()->create();

        $roleNames = $this->addUserTo("/api/companies/{$company->id}/assignees", User::factory()->create());

        $this->assertSame([AssignmentRole::DEVELOPER], $roleNames);
    }
    public function test_a_company_contact_added_to_a_project_becomes_a_customer(): void {
        $company = Company::factory()->create();
        $contact = CompanyContact::create(['company_id' => $company->id, 'contact_id' => Contact::create(['vcard' => "FN:Max Muster\n"])->id, 'vcard' => "EMAIL:max@muster.example\n"]);
        $project = Project::factory()->create();

        $this->actingAs($this->manager())
            ->postJson("/api/projects/{$project->id}/assignees", ['class' => 'company_contact', 'id' => $contact->id])
            ->assertSuccessful()
            ->assertJsonPath('role_names', [AssignmentRole::CUSTOMER]);
    }
    public function test_a_project_manager_may_give_an_assignee_several_roles_and_take_them_all_away(): void {
        $manager    = User::factory()->create();
        $manager->assignRole('project_manager');
        $assignment = Project::factory()->create()->addAssignee(User::factory()->create(), AssignmentRole::DEVELOPER);
        $roleIds    = $this->roleIds(AssignmentRole::LEAD_DEVELOPER, AssignmentRole::SECURITY, AssignmentRole::UI_UX);

        $this->actingAs($manager)->putJson("/api/assignments/{$assignment->id}", ['role_ids' => array_reverse($roleIds)])
            ->assertOk()
            ->assertJsonPath('role_ids', $roleIds);
        $this->putJson("/api/assignments/{$assignment->id}", ['role_ids' => []])->assertOk()->assertJsonPath('role_ids', []);

        $this->assertSame([], $assignment->fresh()->role_ids);
    }
    public function test_an_assignee_may_save_their_hours_but_not_change_their_roles(): void {
        $user       = User::factory()->create();
        $assignment = Project::factory()->create()->addAssignee($user, AssignmentRole::DEVELOPER);
        $unchanged  = $assignment->role_ids;

        $this->actingAs($user)->putJson("/api/assignments/{$assignment->id}", ['role_ids' => $unchanged, 'hours_weekly' => 4])->assertOk();
        $this->putJson("/api/assignments/{$assignment->id}", ['role_ids' => $this->roleIds(AssignmentRole::LEAD_DEVELOPER)])->assertForbidden();

        $this->assertSame($unchanged, $assignment->fresh()->role_ids);
    }
}
