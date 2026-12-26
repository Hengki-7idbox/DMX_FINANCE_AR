<?php

/*
|--------------------------------------------------------------------------
| Page Registry
|--------------------------------------------------------------------------
|
| Daftar halaman yang bisa diatur aksesnya per group.
| Key  = prefix nama route (contoh: "detail-sales" untuk detail-sales.index)
| Nilai = label yang tampil di tab Access.
|
| Permission yang dibuat otomatis: "page.{key}".
| Halaman sistem (settings, users) sengaja tidak didaftarkan karena
| hanya boleh diakses super_admin.
|
*/

return [
    'sections' => [
        'master-data' => [
            'label' => 'Master Data',
            'pages' => [
                'customers' => 'Customer',
                'suppliers' => 'Supplier / Vendor',
                'customer-groups' => 'Group Customer',
                'recap-sales' => 'Recap Sales',
                'retur-sales' => 'Retur Sales',
                'detail-sales' => 'Detail Sales',
                'faktur-pajak' => 'Faktur Pajak',
                'mapping-customers' => 'Mapping Customer',
                'mapping-suppliers' => 'Mapping Supplier / Vendor',
                'mapping-accounts' => 'Mapping Akun',
                'mapping-journal-accounts' => 'Mapping Jurnal Voucher',
                'mapping-products' => 'Mapping Product',
                'mapping-units' => 'Mapping Unit',
                'coretax-item-codes' => 'Kode Barang/Jasa',
                'coretax-keywords' => 'Kata Kunci Coretax',
            ],
        ],
        'internal' => [
            'label' => 'Internal',
            'pages' => [
                'internal-payments' => 'Payment',
                'internal-journal-vouchers' => 'Journal Voucher',
            ],
        ],
        'external-desktop' => [
            'label' => 'External Desktop',
            'pages' => [
                'external-purchase-orders' => 'Purchase - Order',
                'external-purchase-receive-items' => 'Purchase - Receive Item',
                'external-purchase-invoices' => 'Purchase - Invoice',
                'external-purchase-payments' => 'Purchase - Payment',
                'external-journal-vouchers' => 'General - Journal Voucher',
                'external-payments' => 'General - Payment',
            ],
        ],
        'penerimaan-barang' => [
            'label' => 'Penerimaan Barang',
            'pages' => [
                'receive-items' => 'Terima Barang',
            ],
        ],
        'olah-data' => [
            'label' => 'Olah Data',
            'pages' => [
                'olah-data' => 'Perubahan Data Internal / Data External / Rekonsiliasi Harian',
            ],
        ],
        'tax' => [
            'label' => 'Tax',
            'pages' => [
                'tax' => 'Download Xml External',
            ],
        ],
        'piutang' => [
            'label' => 'Piutang',
            'pages' => [
                'invoices' => 'Invoice / Outstanding / Anomali Piutang',
                'pelunasan-dbm' => 'Pelunasan Finance AR (DBM)',
            ],
        ],
        'pembayaran' => [
            'label' => 'Pembayaran',
            'pages' => [
                'payments' => 'Payment',
            ],
        ],
        'bank' => [
            'label' => 'Bank',
            'pages' => [
                'bank-transactions' => 'Rekening Koran',
                'reconciliations' => 'Rekonsiliasi',
            ],
        ],
        'collection' => [
            'label' => 'Collection',
            'pages' => [
                'collection' => 'Collection',
            ],
        ],
        'laporan' => [
            'label' => 'Laporan',
            'pages' => [
                'reports' => 'Reports',
            ],
        ],
        'system' => [
            'label' => 'System',
            'pages' => [
                'payment-terms' => 'Payment Term',
                'bank-accounts' => 'Bank Account',
            ],
        ],
    ],
];
