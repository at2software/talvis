<?php

namespace Tests\Feature\Invoicing;

use App\Models\Company;
use App\Models\Focus;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('database')]
class CreateInvoiceItemFromFociTest extends TestCase {
    use DatabaseTransactions;

    protected function setUp(): void {
        parent::setUp();
        Storage::fake();
    }
    private function pm(): User {
        $user = User::factory()->create();
        $user->assignRole('project_manager');
        return $user;
    }
    private function focusOf(Model $parent, array $attributes = []): Focus {
        return Focus::factory()->forParent($parent)->create(['duration' => 1.5, ...$attributes]);
    }
    private function productWithTemplates(int $templates): Product {
        $product = Product::create(['name' => 'Support']);
        for ($i = 0; $i < $templates; $i++) {
            InvoiceItem::factory()->net(100)->create(['product_id' => $product->id, 'position' => $i]);
        }
        return $product;
    }
    private function create(Model $parent, array $focusIds, Product $product, float $duration = 3) {
        return $this->actingAs($this->pm())->postJson('/api/foci/create-items/'.$parent->getTable().'/'.$parent->id, [
            'itemIds'   => array_map('strval', $focusIds),
            'desc'      => 'support',
            'duration'  => $duration,
            'productId' => (string)$product->id,
        ]);
    }
    private function createdItemsOf(Model $parent, Product $product) {
        return InvoiceItem::where('product_source_id', $product->id)->where($parent instanceof Project ? 'project_id' : 'company_id', $parent->id)->get();
    }
    public function test_creates_exactly_one_item_even_for_products_with_several_templates(): void {
        $project = Project::factory()->create();
        $product = $this->productWithTemplates(2);
        $a       = $this->focusOf($project);
        $b       = $this->focusOf($project);

        $response = $this->create($project, [$a->id, $b->id], $product)->assertOk();

        $items = $this->createdItemsOf($project, $product);
        $this->assertCount(1, $items);
        $this->assertSame($items->first()->id, $response->json('id'));
        $this->assertEquals(3, $items->first()->qty);
        $this->assertSame($items->first()->id, $a->fresh()->invoiced_in_item_id);
        $this->assertSame($items->first()->id, $b->fresh()->invoiced_in_item_id);
    }
    public function test_a_repeated_submit_creates_no_second_item(): void {
        $company = Company::factory()->create();
        $product = $this->productWithTemplates(1);
        $a       = $this->focusOf($company);

        $this->create($company, [$a->id], $product)->assertOk();
        $this->create($company, [$a->id], $product)->assertUnprocessable()->assertJsonValidationErrors('itemIds');

        $items = $this->createdItemsOf($company, $product);
        $this->assertCount(1, $items);
        $this->assertSame($items->first()->id, $a->fresh()->invoiced_in_item_id);
    }
    public function test_rejects_foci_of_another_parent(): void {
        $project = Project::factory()->create();
        $foreign = $this->focusOf(Project::factory()->create());
        $product = $this->productWithTemplates(1);

        $this->create($project, [$foreign->id], $product)->assertUnprocessable();

        $this->assertCount(0, $this->createdItemsOf($project, $product));
        $this->assertNull($foreign->fresh()->invoiced_in_item_id);
    }
}
