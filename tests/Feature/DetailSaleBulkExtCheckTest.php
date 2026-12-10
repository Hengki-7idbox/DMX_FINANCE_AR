<?php

namespace Tests\Feature;

use App\Models\DetailSale;
use App\Models\ExternalDocument;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DetailSaleBulkExtCheckTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::updateOrCreate(['key' => 'accurate_api_token'], ['value' => 'dummy-token']);
        Setting::updateOrCreate(['key' => 'accurate_signature_secret'], ['value' => 'dummy-secret']);
        Cache::put('accurate.host', 'https://accurate.test', 3600);
    }

    private function internalDoc(string $doc, string $date = '2026-10-05', string $source = DetailSale::SOURCE_INTERNAL): DetailSale
    {
        return DetailSale::create([
            'source_type' => $source,
            'doc_number' => $doc,
            'customer_code' => 'CASH 002 - C',
            'customer_name' => 'CASH - COD',
            'transaction_date' => $date,
            'description' => $doc,
            'invoice_amount' => 100000,
            'amount' => 100000,
            'tax_base' => 0,
            'discount' => 0,
            'return_amount' => 0,
            'owing' => 0,
            'payment_amount' => 100000,
            'calculate_field' => 100000,
        ]);
    }

    private function fakeList(array $rows, int $rowCount = null): void
    {
        Http::fake([
            '*accurate.test/accurate/api/*/list.do*' => Http::response([
                's' => true,
                'd' => $rows,
                'sp' => ['rowCount' => $rowCount ?? count($rows)],
            ]),
        ]);
    }

    private function postChunk(array $payload)
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']));

        return $this->actingAs($user)->postJson(route('detail-sales.check-ext.chunk'), array_merge([
            'date_from' => '2026-10-01',
            'date_to' => '2026-10-31',
            'type' => 'so',
            'page' => 1,
        ], $payload));
    }

    public function test_hanya_dokumen_internal_periode_itu_yang_dicatat(): void
    {
        $this->internalDoc('DMXS26100001');
        $this->internalDoc('DMXS26100002', '2026-10-06');
        $this->internalDoc('DMXS26110003', '2026-11-05'); // di luar periode
        $this->internalDoc('DMXS26100004', '2026-10-07', DetailSale::SOURCE_EXTERNAL);

        $this->fakeList([
            ['id' => 101, 'number' => 'DMXS26100001', 'status' => 'PROCEED'],
            ['id' => 102, 'number' => 'DMXS26100002', 'status' => 'PROCEED'],
            ['id' => 103, 'number' => 'DMXS26110003', 'status' => 'PROCEED'],
            ['id' => 104, 'number' => 'DMXS26100004', 'status' => 'PROCEED'],
            ['id' => 105, 'number' => 'TIDAK-ADA-DI-LOKAL', 'status' => 'PROCEED'],
        ], 5);

        $response = $this->postChunk(['type' => 'so']);

        $response->assertOk()->assertJson([
            'ok' => true,
            'processed' => 5,
            'matched' => 2,
            'created' => 2,
            'updated' => 0,
            'unchanged' => 0,
            'ignored' => 3,
            'has_more' => false,
        ]);

        $this->assertDatabaseHas('external_documents', ['doc_number' => 'DMXS26100001', 'type' => 'so', 'accurate_id' => 101]);
        $this->assertDatabaseHas('external_documents', ['doc_number' => 'DMXS26100002', 'type' => 'so', 'accurate_id' => 102]);
        $this->assertDatabaseMissing('external_documents', ['doc_number' => 'DMXS26110003']);
        $this->assertDatabaseMissing('external_documents', ['doc_number' => 'DMXS26100004']);
        $this->assertDatabaseMissing('external_documents', ['doc_number' => 'TIDAK-ADA-DI-LOKAL']);
    }

    public function test_status_lama_dipertahankan_bila_respons_list_tidak_membawa_status(): void
    {
        $this->internalDoc('DMXS26100010');

        ExternalDocument::create([
            'doc_number' => 'DMXS26100010',
            'type' => 'inv',
            'accurate_id' => 1,
            'accurate_number' => 'NOMOR-LAMA',
            'accurate_status' => 'SENT',
            'http_status' => 200,
        ]);

        // Invoice list biasanya tidak mengembalikan field status.
        $this->fakeList([
            ['id' => 999, 'number' => 'DMXS26100010'],
        ]);

        $response = $this->postChunk(['type' => 'inv']);

        $response->assertOk()->assertJson([
            'matched' => 1,
            'created' => 0,
            'updated' => 1,
            'unchanged' => 0,
        ]);

        $row = ExternalDocument::where('doc_number', 'DMXS26100010')->where('type', 'inv')->first();
        $this->assertSame(999, (int) $row->accurate_id);
        $this->assertSame('DMXS26100010', (string) $row->accurate_number);
        $this->assertSame('SENT', (string) $row->accurate_status);
    }

    public function test_dokumen_yang_sama_tidak_menambah_duplikat_dan_dihitung_tetap(): void
    {
        $this->internalDoc('DMXS26100020');

        ExternalDocument::create([
            'doc_number' => 'DMXS26100020',
            'type' => 'do',
            'accurate_id' => 202,
            'accurate_number' => 'DMXS26100020',
            'accurate_status' => 'INVOICED',
            'http_status' => 200,
        ]);

        $this->fakeList([
            ['id' => 202, 'number' => 'DMXS26100020', 'status' => 'INVOICED'],
        ]);

        $response = $this->postChunk(['type' => 'do']);

        $response->assertOk()->assertJson([
            'matched' => 1,
            'created' => 0,
            'updated' => 0,
            'unchanged' => 1,
        ]);

        $this->assertSame(1, ExternalDocument::where('doc_number', 'DMXS26100020')->where('type', 'do')->count());
    }

    public function test_baris_soft_delete_dipulihkan(): void
    {
        $this->internalDoc('DMXS26100030');

        $row = ExternalDocument::create([
            'doc_number' => 'DMXS26100030',
            'type' => 'so',
            'accurate_id' => 301,
            'accurate_number' => 'DMXS26100030',
            'accurate_status' => 'PROCEED',
            'http_status' => 200,
        ]);
        $row->delete();

        $this->fakeList([
            ['id' => 301, 'number' => 'DMXS26100030', 'status' => 'PROCEED'],
        ]);

        $response = $this->postChunk(['type' => 'so']);

        $response->assertOk()->assertJson(['matched' => 1, 'created' => 1]);

        $this->assertDatabaseHas('external_documents', [
            'doc_number' => 'DMXS26100030',
            'type' => 'so',
            'deleted_at' => null,
        ]);
    }

    public function test_tidak_membuat_baris_mirror_di_tab_external(): void
    {
        $this->internalDoc('DMXS26100040');

        $this->fakeList([
            ['id' => 401, 'number' => 'DMXS26100040', 'status' => 'PROCEED'],
        ]);

        $this->postChunk(['type' => 'inv']);

        $this->assertSame(
            0,
            DetailSale::where('source_type', DetailSale::SOURCE_EXTERNAL)->count()
        );
    }

    public function test_has_more_mengikuti_jumlah_halaman(): void
    {
        $this->internalDoc('DMXS26100050');

        $this->fakeList([
            ['id' => 501, 'number' => 'DMXS26100050', 'status' => 'PROCEED'],
        ], 250);

        $this->postChunk(['type' => 'so', 'page' => 1])
            ->assertOk()
            ->assertJson(['has_more' => true]);

        $this->postChunk(['type' => 'so', 'page' => 3])
            ->assertOk()
            ->assertJson(['has_more' => false]);
    }

    public function test_tipe_dokumen_tidak_dikenal_ditolak(): void
    {
        $this->postChunk(['type' => 'xyz'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('type');
    }
}
