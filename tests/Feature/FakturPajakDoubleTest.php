<?php

namespace Tests\Feature;

use App\Http\Controllers\FakturPajakController;
use App\Imports\FakturPajakImport;
use App\Models\FakturPajak;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FakturPajakDoubleTest extends TestCase
{
    use RefreshDatabase;

    private function header(): array
    {
        return [
            'Buyer Tin', 'Display Name', 'Tax Invoice Code', 'Tax Invoice Number',
            'Tax Invoice Date', 'Tax Invoice Period', 'Tax Invoice Year',
            'Tax Invoice Status', 'E Sign Status', 'Selling Price', 'Other Tax Base',
            'Vat', 'Signer', 'Reference', 'Reported By Seller', 'Reported By Vat Collector',
        ];
    }

    private function row(array $overrides = []): array
    {
        $v = array_merge([
            'buyer_tin' => '0000000000000000',
            'display_name' => 'MITRA',
            'code' => '01',
            'number' => '08002600000000001',
            'date' => '22/01/2026',
            'period' => 'Januari',
            'year' => '2026',
            'status' => 'APPROVED',
            'esign' => 'SIGNED',
            'sell' => '2800000',
            'other' => '0',
            'vat' => '308000',
            'signer' => 'NAMA',
            'ref' => 'DMXB26010894',
            'seller' => 'TRUE',
            'collector' => 'FALSE',
        ], $overrides);

        return [
            $v['buyer_tin'], $v['display_name'], $v['code'], $v['number'], $v['date'],
            $v['period'], $v['year'], $v['status'], $v['esign'], $v['sell'],
            $v['other'], $v['vat'], $v['signer'], $v['ref'], $v['seller'], $v['collector'],
        ];
    }

    private function csv(array $rows): string
    {
        $lines = [implode(',', $this->header())];
        foreach ($rows as $row) {
            $lines[] = implode(',', $row);
        }

        return implode("\n", $lines);
    }

    private function import(array $rows): FakturPajakImport
    {
        $import = new FakturPajakImport();
        $import->collection(collect(array_merge([$this->header()], $rows)));

        return $import;
    }

    private function admin(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']));

        return $user;
    }

    public function test_reference_sama_nomor_fp_beda_dianggap_double(): void
    {
        $this->import([
            $this->row(['number' => '08002600000000001']),
            $this->row(['number' => '08002600000000002', 'date' => '01/02/2026', 'sell' => '3000000', 'vat' => '330000']),
        ]);

        $user = $this->admin();

        $this->actingAs($user)
            ->get(route('faktur-pajak.index'))
            ->assertOk()
            ->assertSee('Double')
            ->assertSee('Perlu dicek')
            ->assertSee('DMXB26010894')
            ->assertViewHas('doubleCount', 1)
            ->assertViewHas('doubles', function ($doubles) {
                $group = $doubles[0] ?? null;

                return $group !== null
                    && $group['count'] === 2
                    && $group['differs'] === true
                    && (float) $group['total_dpp'] === 5800000.0
                    && (float) $group['total_ppn'] === 638000.0;
            });
    }

    public function test_normalisasi_spasi_dan_huruf_besar_reference(): void
    {
        $this->import([
            $this->row(['number' => '08002600000000001', 'ref' => 'dmxb26010894']),
            $this->row(['number' => '08002600000000002', 'ref' => ' DMXB26010894 ']),
        ]);

        $this->assertSame('DMXB26010894', FakturPajakController::refKey(' dmxb26010894 '));

        $this->actingAs($this->admin())
            ->get(route('faktur-pajak.index'))
            ->assertViewHas('doubleCount', 1);
    }

    public function test_nilai_sama_dianggap_kemungkinan_pengganti_bukan_perlu_dicek(): void
    {
        $this->import([
            $this->row(['number' => '08002600000000001']),
            $this->row(['number' => '08002600000000002', 'date' => '01/02/2026']),
        ]);

        $this->actingAs($this->admin())
            ->get(route('faktur-pajak.index'))
            ->assertSee('Kemungkinan pengganti')
            ->assertViewHas('doubles', function ($doubles) {
                return ($doubles[0]['differs'] ?? true) === false;
            });
    }

    public function test_import_ulang_nomor_fp_sama_bukan_double(): void
    {
        $this->import([$this->row()]);
        $this->import([$this->row(['sell' => '2900000'])]);

        $this->assertSame(1, FakturPajak::count());

        $this->actingAs($this->admin())
            ->get(route('faktur-pajak.index'))
            ->assertViewHas('doubleCount', 0);
    }

    public function test_reference_kosong_dan_draft_tidak_dianggap_double(): void
    {
        $this->import([
            $this->row(['number' => '', 'ref' => '']),
            $this->row(['number' => '', 'ref' => '']),
            $this->row(['number' => '', 'ref' => 'DMXS26100368']),
        ]);

        // Dua draft tanpa nomor tetap tersimpan, tapi reference kosong tidak
        // dihitung double.
        $this->assertSame(3, FakturPajak::count());

        $this->actingAs($this->admin())
            ->get(route('faktur-pajak.index'))
            ->assertViewHas('doubleCount', 0)
            ->assertViewHas('doubles', []);
    }

    public function test_import_dengan_double_diarahkan_ke_tab_double(): void
    {
        $csv = $this->csv([
            $this->row(['number' => '08002600000000001', 'ref' => 'DMXB26070110', 'display_name' => 'HOKKY', 'sell' => '15300000', 'vat' => '1683000']),
            $this->row(['number' => '08002600000000002', 'ref' => 'DMXB26070110', 'display_name' => 'HERO', 'sell' => '12450000', 'vat' => '1369500']),
        ]);

        $file = UploadedFile::fake()->createWithContent('fp.csv', $csv);

        $this->actingAs($this->admin())
            ->post(route('faktur-pajak.import'), ['file' => $file])
            ->assertRedirect(route('faktur-pajak.index', ['tab' => 'double']))
            ->assertSessionHas('success', function ($message) {
                return str_contains($message, 'Ditemukan 1 reference double');
            });
    }
}
