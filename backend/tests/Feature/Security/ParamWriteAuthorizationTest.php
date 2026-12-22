<?php

namespace Tests\Feature\Security;

use App\Models\Param;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ParamWriteAuthorizationTest extends TestCase {
    use DatabaseTransactions;

    private function userWithRoles(string ...$roles): User {
        $user     = new User;
        $user->id = 1;
        return $user->setRelation('roles', collect($roles)->map(fn ($name) => new Role(['name' => $name])));
    }
    public function test_global_params_are_admin_only_by_default(): void {
        $this->actingAs($this->userWithRoles('project_manager'));

        $this->putJson('/api/params/INVOICE_NO_CURRENT', ['value' => 1])->assertForbidden();
        $this->postJson('/api/params/INVOICE_NO_CURRENT', ['value' => 1])->assertForbidden();
        $this->deleteJson('/api/params/INVOICE_NO_CURRENT')->assertForbidden();
    }
    public function test_roles_from_the_param_config_grant_write_access(): void {
        $this->assertTrue(Param::isWritableBy('MARKETING_DOCUMENTS_DESC', $this->userWithRoles('marketing')));
        $this->assertFalse(Param::isWritableBy('INVOICE_NO_CURRENT', $this->userWithRoles('marketing')));
        $this->assertTrue(Param::isWritableBy('INVOICE_NO_CURRENT', $this->userWithRoles('admin')));
    }
    public function test_user_params_of_another_user_are_forbidden(): void {
        $this->actingAs($this->userWithRoles('hr', 'project_manager'));

        $this->getJson('/api/users/2/params/WEBDAV_TOKEN')->assertForbidden();
        $this->getJson('/api/users/2/params/WEBDAV_TOKEN/history')->assertForbidden();
        $this->postJson('/api/users/2/params/WEBDAV_TOKEN', ['value' => 'x'])->assertForbidden();
        $this->putJson('/api/users/2/params/WEBDAV_TOKEN', ['value' => 'x'])->assertForbidden();
        $this->deleteJson('/api/users/2/params/WEBDAV_TOKEN')->assertForbidden();
    }
    public function test_company_and_project_params_are_forbidden_without_a_business_role(): void {
        $this->actingAs($this->userWithRoles('user'));

        foreach (['companies', 'projects'] as $prefix) {
            $this->getJson("/api/$prefix/1/params/INVOICE_PAYMENT_DURATION")->assertForbidden();
            $this->getJson("/api/$prefix/1/params/INVOICE_PAYMENT_DURATION/history")->assertForbidden();
            $this->postJson("/api/$prefix/1/params/INVOICE_PAYMENT_DURATION", ['value' => 1])->assertForbidden();
            $this->putJson("/api/$prefix/1/params/INVOICE_PAYMENT_DURATION", ['value' => 1])->assertForbidden();
            $this->deleteJson("/api/$prefix/1/params/INVOICE_PAYMENT_DURATION")->assertForbidden();
        }
    }
    public function test_direct_debit_params_of_a_company_are_financial_only(): void {
        $this->actingAs($this->userWithRoles('project_manager', 'invoicing'));

        $this->getJson('/api/companies/1/params/INVOICE_DD_IBAN')->assertForbidden();
        $this->getJson('/api/companies/1/params/INVOICE_DD_IBAN/history')->assertForbidden();
        $this->putJson('/api/companies/1/params/INVOICE_DD_IBAN', ['value' => 'DE44500105175407324931'])->assertForbidden();
        $this->postJson('/api/companies/1/params/INVOICE_DD_MANDATE', ['value' => 'x'])->assertForbidden();
        $this->deleteJson('/api/companies/1/params/INVOICE_DD_BIC')->assertForbidden();
    }
    public function test_business_roles_pass_the_object_param_gate(): void {
        $this->actingAs($this->userWithRoles('project_manager'));
        $this->getJson('/api/projects/0/params/PROJECT_PREFIX')->assertNotFound();

        $this->actingAs($this->userWithRoles('financial'));
        $this->getJson('/api/companies/0/params/INVOICE_DD_IBAN')->assertNotFound();
    }
    public function test_global_param_routes_do_not_reach_model_params(): void {
        $this->actingAs($this->userWithRoles('user'));

        $this->getJson('/api/params/INVOICE_DD_IBAN/company/1')->assertNotFound();
        $this->getJson('/api/params/WEBDAV_TOKEN/user/2')->assertNotFound();
        $this->getJson('/api/params/WEBDAV_TOKEN/user/2/history')->assertNotFound();
        $this->putJson('/api/params/INVOICE_DD_IBAN/company/1', ['value' => 'x'])->assertNotFound();
    }
}
