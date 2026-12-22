<?php

namespace Tests\Feature;

use App\Models\MappingAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MappingAccountUniqueTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['is_active' => true]);
        $this->user->assignRole(Role::create(['name' => 'super_admin', 'guard_name' => 'web']));
    }

    public function test_tambah_duplikat_ditolak_dengan_pesan_validasi(): void
    {
        $this->account('SBY', 'BANK', '110205', '110102', 'Bank SBY -> Kas IDR SBY');

        $this->actingAs($this->user)
            ->from(route('mapping-accounts.create'))
            ->post(route('mapping-accounts.store'), [
                'branch' => 'SBY',
                'jenis' => 'BANK',
                'kode_internal' => '110205',
                'kode_external' => '110102',
                'nama' => 'BANK BCA',
            ])
            ->assertRedirect(route('mapping-accounts.create'))
            ->assertSessionHasErrors('kode_internal');

        $this->assertSame(1, MappingAccount::count());
        $this->assertSame('Bank SBY -> Kas IDR SBY', MappingAccount::first()->nama);
    }

    public function test_kode_sama_di_cabang_berbeda_diperbolehkan(): void
    {
        $this->account('SBY', 'BANK', '110205', '110102', 'Bank SBY');

        $this->actingAs($this->user)
            ->post(route('mapping-accounts.store'), [
                'branch' => 'JKT',
                'jenis' => 'BANK',
                'kode_internal' => '110205',
                'kode_external' => '110102',
                'nama' => 'Bank JKT',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, MappingAccount::count());
    }

    public function test_update_ke_kode_yang_sudah_dipakai_ditolak(): void
    {
        $this->account('SBY', 'BANK', '110205', '110102', 'Bank SBY');
        $other = $this->account('JKT', 'BANK', '999999', '110102', 'Bank JKT');

        $this->actingAs($this->user)
            ->from(route('mapping-accounts.edit', $other))
            ->put(route('mapping-accounts.update', $other), [
                'branch' => 'SBY',
                'jenis' => 'BANK',
                'kode_internal' => '110205',
                'kode_external' => '110102',
                'nama' => 'Pindah',
            ])
            ->assertSessionHasErrors('kode_internal');

        $this->assertSame('JKT', $other->fresh()->branch);
        $this->assertSame('999999', $other->fresh()->kode_internal);
    }

    public function test_update_tanpa_mengganti_kode_tetap_boleh(): void
    {
        $account = $this->account('SBY', 'BANK', '110205', '110102', 'Bank SBY');

        $this->actingAs($this->user)
            ->put(route('mapping-accounts.update', $account), [
                'branch' => 'SBY',
                'jenis' => 'BANK',
                'kode_internal' => '110205',
                'kode_external' => '110102',
                'nama' => 'BANK BCA',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('BANK BCA', $account->fresh()->nama);
    }

    public function test_tambah_mapping_tanpa_nama_disimpan_sebagai_string_kosong(): void
    {
        $this->actingAs($this->user)
            ->post(route('mapping-accounts.store'), [
                'branch' => 'SBY',
                'jenis' => 'DISCOUNT',
                'kode_internal' => '110705',
                'kode_external' => '110704',
                'nama' => '',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('mapping-accounts.index'));

        $account = MappingAccount::where('branch', 'SBY')
            ->where('kode_internal', '110705')
            ->first();

        $this->assertNotNull($account);
        $this->assertSame('', $account->nama);
    }

    public function test_update_mapping_tanpa_nama_disimpan_sebagai_string_kosong(): void
    {
        $account = $this->account('SBY', 'DISCOUNT', '110705', '110704', 'Nama Lama');

        $this->actingAs($this->user)
            ->put(route('mapping-accounts.update', $account), [
                'branch' => 'SBY',
                'jenis' => 'DISCOUNT',
                'kode_internal' => '110705',
                'kode_external' => '110704',
                'nama' => '',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('mapping-accounts.index'));

        $this->assertSame('', $account->fresh()->nama);
    }

    public function test_jenis_dan_cabang_tidak_dikenal_ditolak(): void
    {
        $this->actingAs($this->user)
            ->post(route('mapping-accounts.store'), [
                'branch' => 'BDG',
                'jenis' => 'LAINNYA',
                'kode_internal' => '123',
                'kode_external' => '456',
                'nama' => 'X',
            ])
            ->assertSessionHasErrors(['branch', 'jenis']);

        $this->assertSame(0, MappingAccount::count());
    }

    private function account(string $branch, string $jenis, string $internal, string $external, string $nama): MappingAccount
    {
        return MappingAccount::create([
            'branch' => $branch,
            'jenis' => $jenis,
            'kode_internal' => $internal,
            'kode_external' => $external,
            'nama' => $nama,
        ]);
    }
}
