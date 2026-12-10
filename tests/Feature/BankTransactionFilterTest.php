<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BankTransactionFilterTest extends TestCase
{
    use RefreshDatabase;

    private BankAccount $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->account = BankAccount::create([
            'bank_name' => 'BCA',
            'account_number' => '1234567890',
            'account_name' => 'PT TEST',
            'status' => 'ACTIVE',
        ]);
    }

    public function test_filter_document_internal_kosong_termasuk_null_dan_spasi(): void
    {
        $null = $this->transaction(['document_internal' => null, 'description' => 'NULL']);
        $empty = $this->transaction(['document_internal' => '', 'description' => 'EMPTY']);
        $space = $this->transaction(['document_internal' => '   ', 'description' => 'SPACE']);
        $filled = $this->transaction(['document_internal' => 'DOC-001', 'description' => 'FILLED']);

        $emptyIds = BankTransaction::filter(['document_internal' => 'empty'])
            ->pluck('id')->sort()->values()->all();

        $this->assertSame(
            collect([$null->id, $empty->id, $space->id])->sort()->values()->all(),
            $emptyIds
        );

        $filledIds = BankTransaction::filter(['document_internal' => 'filled'])
            ->pluck('id')->all();

        $this->assertSame([$filled->id], $filledIds);
    }

    public function test_filter_document_internal_berjalan_bersama_filter_lain(): void
    {
        $cr = $this->transaction(['position' => 'CR', 'document_internal' => null]);
        $this->transaction(['position' => 'DB', 'document_internal' => null]);
        $this->transaction(['position' => 'DB', 'document_internal' => 'DOC-002']);

        $ids = BankTransaction::filter([
            'document_internal' => 'empty',
            'position' => 'DB',
        ])->pluck('id')->all();

        $this->assertCount(1, $ids);
        $this->assertNotContains($cr->id, $ids);
    }

    public function test_halaman_menampilkan_hanya_baris_tanpa_no_dok_internal(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Role::create(['name' => 'super_admin', 'guard_name' => 'web']));

        $this->transaction(['description' => 'BARIS-KOSONG-INTERNAL', 'document_internal' => null]);
        $this->transaction(['description' => 'BARIS-TERISI-INTERNAL', 'document_internal' => 'DOC-009']);

        $response = $this->actingAs($user)->get(route('bank-transactions.index', [
            'document_internal' => 'empty',
        ]));

        $response->assertOk();
        $response->assertSee('BARIS-KOSONG-INTERNAL');
        $response->assertDontSee('BARIS-TERISI-INTERNAL');
        $response->assertSee('Kosong (belum diisi)');
    }

    private function transaction(array $overrides = []): BankTransaction
    {
        return BankTransaction::create(array_merge([
            'bank_account_id' => $this->account->id,
            'transaction_date' => '2026-11-05',
            'description' => 'Transaksi uji',
            'position' => 'CR',
            'amount' => 1000,
            'balance' => 1000,
            'period_month' => 11,
            'period_year' => 2026,
            'status' => 'NOT_FOUND',
            'row_key' => 'row-' . uniqid('', true),
            'source' => 'BCA_CSV',
        ], $overrides));
    }
}
