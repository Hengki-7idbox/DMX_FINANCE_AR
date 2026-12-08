# Aturan Pemeriksaan Pelunasan DBM — untuk Qoder

Dokumen ini adalah versi portabel dari skill `pelunasan-dbm-check` (OpenCode) agar bisa
dipakai di Qoder. Simpan sebagai **project rule** atau lampirkan saat meminta Qoder
memeriksa upload pelunasan.

## Cara pakai di Qoder

1. Letakkan file ini di project, misalnya `docs/pelunasan-dbm-check.md`.
2. Kalau Qoder memakai folder rules, salin ke folder rules project Anda
   (mis. `.qoder/rules/pelunasan-dbm-check.md`) atau tempel isinya ke Rules.
3. Prompt awal yang disarankan:

```text
Gunakan aturan di docs/pelunasan-dbm-check.md.
Lakukan pemeriksaan READ-ONLY dulu: jangan kirim, hapus, atau membuat jurnal di
Accurate Online tanpa konfirmasi saya. Laporkan case per receipt dengan format
yang ada di dokumen itu.
```

---

# Pelunasan DBM — Pemeriksaan & Simulasi

## 1. Prinsip dasar

1. **Semua angka diambil dari XML** (uang masuk, diskon, cheque, tanggal, bank, customer).
2. **Satu-satunya tambahan adalah diskon PPN** karena invoice di Accurate Online memakai PPN,
   sedangkan invoice di Accurate Desktop tidak.
3. `paymentAmount` di API `sales-receipt/save.do` adalah **nilai bruto**:
   `invoicePayment = paymentAmount - detailDiscount`.
   Jadi `paymentAmount = uang masuk + semua diskon`.
4. Sumber `total / DPP / PPN` invoice adalah **Accurate Online**
   (`totalAmount`, `dppAmount`, `tax1Amount`) — **bukan** data lokal `detail_sales`/`faktur_pajaks`.
   Data lokal bisa berbeda (contoh: DPP lokal 2.280.000, Online 2.290.000).
5. **TNPWP tidak otomatis non-PPN.** Ikuti invoice Online: kalau invoice punya PPN,
   beri diskon PPN walaupun customer TNPWP.
6. **DKM = Kas Masuk** (uang masuk), bukan uang keluar. Untuk sementara DKM **di-skip**
   karena invoice kas Desember belum ada di Online.
7. **Jangan kirim/hapus apa pun tanpa konfirmasi user.** Pemeriksaan harus read-only.

## 2. Akses data

```text
DB      : C:\xampp\mysql\bin\mysql.exe -uroot finance_ar
PHP     : C:\xampp\php\php.exe
App     : http://localhost:8000  (login dev: admin / admin)
Halaman : /pelunasan-dbm?tab=data&upload={id}
```

Tabel penting:

| Tabel | Isi |
|---|---|
| `dbm_uploads` | satu file XML yang diupload |
| `dbm_receipts` | header receipt (DBM/DKM) |
| `dbm_receipt_lines` | baris invoice + `xml_discount_lines`, `invoice_total/dpp/ppn`, `ppn_discount`, `fee_amount/fee_account` |
| `mapping_customers` | `kode_internal` -> `kode_external` |
| `detail_sales` | data invoice lokal (internal/external) |
| `faktur_pajaks` | data faktur pajak lokal |

Akun Accurate Online:

| Akun | Nama | Dipakai untuk |
|---|---|---|
| `110201` | BCA PLUIT | bank DBM cabang JKT |
| `110101` | Kas - IDR JKT | bank DKM |
| `110202` | BCA SUNTER | bank DBM cabang SBY |
| `110102` | Kas - IDR SBY | akun asal XML SBY (dipetakan ke `110202`) |
| `110301` | Piutang Dagang - IDR | AR / overpay |
| `210410` | Diskon PPN Keluaran | diskon PPN |
| `602100` | Biaya Administrasi Bank | biaya bank + mapping dari `602000` |
| `602200` | Biaya Pos & Meterai | stamp fee tepat 10.000 + mapping dari `602100` |
| `710400` | Pendapatan Lain-lain | overpay ≤ 25.000 |
| `210205` | Uang Titipan Customer | overpay > 25.000 — **tipe `OTHER_CURRENT_LIABILITY`** (bukan AP) |
| `440101` | Diskon Penjualan IDR | mapping dari `410300` (sales discount) |

Mapping akun XML Desktop -> Online:

```text
602000 (bank charge Desktop) -> 602100 (Biaya Administrasi Bank Online)
602100 (stamp fee Desktop)   -> 602200 (Biaya Pos & Meterai Online)
410300 (sales discount)      -> 440101 (Diskon Penjualan IDR Online)
```

