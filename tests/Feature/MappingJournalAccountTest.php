<?php

namespace Tests\Feature;

use App\Models\InternalPayment;
use App\Models\MappingJournalAccount;
use App\Models\User;
use App\Services\AccurateApiClient;
use App\Services\JournalAccountMappingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MappingJournalAccountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_auto_fill_prioritas_nama_lalu_kode_dan_nama_ganda_manual(): void
    {
        $payment = InternalPayment::create([
            'upload_id' => null,
            'transaction_id' => 'MAP-1',
            'jv_number' => 'JV-MAP-1',
            'trans_date' => '2026-01-02',
            'branch' => 'JKT',
            'cash_bank_account' => '110101',
            'description' => 'Test mapping',
            'amount' => 10000,
            'void_cheque' => false,
            'rate' => 1,
        ]);

        $payment->lines()->create(['gl_account' => '600602', 'amount' => 6000, 'prime_amount' => 6000, 'rate' => 1]);
        $payment->lines()->create(['gl_account' => '600603', 'amount' => 4000, 'prime_amount' => 4000, 'rate' => 1]);

        MappingJournalAccount::create([
            'kode_internal' => '600602',
            'nama_internal' => 'Biaya Tol',
            'match_type' => MappingJournalAccount::MATCH_MANUAL,
        ]);

        MappingJournalAccount::create([
            'kode_internal' => '110101',
            'nama_internal' => 'Kas - IDR JKT',
            'match_type' => MappingJournalAccount::MATCH_MANUAL,
        ]);

        $client = Mockery::mock(AccurateApiClient::class);
        $client->shouldReceive('configured')->once()->andReturn(true);
        $client->shouldReceive('get')->once()->andReturn([
            'ok' => true,
            'status' => 200,
            'body' => [
                'd' => [
                    ['no' => '600602', 'name' => 'Biaya Tol', 'accountType' => 'EXPENSE'],
                    ['no' => '600699', 'name' => 'Biaya Tol', 'accountType' => 'EXPENSE'],
                    ['no' => '600603', 'name' => 'Biaya Parkir', 'accountType' => 'EXPENSE'],
                    ['no' => '110101', 'name' => 'Kas - IDR JKT', 'accountType' => 'CASH_BANK'],
                ],
                'sp' => ['pageCount' => 1, 'page' => 1],
            ],
            'message' => null,
        ]);
        $this->app->instance(AccurateApiClient::class, $client);

        $counts = app(JournalAccountMappingService::class)->autoFill();

        $this->assertSame(3, $counts['total']);
        $this->assertSame(2, $counts['mapped']);
        $this->assertSame(1, $counts['ambiguous']);
        $this->assertSame(0, $counts['unmapped']);

        $ambiguous = MappingJournalAccount::where('kode_internal', '600602')->firstOrFail();
        $this->assertNull($ambiguous->kode_external);
        $this->assertSame(MappingJournalAccount::MATCH_AMBIGUOUS, $ambiguous->match_type);

        $byCode = MappingJournalAccount::where('kode_internal', '600603')->firstOrFail();
        $this->assertSame('600603', $byCode->kode_external);
        $this->assertSame(MappingJournalAccount::MATCH_CODE, $byCode->match_type);

        $byName = MappingJournalAccount::where('kode_internal', '110101')->firstOrFail();
        $this->assertSame('110101', $byName->kode_external);
        $this->assertSame(MappingJournalAccount::MATCH_NAME, $byName->match_type);
    }

    public function test_tambah_ubah_dan_hapus_mapping_via_http(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Role::create(['name' => 'super_admin', 'guard_name' => 'web']));

        $this->actingAs($user)
            ->post(route('mapping-journal-accounts.store'), [
                'kode_internal' => '700001',
                'nama_internal' => 'Akun Internal',
                'kode_external' => '700002',
                'nama_external' => 'Akun External',
            ])
            ->assertRedirect(route('mapping-journal-accounts.index'));

        $this->assertDatabaseHas('mapping_journal_accounts', [
            'kode_internal' => '700001',
            'kode_external' => '700002',
        ]);

        $mapping = MappingJournalAccount::where('kode_internal', '700001')->firstOrFail();

        $this->actingAs($user)
            ->put(route('mapping-journal-accounts.update', $mapping), [
                'kode_internal' => '700001',
                'nama_internal' => 'Akun Internal Baru',
                'kode_external' => '700003',
                'nama_external' => 'Akun External Baru',
            ])
            ->assertRedirect(route('mapping-journal-accounts.index'));

        $this->assertDatabaseHas('mapping_journal_accounts', [
            'id' => $mapping->id,
            'kode_external' => '700003',
            'nama_internal' => 'Akun Internal Baru',
        ]);

        $this->actingAs($user)
            ->delete(route('mapping-journal-accounts.destroy', $mapping))
            ->assertRedirect(route('mapping-journal-accounts.index'));

        $this->assertDatabaseMissing('mapping_journal_accounts', ['id' => $mapping->id]);
    }
}
