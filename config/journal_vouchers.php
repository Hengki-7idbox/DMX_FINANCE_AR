<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Override mapping akun Jurnal Voucher per branch dan mata uang
    |--------------------------------------------------------------------------
    |
    | Sebagian branch Accurate Desktop memakai kode akun yang berbeda dari
    | Accurate Online. Override ini dipakai lebih dulu sebelum mapping global
    | mapping_journal_accounts dan fallback kode yang sama.
    |
    | Format: branch_code => kode_internal => mata_uang => kode_external
    */
    'account_overrides' => [
        '538183507' => [
            '110103' => [
                'USD' => '110104',
            ],
        ],
    ],

];
