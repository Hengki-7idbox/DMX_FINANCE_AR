<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\PaymentTerm;
use App\Models\User;
use App\Services\AccurateApiClient;
use App\Services\AccurateCustomerSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AccurateCustomerSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        CustomerGroup::create(['group_code' => 'GRP-001', 'group_name' => 'Distributor', 'status' => 'ACTIVE']);
        CustomerGroup::create(['group_code' => 'GRP-002', 'group_name' => 'Corporate', 'status' => 'ACTIVE']);
        CustomerGroup::create(['group_code' => 'GRP-003', 'group_name' => 'Retail', 'status' => 'ACTIVE']);

        PaymentTerm::create(['term_code' => 'COD', 'term_name' => 'Cash On Delivery', 'days' => 0, 'status' => 'ACTIVE']);
        PaymentTerm::create(['term_code' => 'NET30', 'term_name' => 'Net 30 Days', 'days' => 30, 'status' => 'ACTIVE']);
    }

    public function test_mode_cepat_membuat_customer_baru_dan_mempertahankan_alamat_lama(): void
    {
        $existing = $this->customer('KTP-1', 'Nama Lama', [
            'address' => 'Alamat Lama',
            'city' => 'Jakarta',
            'tax_number' => '1234567890123456',
        ]);

        $client = Mockery::mock(AccurateApiClient::class);
        $this->app->instance(AccurateApiClient::class, $client);

        $stats = app(AccurateCustomerSync::class)->applyChunk([
            $this->row(['customerNo' => 'KTP-1', 'name' => 'Nama Baru', 'mobilePhone' => '08123']),
            $this->row(['customerNo' => 'KTP-2', 'name' => 'Customer Baru']),
        ]);

        $this->assertSame(1, $stats['created']);
        $this->assertSame(1, $stats['updated']);

        $existing->refresh();
        $this->assertSame('Nama Baru', $existing->customer_name);
        $this->assertSame('08123', $existing->phone);
        $this->assertSame('Alamat Lama', $existing->address);
        $this->assertSame('Jakarta', $existing->city);
        $this->assertSame('1234567890123456', $existing->tax_number);

        $baru = Customer::where('source_type', 'external')->where('customer_code', 'KTP-2')->firstOrFail();
        $this->assertSame('Customer Baru', $baru->customer_name);
        $this->assertSame('RETAIL', $baru->customer_type);
        $this->assertSame(
            CustomerGroup::where('group_code', 'GRP-003')->value('id'),
            $baru->customer_group_id
        );
    }

    public function test_wp_type_npwp_menjadi_corporate(): void
    {
        $client = Mockery::mock(AccurateApiClient::class);
        $this->app->instance(AccurateApiClient::class, $client);

        app(AccurateCustomerSync::class)->applyChunk([
            $this->row(['customerNo' => 'NPWP-1', 'name' => 'PT Contoh', 'wpType' => 'NPWP']),
        ]);

        $customer = Customer::where('customer_code', 'NPWP-1')->firstOrFail();
        $this->assertSame('CORPORATE', $customer->customer_type);
        $this->assertSame(
            CustomerGroup::where('group_code', 'GRP-002')->value('id'),
            $customer->customer_group_id
        );
    }

    public function test_mode_lengkap_mengisi_alamat_dan_termin_dari_detail(): void
    {
        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('get')->once()
            ->with('/accurate/api/customer/detail.do', ['id' => 501])
            ->andReturn([
                'ok' => true,
                'status' => 200,
                'body' => ['d' => [
                    'id' => 501,
                    'billStreet' => 'Jl. Baru No. 1',
                    'billCity' => 'Surabaya',
                    'term' => ['name' => 'Net 30', 'netDays' => 30],
                ]],
                'message' => null,
            ]);
        $this->app->instance(AccurateApiClient::class, $client);

        $stats = app(AccurateCustomerSync::class)->applyChunk([
            $this->row(['id' => 501, 'customerNo' => 'KTP-9', 'name' => 'Customer Detail']),
        ], true);

        $this->assertSame(1, $stats['created']);

        $customer = Customer::where('customer_code', 'KTP-9')->firstOrFail();
        $this->assertSame('Jl. Baru No. 1', $customer->address);
        $this->assertSame('Surabaya', $customer->city);
        $this->assertSame(PaymentTerm::where('term_code', 'NET30')->value('id'), $customer->payment_term_id);
    }

    public function test_customer_yang_tidak_ada_di_accurate_tidak_dihapus(): void
    {
        $this->customer('DB-ONLY', 'Hanya Di Database');

        $client = Mockery::mock(AccurateApiClient::class);
        $this->app->instance(AccurateApiClient::class, $client);

        app(AccurateCustomerSync::class)->applyChunk([
            $this->row(['customerNo' => 'KTP-3', 'name' => 'Dari Accurate']),
        ]);

        $this->assertNotNull(Customer::where('customer_code', 'DB-ONLY')->first());
        $this->assertNotNull(Customer::where('customer_code', 'KTP-3')->first());
    }

    public function test_endpoint_fast_sync_menyimpan_customer(): void
    {
        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('configured')->andReturn(true);
        $client->shouldReceive('get')->once()
            ->with('/accurate/api/customer/list.do', Mockery::on(function ($query) {
                return ($query['sp.page'] ?? null) === 1;
            }))
            ->andReturn([
                'ok' => true,
                'status' => 200,
                'body' => [
                    'd' => [$this->row(['customerNo' => 'KTP-API', 'name' => 'Customer API'])],
                    'sp' => ['pageCount' => 1],
                ],
                'message' => null,
            ]);
        $this->app->instance(AccurateApiClient::class, $client);

        $this->actingAs($this->admin())
            ->postJson(route('customers.sync-external'), ['mode' => 'fast'])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('stats.created', 1)
            ->assertJsonPath('total', 1);

        $this->assertDatabaseHas('customers', [
            'source_type' => 'external',
            'customer_code' => 'KTP-API',
            'customer_name' => 'Customer API',
        ]);
    }

    public function test_tombol_update_hanya_muncul_di_tab_external(): void
    {
        $this->actingAs($this->admin())
            ->get(route('customers.index', ['tab' => 'external']))
            ->assertOk()
            ->assertSee('Update Accurate Online');

        $this->actingAs($this->admin())
            ->get(route('customers.index', ['tab' => 'internal']))
            ->assertOk()
            ->assertDontSee('Update Accurate Online');
    }

    /**
     * @param  array<string,mixed>  $overrides
     * @return array<string,mixed>
     */
    private function row(array $overrides = []): array
    {
        return array_merge([
            'id' => 500,
            'customerNo' => 'KTP-X',
            'name' => 'Customer Test',
            'email' => null,
            'mobilePhone' => null,
            'workPhone' => null,
            'fax' => null,
            'npwpNo' => null,
            'nitku' => null,
            'wpType' => 'NIK',
            'suspended' => false,
        ], $overrides);
    }

    /**
     * @param  array<string,mixed>  $overrides
     */
    private function customer(string $code, string $name, array $overrides = []): Customer
    {
        return Customer::create(array_merge([
            'source_type' => 'external',
            'customer_code' => $code,
            'customer_name' => $name,
            'customer_group_id' => CustomerGroup::where('group_code', 'GRP-003')->value('id'),
            'customer_type' => 'RETAIL',
            'payment_term_id' => PaymentTerm::where('term_code', 'COD')->value('id'),
            'credit_limit' => 0,
            'status' => 'ACTIVE',
        ], $overrides));
    }

    private function admin(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']));

        return $user;
    }
}