Mapping **bank** dicocokkan dengan nilai `<BANKACCOUNT>` di XML, **bukan** dengan
cabang. Satu cabang bisa punya beberapa kode bank di XML, jadi buat satu baris
mapping per kode yang muncul:

```text
SBY/BANK 110102 -> 110202   (export SBY baru)
SBY/BANK 110205 -> 110202   (export SBY lama)
```

Kalau kode XML tidak punya baris mapping, sistem mengirim kode itu apa adanya
(tidak otomatis pindah rekening) — dan Accurate menolak dengan
*"Akun Perkiraan <kode> tidak ditemukan atau sudah dihapus"*.

## 3. Rumus simulasi

Untuk setiap invoice (gabungkan baris dengan `ar_invoice_id` yang sama):

```text
settled = SUM(payment_amount XML) + SUM(diskon XML)

diskon PPN:
  settled >= total invoice        -> 0
  settled <= DPP                  -> PPN x settled / DPP   (proporsional; penuh bila settled = DPP)
  DPP < settled < total           -> total - settled        (pembulatan)

sisa = total - settled - diskon PPN

biaya (penutup kekurangan):
  sisa = 10.000                   -> 602200 (stamp)
  0 < sisa <= 25.000 lainnya      -> 602100 (biaya bank)
  sisa > 25.000                   -> biarkan (pembayaran sebagian)

paymentAmount = settled + diskon PPN + biaya

overpay = chequeAmount - SUM(payment_amount XML)
  overpay <= 25.000 dan > 0       -> jurnal Dr 110301 / Cr 710400
  overpay > 25.000                -> jurnal Dr 110301 / Cr 210205
```

Catatan:
- Diskon PPN pecahan dibiarkan **2 desimal** (contoh 19.800,16).
- Jurnal overpay bernomor `OVP-{nomor DBM}` dan dihapus otomatis saat receipt dihapus.
- `AROVERPAY` di XML **tidak dikirim** (hanya selisih cheque yang dicatat).

## 4. Langkah pengecekan

### 4.1 Identifikasi upload

```sql
SELECT id, file_name, receipt_count, line_count, total_amount, created_at
FROM dbm_uploads ORDER BY id DESC LIMIT 5;

SELECT status, is_ppn, COUNT(*) n
FROM dbm_receipts WHERE upload_id = ? GROUP BY status, is_ppn;
```

### 4.2 Ringkasan per receipt

```sql
SELECT r.sequence_no, r.status, r.is_ppn, r.bank_account, r.cheque_amount,
       r.bill_to_id, r.bill_to_id_ext,
       COUNT(l.id) AS nlines,
       SUM(l.payment_amount) AS cash,
       SUM(CASE WHEN l.xml_discount_lines IS NOT NULL THEN 1 ELSE 0 END) AS xml_disc_lines,
       LEFT(COALESCE(r.message,''), 100) AS msg
FROM dbm_receipts r
LEFT JOIN dbm_receipt_lines l ON l.receipt_id = r.id
WHERE r.upload_id = ?
GROUP BY r.id, r.sequence_no, r.status, r.is_ppn, r.bank_account,
         r.cheque_amount, r.bill_to_id, r.bill_to_id_ext, r.message
ORDER BY r.sequence_no;
```

### 4.3 Diskon XML dan AROVERPAY

```sql
SELECT r.sequence_no, l.ar_invoice_id, l.payment_amount, l.xml_discount_lines
FROM dbm_receipts r
JOIN dbm_receipt_lines l ON l.receipt_id = r.id
WHERE r.upload_id = ? AND l.xml_discount_lines IS NOT NULL;

SELECT sequence_no, ar_overpay, overpay_used, cheque_amount
FROM dbm_receipts
WHERE upload_id = ? AND ar_overpay IS NOT NULL;
```

### 4.4 Cek invoice di Accurate Online (read-only)

Gunakan `App\Services\AccurateApiClient`:

```php
$c = app(App\Services\AccurateApiClient::class);

$r = $c->get('/accurate/api/sales-invoice/list.do', [
    'filter.number.op'  => 'EQUAL',
    'filter.number.val' => $nomorInvoice,
    'sp.pageSize'       => 2,
    'fields'            => 'id,number,totalAmount,dppAmount,tax1Amount,statusName',
]);

$row = $r['body']['d'][0] ?? null; // null = invoice tidak ada di Online
```

Batas Accurate: **8 request/detik**. Untuk banyak invoice pakai `getMany($requests, 3)` lalu
retry satu per satu dengan `usleep(220000)` bila kena rate limit.

### 4.5 Klasifikasi receipt

| Kategori | Arti |
|---|---|
| **Siap / sendable** | semua invoice baris ditemukan di Online |
| **Terhambat total** | semua invoice hilang |
| **Terhambat sebagian** | sebagian invoice hilang (receipt tidak bisa dikirim) |
| **Dilewati** | mapping customer tidak ada, atau DKM |

