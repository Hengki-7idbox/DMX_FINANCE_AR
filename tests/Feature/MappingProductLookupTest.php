<?php

namespace Tests\Feature;

use App\Models\DetailSaleItem;
use App\Models\MappingProduct;
use App\Models\User;
use App\Services\AccurateApiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MappingProductLookupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_lookup_internal_memakai_riwayat_sales(): void
    {
        $this->salesItem(DetailSaleItem::SOURCE_INTERNAL, 'CHF029.3.5', 'Nama Paling Sering', 3);
        $this->salesItem(DetailSaleItem::SOURCE_INTERNAL, 'CHF029.3.5', 'Nama Lain', 1);

        $this->actingAs($this->admin())
            ->getJson(route('mapping-products.lookup', ['side' => 'internal', 'code' => 'CHF029.3.5']))
            ->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('name', 'Nama Paling Sering')
            ->assertJsonPath('source', 'sales');
    }

    public function test_lookup_memprioritaskan_mapping_lama(): void
    {
        MappingProduct::create([
            'kode_item_internal' => 'INT-1',
            'kode_item_external' => 'EXT-1',
            'nama_item_internal' => 'Nama Mapping Internal',
            'nama_item_external' => 'Nama Mapping External',
        ]);

        $this->salesItem(DetailSaleItem::SOURCE_EXTERNAL, 'EXT-1', 'Nama Dari Sales');

        $this->actingAs($this->admin())
            ->getJson(route('mapping-products.lookup', ['side' => 'external', 'code' => 'EXT-1']))
            ->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('name', 'Nama Mapping External')
            ->assertJsonPath('source', 'mapping');
    }

    public function test_lookup_external_memakai_master_item_accurate(): void
    {
        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('configured')->once()->andReturn(true);
        $client->shouldReceive('get')->once()
            ->with('/accurate/api/item/list.do', [
                'filter.no.op' => 'EQUAL',
                'filter.no.val' => 'BK003-4.9',
                'sp.pageSize' => 1,
            ])
            ->andReturn([
                'ok' => true,
                'status' => 200,
                'body' => ['d' => [['id' => 1, 'no' => 'BK003-4.9', 'name' => 'Kiwi Sweet Green Jumbo']]],
                'message' => null,
            ]);
        $this->app->instance(AccurateApiClient::class, $client);

        $this->actingAs($this->admin())
            ->getJson(route('mapping-products.lookup', ['side' => 'external', 'code' => 'BK003-4.9']))
            ->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('name', 'Kiwi Sweet Green Jumbo')
            ->assertJsonPath('source', 'accurate');
    }

    public function test_lookup_kode_tidak_ditemukan(): void
    {
        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('configured')->once()->andReturn(false);
        $this->app->instance(AccurateApiClient::class, $client);

        $this->actingAs($this->admin())
            ->getJson(route('mapping-products.lookup', ['side' => 'external', 'code' => 'TIDAK-ADA']))
            ->assertOk()
            ->assertJsonPath('found', false)
            ->assertJsonPath('name', null);
    }

    public function test_halaman_memuat_lookup_nama_item(): void
    {
        $this->actingAs($this->admin())
            ->get(route('mapping-products.index'))
            ->assertOk()
            ->assertSee('PRODUCT_LOOKUP')
            ->assertSee('status_kode_internal')
            ->assertSee('status_kode_external');
    }

    private function admin(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']));

        return $user;
    }

    private function salesItem(string $source, string $code, string $description, int $times = 1): void
    {
        for ($i = 1; $i <= $times; $i++) {
            DetailSaleItem::create([
                'source_type' => $source,
                'doc_number' => 'TEST-' . $code . '-' . $i,
                'item_no' => $code,
                'item_description' => $description,
            ]);
        }
    }
}
