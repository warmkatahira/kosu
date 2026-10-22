<?php

namespace Tests\Feature;

use App\Models\Base;
use App\Models\Customer;
use App\Models\CustomerTab;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class CustomerMasterTest extends TestCase
{
    use RefreshDatabase;

    private Base $base;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = Base::factory()->create();
        $this->manager = User::factory()->baseManager()->for($this->base)->create();
    }

    public function test_csv_import_creates_and_updates(): void
    {
        $existing = Customer::factory()->for($this->base)->create(['name' => '旧名', 'sort_order' => 1]);

        $csv = "\xEF\xBB\xBFID,荷主名,表示順,有効\n{$existing->id},新名,5,0\n,追加の荷主,20,\n";

        $this->actingAs($this->manager)
            ->post(route('admin.customers.import'), ['csv' => UploadedFile::fake()->createWithContent('customers.csv', $csv)])
            ->assertRedirect(route('admin.customers.index'))
            ->assertSessionHas('status', 'CSVを取り込みました（追加 1 件 ／ 更新 1 件）。');

        $existing->refresh();
        $this->assertSame('新名', $existing->name);
        $this->assertSame(5, $existing->sort_order);
        $this->assertFalse($existing->is_active);
        $this->assertDatabaseHas('customers', ['base_id' => $this->base->id, 'name' => '追加の荷主', 'sort_order' => 20, 'is_active' => true]);
    }

    public function test_csv_import_reads_shift_jis(): void
    {
        $csv = mb_convert_encoding("ID,荷主名,表示順,有効\n,エクセルの荷主,1,1\n", 'SJIS-win', 'UTF-8');

        $this->actingAs($this->manager)
            ->post(route('admin.customers.import'), ['csv' => UploadedFile::fake()->createWithContent('customers.csv', $csv)])
            ->assertRedirect(route('admin.customers.index'));

        $this->assertDatabaseHas('customers', ['name' => 'エクセルの荷主']);
    }

    public function test_csv_import_imports_nothing_when_any_row_has_error(): void
    {
        $otherBaseCustomer = Customer::factory()->create();

        $csv = "ID,荷主名,表示順,有効\n,正しい行,1,1\n,,2,1\n{$otherBaseCustomer->id},他拠点,3,1\n";

        $this->actingAs($this->manager)
            ->post(route('admin.customers.import'), ['csv' => UploadedFile::fake()->createWithContent('customers.csv', $csv)])
            ->assertSessionHasErrors('csv');

        $this->assertDatabaseMissing('customers', ['name' => '正しい行']);
    }

    public function test_csv_export_has_header_and_rows(): void
    {
        Customer::factory()->for($this->base)->create(['name' => '出力される荷主']);

        $content = $this->actingAs($this->manager)->get(route('admin.customers.export'))->assertOk()->streamedContent();

        $this->assertStringContainsString('ID,荷主名,表示順,有効', $content);
        $this->assertStringContainsString('出力される荷主', $content);
    }

    public function test_admin_creates_tab_and_links_customers(): void
    {
        $admin = User::factory()->admin()->create();
        [$a, $b] = Customer::factory()->for($this->base)->count(2)->create();

        $this->actingAs($admin)
            ->post(route('admin.customer-tabs.store'), ['name' => '通販', 'sort_order' => 1, 'customer_ids' => [$a->id]])
            ->assertRedirect(route('admin.customer-tabs.index'));

        $tab = CustomerTab::sole();
        $this->assertSame($this->base->id, $tab->base_id);
        $this->assertSame([$a->id], $tab->customers()->pluck('customers.id')->all());
    }

    public function test_tab_cannot_be_named_all(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.customer-tabs.store'), ['name' => '全て'])
            ->assertSessionHasErrors('name');
    }

    public function test_base_manager_links_only_own_base_tabs(): void
    {
        $customer = Customer::factory()->for($this->base)->create();
        $myTab = CustomerTab::factory()->for($this->base)->create();
        $otherTab = CustomerTab::factory()->create();

        $this->actingAs($this->manager)
            ->put(route('admin.customers.update', $customer), ['name' => $customer->name, 'tab_ids' => [$otherTab->id], 'is_active' => '1'])
            ->assertSessionHasErrors('tab_ids.0');

        $this->actingAs($this->manager)
            ->put(route('admin.customers.update', $customer), ['name' => $customer->name, 'tab_ids' => [$myTab->id], 'is_active' => '1'])
            ->assertRedirect(route('admin.customers.index'));

        $this->assertSame([$myTab->id], $customer->tabs()->pluck('customer_tabs.id')->all());
    }
}
