<?php

namespace Tests\Feature;

use App\Imports\MappingSuppliersImport;
use App\Models\MappingSupplier;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MappingSupplierLookupImportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['is_active' => true]);
        $this->user->assignRole(Role::create(['name' => 'super_admin', 'guard_name' => 'web']));
    }

    public function test_lookup_mengembalikan_nama_supplier_sesuai_sumber(): void
    {
        $this->supplier('internal', 'INT-001', 'PT INTERNAL SATU');
        $this->supplier('external', 'EXT-001', 'PT EXTERNAL SATU');

        $this->actingAs($this->user)
            ->getJson(route('mapping-suppliers.lookup', ['source' => 'internal', 'code' => 'INT-001']))
            ->assertOk()
            ->assertJson(['found' => true, 'name' => 'PT INTERNAL SATU']);

        $this->actingAs($this->user)
            ->getJson(route('mapping-suppliers.lookup', ['source' => 'external', 'code' => 'EXT-001']))
            ->assertOk()
            ->assertJson(['found' => true, 'name' => 'PT EXTERNAL SATU']);

        $this->actingAs($this->user)
            ->getJson(route('mapping-suppliers.lookup', ['source' => 'internal', 'code' => 'TIDAK-ADA']))
            ->assertOk()
            ->assertJson(['found' => false, 'name' => null]);
    }

    public function test_store_menolak_kode_yang_tidak_ada_di_master(): void
    {
        $this->supplier('external', 'EXT-001', 'PT EXTERNAL SATU');

        $this->actingAs($this->user)
            ->post(route('mapping-suppliers.store'), [
                'branch' => 'ALL',
                'kode_internal' => 'INT-TIDAK-ADA',
                'kode_external' => 'EXT-001',
                'nama_internal' => 'Nama Apa Saja',
                'nama_external' => 'PT EXTERNAL SATU',
            ])
            ->assertSessionHasErrors('kode_internal');

        $this->assertDatabaseCount('mapping_suppliers', 0);

        $this->supplier('internal', 'INT-001', 'PT INTERNAL SATU');

        $this->actingAs($this->user)
            ->post(route('mapping-suppliers.store'), [
                'branch' => 'JKT',
                'kode_internal' => 'INT-001',
                'kode_external' => 'EXT-001',
                'nama_internal' => 'PT INTERNAL SATU',
                'nama_external' => 'PT EXTERNAL SATU',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('mapping_suppliers', [
            'branch' => 'JKT',
            'kode_internal' => 'INT-001',
            'kode_external' => 'EXT-001',
        ]);

        // Satu kode internal hanya boleh punya satu mapping.
        $this->actingAs($this->user)
            ->post(route('mapping-suppliers.store'), [
                'branch' => 'ALL',
                'kode_internal' => 'INT-001',
                'kode_external' => 'EXT-001',
                'nama_internal' => 'PT INTERNAL SATU',
                'nama_external' => 'PT EXTERNAL SATU',
            ])
            ->assertSessionHasErrors('kode_internal');
    }

    public function test_update_mengizinkan_kode_lama_tanpa_master_tapi_menolak_kode_baru_tidak_dikenal(): void
    {
        $this->supplier('external', 'EXT-001', 'PT EXTERNAL SATU');

        $mapping = MappingSupplier::create([
            'branch' => 'ALL',
            'kode_internal' => 'LEGACY-001',
            'kode_external' => 'EXT-001',
            'nama_internal' => 'LEGACY-001',
            'nama_external' => 'PT EXTERNAL SATU',
        ]);

        // Kode internal legacy tidak ada di master; simpan ulang tanpa ganti kode harus boleh.
        $this->actingAs($this->user)
            ->put(route('mapping-suppliers.update', $mapping), [
                'branch' => 'ALL',
                'kode_internal' => 'LEGACY-001',
                'kode_external' => 'EXT-001',
                'nama_internal' => 'LEGACY-001',
                'nama_external' => 'PT EXTERNAL SATU',
            ])
            ->assertSessionHasNoErrors();

        // Mengganti kode internal ke kode yang tidak ada di master harus ditolak.
        $this->actingAs($this->user)
            ->put(route('mapping-suppliers.update', $mapping), [
                'branch' => 'ALL',
                'kode_internal' => 'INT-TIDAK-ADA',
                'kode_external' => 'EXT-001',
                'nama_internal' => 'X',
                'nama_external' => 'PT EXTERNAL SATU',
            ])
            ->assertSessionHasErrors('kode_internal');
    }

    public function test_import_format_baru_memakai_nama_master_dan_mencatat_perlu_perhatian(): void
    {
        $this->supplier('internal', 'INT-A', 'INTERNAL A');
        $this->supplier('internal', 'INT-B', 'INTERNAL B');
        $this->supplier('external', 'EXT-A', 'EXTERNAL A');
        $this->supplier('external', 'EXT-B', 'EXTERNAL B');

        $path = $this->xlsx([
            ['Kode Internal', 'Kode External', 'Cabang'],
            ['INT-A', 'EXT-A', 'JKT'],
            ['INT-B', 'EXT-B', ''],
            ['TIDAK-ADA', 'EXT-B', 'ALL'],
        ]);

        $import = new MappingSuppliersImport('ALL');
        Excel::import($import, $path);
        @unlink($path);

        $this->assertSame(3, $import->getCreatedCount());
        $this->assertSame(0, $import->getUpdatedCount());
        $this->assertSame(0, $import->getSkippedCount());
        $this->assertSame(1, $import->getAttentionCount());
        $this->assertSame(1, $import->getDuplicateCount());

        $this->assertDatabaseHas('mapping_suppliers', [
            'branch' => 'JKT',
            'kode_internal' => 'INT-A',
            'kode_external' => 'EXT-A',
            'nama_internal' => 'INTERNAL A',
            'nama_external' => 'EXTERNAL A',
        ]);

        // Cabang kosong memakai default ALL.
        $this->assertDatabaseHas('mapping_suppliers', [
            'branch' => 'ALL',
            'kode_internal' => 'INT-B',
            'kode_external' => 'EXT-B',
        ]);

        // Tanpa master internal -> nama memakai kode dan dicatat di peringatan.
        $this->assertDatabaseHas('mapping_suppliers', [
            'branch' => 'ALL',
            'kode_internal' => 'TIDAK-ADA',
            'kode_external' => 'EXT-B',
            'nama_internal' => 'TIDAK-ADA',
        ]);

        $this->assertNotEmpty($import->getWarnings());

        // Import ulang file yang sama: tidak menambah baris baru.
        $path = $this->xlsx([
            ['Kode Internal', 'Kode External', 'Cabang'],
            ['INT-A', 'EXT-A', 'JKT'],
            ['INT-B', 'EXT-B', ''],
            ['TIDAK-ADA', 'EXT-B', 'ALL'],
        ]);

        $again = new MappingSuppliersImport('ALL');
        Excel::import($again, $path);
        @unlink($path);

        $this->assertSame(0, $again->getCreatedCount());
        $this->assertSame(3, $again->getUpdatedCount());
        $this->assertSame(3, MappingSupplier::count());
    }

    public function test_import_format_lama_dengan_kolom_id_tetap_didukung(): void
    {
        $this->supplier('internal', 'INT-OLD', 'INTERNAL OLD');
        $this->supplier('external', 'EXT-OLD', 'EXTERNAL OLD');

        $path = $this->xlsx([
            ['ID', 'VendorID_Internal', 'VendorID_External', 'VendorName_Internal', 'VendorName_External'],
            [1, 'INT-OLD', 'EXT-OLD', 'Nama File Internal', 'Nama File External'],
        ]);

        $import = new MappingSuppliersImport('ALL');
        Excel::import($import, $path);
        @unlink($path);

        $this->assertSame(1, $import->getCreatedCount());

        // Nama diambil dari master, bukan dari kolom nama di file.
        $this->assertDatabaseHas('mapping_suppliers', [
            'branch' => 'ALL',
            'kode_internal' => 'INT-OLD',
            'kode_external' => 'EXT-OLD',
            'nama_internal' => 'INTERNAL OLD',
            'nama_external' => 'EXTERNAL OLD',
            'source_id' => 1,
        ]);
    }

    private function supplier(string $sourceType, string $code, string $name): Supplier
    {
        return Supplier::create([
            'source_type' => $sourceType,
            'supplier_code' => $code,
            'supplier_name' => $name,
            'currency' => 'IDR',
            'status' => 'ACTIVE',
        ]);
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function xlsx(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'mapping-vendor') . '.xlsx';

        $book = new Spreadsheet();
        $book->getActiveSheet()->fromArray($rows, null, 'A1');

        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();

        return $path;
    }
}
