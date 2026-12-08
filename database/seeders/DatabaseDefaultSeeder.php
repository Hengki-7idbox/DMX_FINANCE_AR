<?php

namespace Database\Seeders;

use App\Models\MappingAccount;
use Illuminate\Database\Seeder;

/**
 * Seeder default Pelunasan DBM: pemetaan akun internal -> external.
 *
 * Nilai ini hanya fallback. Admin bisa menambah/mengubah lewat
 * Master Data -> Mapping Akun tanpa mengubah kode.
 */
class DatabaseDefaultSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            ['branch' => 'JKT', 'jenis' => MappingAccount::JENIS_DISCOUNT, 'kode_internal' => '602000', 'kode_external' => '602100', 'nama' => 'Biaya Iklan'],
            ['branch' => 'JKT', 'jenis' => MappingAccount::JENIS_DISCOUNT, 'kode_internal' => '602100', 'kode_external' => '602200', 'nama' => 'Biaya Administrasi Bank'],
            ['branch' => 'JKT', 'jenis' => MappingAccount::JENIS_DISCOUNT, 'kode_internal' => '410300', 'kode_external' => '440101', 'nama' => 'Sales Discount'],
            ['branch' => 'JKT', 'jenis' => MappingAccount::JENIS_BANK, 'kode_internal' => '110101', 'kode_external' => '110101', 'nama' => 'Kas - IDR JKT'],
            ['branch' => 'JKT', 'jenis' => MappingAccount::JENIS_BANK, 'kode_internal' => '110201', 'kode_external' => '110201', 'nama' => 'BCA PLUIT'],
            ['branch' => 'SBY', 'jenis' => MappingAccount::JENIS_BANK, 'kode_internal' => '110205', 'kode_external' => '110102', 'nama' => 'Bank SBY -> Kas IDR SBY'],
        ];

        foreach ($defaults as $row) {
            MappingAccount::firstOrCreate(
                ['branch' => $row['branch'], 'jenis' => $row['jenis'], 'kode_internal' => $row['kode_internal']],
                [
                    'kode_external' => $row['kode_external'],
                    'nama' => $row['nama'],
                ],
            );
        }
    }
}
