<?php

namespace Tests\Feature;

use App\Imports\MappingCustomersImport;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\MappingCustomer;
use App\Models\PaymentTerm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MappingCustomerLookupImportTest extends TestCase
{
    use RefreshDatabase;

    private CustomerGroup $group;
    private PaymentTerm $term;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->group = CustomerGroup::create([
            'group_code' => 'GRP-001',
            'group_name' => 'Distributor',
            'status' => 'ACTIVE',
        ]);

        $this->term = PaymentTerm::create([
            'term_code' => 'COD',
            'term_name' => 'Cash On Delivery',
            'days' => 0,
            'status' => 'ACTIVE',
        ]);

        $this->user = User::factory()->create(['is_active' => true]);
        $this->user->assignRole(Role::create(['name' => 'super_admin', 'guard_name' => 'web']));
    }

    public function test_lookup_mengembalikan_nama_customer_sesuai_sumber(): void
    {
        $this->customer('internal', 'INT-001', 'PT INTERNAL SATU');
        $this->customer('external', 'EXT-001', 'PT EXTERNAL SATU');

        $this->actingAs($this->user)
            ->getJson(route('mapping-customers.lookup', ['source' => 'internal', 'code' => 'INT-001']))
            ->assertOk()
            ->assertJson(['found' => true, 'name' => 'PT INTERNAL SATU']);

        $this->actingAs($this->user)
            ->getJson(route('mapping-customers.lookup', ['source' => 'external', 'code' => 'EXT-001']))
            ->assertOk()
            ->assertJson(['found' => true, 'name' => 'PT EXTERNAL SATU']);

        $this->actingAs($this->user)
            ->getJson(route('mapping-customers.lookup', ['source' => 'internal', 'code' => 'TIDAK-ADA']))
            ->assertOk()
            ->assertJson(['found' => false, 'name' => null]);
    }

    public function test_store_menolak_kode_yang_tidak_ada_di_master(): void
    {
        $this->customer('external', 'EXT-001', 'PT EXTERNAL SATU');

        $this->actingAs($this->user)
            ->post(route('mapping-customers.store'), [
                'branch' => 'JKT',
                'kode_internal' => 'INT-TIDAK-ADA',
                'kode_external' => 'EXT-001',
                'nama_internal' => 'Nama Apa Saja',
                'nama_external' => 'PT EXTERNAL SATU',
            ])
            ->assertSessionHasErrors('kode_internal');

        $this->assertDatabaseCount('mapping_customers', 0);

        $this->customer('internal', 'INT-001', 'PT INTERNAL SATU');

        $this->actingAs($this->user)
            ->post(route('mapping-customers.store'), [
                'branch' => 'JKT',
                'kode_internal' => 'INT-001',
                'kode_external' => 'EXT-001',
                'nama_internal' => 'PT INTERNAL SATU',
                'nama_external' => 'PT EXTERNAL SATU',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('mapping_customers', [
            'branch' => 'JKT',
            'kode_internal' => 'INT-001',
            'kode_external' => 'EXT-001',
        ]);
    }

    public function test_update_mengizinkan_kode_lama_tanpa_master_tapi_menolak_kode_baru_tidak_dikenal(): void
    {
        $this->customer('external', 'EXT-001', 'PT EXTERNAL SATU');

        $mapping = MappingCustomer::create([
            'branch' => 'JKT',
            'kode_internal' => 'LEGACY-001',
            'kode_external' => 'EXT-001',
            'nama_internal' => 'LEGACY-001',
            'nama_external' => 'PT EXTERNAL SATU',
        ]);

        // Kode internal legacy tidak ada di master; simpan ulang tanpa ganti kode harus boleh.
        $this->actingAs($this->user)
            ->put(route('mapping-customers.update', $mapping), [
                'branch' => 'JKT',
                'kode_internal' => 'LEGACY-001',
                'kode_external' => 'EXT-001',
                'nama_internal' => 'LEGACY-001',
                'nama_external' => 'PT EXTERNAL SATU',
            ])
            ->assertSessionHasNoErrors();

        // Mengganti kode internal ke kode yang tidak ada di master harus ditolak.
        $this->actingAs($this->user)
            ->put(route('mapping-customers.update', $mapping), [
                'branch' => 'JKT',
                'kode_internal' => 'INT-TIDAK-ADA',
                'kode_external' => 'EXT-001',
                'nama_internal' => 'X',
                'nama_external' => 'PT EXTERNAL SATU',
            ])
            ->assertSessionHasErrors('kode_internal');
    }

    public function test_import_format_baru_memakai_nama_master_dan_mencatat_perlu_perhatian(): void
    {
        $this->customer('internal', 'INT-A', 'INTERNAL A');
        $this->customer('internal', 'INT-B', 'INTERNAL B');
        $this->customer('external', 'EXT-A', 'EXTERNAL A');
        $this->customer('external', 'EXT-B', 'EXTERNAL B');
        $this->customer('external', 'SBY-EXT-C', 'EXTERNAL SBY C');

        $path = $this->xlsx([
            ['Kode Internal', 'Kode External'],
            ['INT-A', 'EXT-A'],
            ['INT-B', 'EXT-B'],
            ['TIDAK-ADA', 'EXT-B'],
            ['INT-A', 'EXT-B'],
            ['INT-B', 'SBY-EXT-C'],
        ]);

        $import = new MappingCustomersImport('JKT');
        Excel::import($import, $path);
        @unlink($path);

        $this->assertSame(5, $import->getCreatedCount());
        $this->assertSame(0, $import->getUpdatedCount());
        $this->assertSame(0, $import->getSkippedCount());
        $this->assertSame(1, $import->getAttentionCount());
        $this->assertSame(1, $import->getDuplicateCount());

        $this->assertDatabaseHas('mapping_customers', [
            'branch' => 'JKT',
            'kode_internal' => 'INT-A',
            'kode_external' => 'EXT-A',
            'nama_internal' => 'INTERNAL A',
            'nama_external' => 'EXTERNAL A',
        ]);

        // Tanpa master internal -> nama memakai kode dan dicatat di peringatan.
        $this->assertDatabaseHas('mapping_customers', [
            'branch' => 'JKT',
            'kode_internal' => 'TIDAK-ADA',
            'nama_internal' => 'TIDAK-ADA',
        ]);

        // Kode external berawalan SBY otomatis masuk cabang SBY.
        $this->assertDatabaseHas('mapping_customers', [
            'branch' => 'SBY',
            'kode_internal' => 'INT-B',
            'kode_external' => 'SBY-EXT-C',
        ]);

        $this->assertNotEmpty($import->getWarnings());

        // Import ulang file yang sama: tidak menambah baris baru.
        $path = $this->xlsx([
            ['Kode Internal', 'Kode External'],
            ['INT-A', 'EXT-A'],
            ['INT-B', 'EXT-B'],
            ['TIDAK-ADA', 'EXT-B'],
            ['INT-A', 'EXT-B'],
            ['INT-B', 'SBY-EXT-C'],
        ]);

        $again = new MappingCustomersImport('JKT');
        Excel::import($again, $path);
        @unlink($path);

        $this->assertSame(0, $again->getCreatedCount());
        $this->assertSame(5, $again->getUpdatedCount());
        $this->assertSame(5, MappingCustomer::count());
    }

    public function test_import_format_lama_dengan_kolom_id_tetap_didukung(): void
    {
        $this->customer('internal', 'INT-OLD', 'INTERNAL OLD');
        $this->customer('external', 'EXT-OLD', 'EXTERNAL OLD');

        $path = $this->xlsx([
            ['ID', 'CustomerID_Internal', 'CustomerID_External', 'CustomerName_Internal', 'CustomerName_External'],
            [1, 'INT-OLD', 'EXT-OLD', 'Nama File Internal', 'Nama File External'],
        ]);

        $import = new MappingCustomersImport('JKT');
        Excel::import($import, $path);
        @unlink($path);

        $this->assertSame(1, $import->getCreatedCount());

        // Nama diambil dari master, bukan dari kolom nama di file.
        $this->assertDatabaseHas('mapping_customers', [
            'branch' => 'JKT',
            'kode_internal' => 'INT-OLD',
            'kode_external' => 'EXT-OLD',
            'nama_internal' => 'INTERNAL OLD',
            'nama_external' => 'EXTERNAL OLD',
            'source_id' => 1,
        ]);
    }

    private function customer(string $sourceType, string $code, string $name): Customer
    {
        return Customer::create([
            'source_type' => $sourceType,
            'customer_code' => $code,
            'customer_name' => $name,
            'customer_group_id' => $this->group->id,
            'customer_type' => 'CORPORATE',
            'payment_term_id' => $this->term->id,
            'credit_limit' => 0,
            'status' => 'ACTIVE',
        ]);
    }

    /**
     * @param array<int, array<int, mixed>> $rows
     */
    private function xlsx(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'mapping-xlsx') . '.xlsx';

        $book = new Spreadsheet();
        $book->getActiveSheet()->fromArray($rows, null, 'A1');

        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();

        return $path;
    }
}