### 4.6 Script simulasi read-only

Script ini **tidak menulis ke DB**.

```php
set_time_limit(0);
$uploadId = 12; // ganti sesuai upload

$c = app(App\Services\AccurateApiClient::class);
$rules = app(App\Services\PelunasanRules::class);

$receipts = App\Models\DbmReceipt::with('lines')
    ->where('upload_id', $uploadId)->orderBy('sequence_no')->get();

$nos = [];
foreach ($receipts as $r) {
    foreach ($r->lines as $l) {
        $nos[(string) $l->ar_invoice_id] = true;
    }
}
$nos = array_keys($nos);

// 1) Ambil invoice dari Accurate (read-only)
$map = [];
$fail = [];
foreach (array_chunk($nos, 3) as $chunk) {
    $reqs = array_map(fn ($no) => [
        'path' => '/accurate/api/sales-invoice/list.do',
        'query' => [
            'filter.number.op'  => 'EQUAL',
            'filter.number.val' => $no,
            'sp.pageSize'       => 2,
            'fields'            => 'id,number,totalAmount,dppAmount,tax1Amount,statusName',
        ],
    ], $chunk);

    foreach ($c->getMany($reqs, 3) as $i => $res) {
        $no = $chunk[$i];
        if (! ($res['ok'] ?? false)) { $fail[] = $no; continue; }
        $row = $res['body']['d'][0] ?? null;
        if (is_array($row)) { $map[$no] = $row; }
    }
    usleep(250000);
}
foreach ($fail as $no) {
    usleep(300000);
    $res = $c->get('/accurate/api/sales-invoice/list.do', [
        'filter.number.op' => 'EQUAL', 'filter.number.val' => $no,
        'sp.pageSize' => 2, 'fields' => 'id,number,totalAmount,dppAmount,tax1Amount,statusName',
    ]);
    if (($res['ok'] ?? false) && isset($res['body']['d'][0])) {
        $map[$no] = $res['body']['d'][0];
    }
}

// 2) Simulasi per receipt
foreach ($receipts as $r) {
    if ($r->status === 'skipped') {
        echo $r->sequence_no." SKIPPED: ".$r->message.PHP_EOL;
        continue;
    }

    $found = 0; $missing = []; $cash = 0.0; $xml = 0.0;
    foreach ($r->lines as $l) {
        $cash += (float) $l->payment_amount;
        $xml  += $l->xmlDiscountTotal();
        if (! isset($map[(string) $l->ar_invoice_id])) {
            $missing[] = $l->ar_invoice_id;
        } else {
            $found++;
        }
    }

    $excess = round((float) $r->cheque_amount - $cash, 2);
    echo PHP_EOL.'=== '.$r->sequence_no.' ('.$r->status.') ==='.PHP_EOL;
    echo 'cash='.$cash.' xmlDisc='.$xml.' cheque='.(float) $r->cheque_amount.' excess='.$excess.PHP_EOL;

    if ($missing !== []) {
        echo 'TERHAMBAT: '.implode(', ', $missing).PHP_EOL;
        continue;
    }

    foreach ($r->lines->groupBy('ar_invoice_id') as $lines) {
        $inv = $map[(string) $lines->first()->ar_invoice_id];
        $settled = 0.0;
        foreach ($lines as $l) {
            $settled += (float) $l->payment_amount + $l->xmlDiscountTotal();
        }
        $pd = $rules->ppnDiscount(
            $settled,
            (float) $inv['totalAmount'],
            (float) $inv['dppAmount'],
            (float) $inv['tax1Amount']
        );
        $residual = round((float) $inv['totalAmount'] - $settled - $pd, 2);
        $fee = $rules->residualFee($residual);

        echo '  '.$lines->first()->ar_invoice_id
            .' cash='.$settled
            .' DPP='.$inv['dppAmount']
            .' PPN='.$inv['tax1Amount']
            .' diskonPPN='.$pd
            .' sisa='.$residual
            .' biaya='.$fee['amount'].($fee['account'] ? ' ('.$fee['account'].')' : '')
            .' status='.$inv['statusName']
            .PHP_EOL;
    }
}
```

Untuk menjalankan dari PowerShell (multi-baris aman):

```powershell
$code = @'
... isi PHP di atas ...
'@
$b64 = [Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($code))
C:\xampp\php\php.exe artisan tinker --execute="eval(base64_decode('$b64'));"
```

### 4.7 Format laporan

```text
Upload        : <file_name>
Tanggal       : <min> s/d <max>
Total receipt : <n> (baris <n>)
Siap          : <n>
Bisa dikirim  : <n>
Terhambat     : <n> (invoice hilang: <daftar>)
Dilewati      : <n> (mapping: <daftar>, DKM: <daftar>)

Ringkasan bisa dikirim:
  Uang masuk    : <total>
  Diskon PPN    : <total>
  Diskon XML    : <total>
  Biaya         : <total>
  paymentAmount : <total>
  Overpay       : <total>

Perbedaan / case:
  - invoice hilang ...
  - diskon XML ...
  - TNPWP tapi invoice PPN ...
  - invoice dipakai >1 receipt ...
  - pembayaran sebagian ...
  - overpay ...
```

## 5. Cek setelah kirim

1. `paymentAmount` di receipt = uang + diskon (bukan uang saja).
2. `overPay` / `availableOverPay` = 0 untuk receipt normal.
3. Invoice yang seharusnya penuh menjadi **Lunas**; yang memang sebagian tetap punya sisa.
4. Jurnal receipt: Dr Bank, Dr diskon PPN/biaya, Cr Piutang — tanpa baris "kelebihan bayar".
5. Jurnal overpay `OVP-...` ada bila cheque > uang masuk.
6. Diskon XML `602000` masuk ke `602100`, bukan `602000`.

## 6. Pitfalls

- **Invoice Desember 2025 tidak ada di Accurate Online.** Yang ada hanya Januari 2026.
  Banyak receipt gagal karena ini; bukan bug algoritma.
- **`ARINVOICEID` tanpa prefix** (mis. `25120030`) adalah penjualan kas, biasanya juga
  belum ada di Online.
- **Mapping bank** dicari lewat `<BANKACCOUNT>` XML, bukan cabang. Export SBY lama
  memakai `110205`, export baru `110102`; keduanya harus punya baris mapping ke
  akun Online yang benar (`110202` BCA SUNTER). Bila lupa, muncul error
  *"Akun Perkiraan 110205 tidak ditemukan"* walau baris mapping cabang SBY ada.
- **Receipt `reverted` boleh dikirim ulang** (`push()` tidak lagi melewatinya).
  Revert menghapus receipt + jurnal `OVP-...` di Accurate, data lokal tetap ada,
  jadi nomor receipt bebas dipakai lagi.
- **DKM** memakai bank `110101` dan `paymentMethod = CASH_OTHER`; untuk sementara di-skip.
- **Rate limit 429**: retry satu per satu, jangan paralel > 3–4.
- **Receipt lama `accurate_id` null** → cari lewat nomor (`sales-receipt/list.do`).
- **Mapping baru** tidak otomatis mengubah receipt yang sudah `skipped/failed`;
  gunakan tombol **Cek ulang mapping** di halaman pelunasan (endpoint
  `pelunasan-dbm/revalidate`) atau panggil `revalidateMapping()` di service.
  Ini mengisi `bill_to_id_ext`, menghitung ulang `is_ppn`, dan mengubah status jadi `ready`.
- **Akun titipan `210205` wajib bertipe `OTHER_CURRENT_LIABILITY`**, bukan
  `ACCOUNT_PAYABLE`. Akun AP mewajibkan vendor/supplier pada setiap baris jurnal;
  kalau tidak ada, Accurate menolak dengan pesan:
  *"Pelanggan/Pemasok/Karyawan harus diisi. Akun perkiraan bertipe Piutang dan Utang
  perlu ditentukan informasi Pelanggan, Pemasok atau Karyawan nya"*.
  Tipe akun yang sudah ada **tidak bisa diubah** lewat API; hapus lalu buat ulang
  (parent `210200` bertipe AP tidak boleh punya child bertipe lain, jadi `210205`
  dibuat top-level sebagai Liabilitas Jangka Pendek).
- **Jurnal overpay gagal** bisa dibuat ulang setelah akun diperbaiki:
  cari receipt `sent` dengan `message LIKE 'Jurnal selisih gagal%'`, lalu panggil
  `createOverpayJournal($receipt)`. Jurnal bernomor `OVP-{nomor DBM}`.
  Setelah jurnal dibuat, cek saldo `210205` dan `availableOverPay` receipt.
- **Jangan** memakai `simulate()` milik service untuk pemeriksaan read-only murni:
  method itu menyimpan `invoice_total/ppn_discount` ke DB. Untuk cek murni, pakai script
  di atas.

## 7. Aturan aman

- Mulai dari **read-only**: SQL SELECT + `sales-invoice/list.do`.
- Jangan kirim, hapus, atau membuat jurnal tanpa perintah eksplisit dari user.
- Kalau mau menghapus receipt: hapus jurnal `OVP-...` lebih dulu, lalu receipt.
- Setelah perubahan kode, jalankan test `php artisan test --filter="Pelunasan"`.
- Dokumen ini hanya untuk project Finance_ar Software.
