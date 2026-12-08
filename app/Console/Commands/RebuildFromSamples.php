<?php

namespace App\Console\Commands;

use App\Imports\DetailSaleItemsImport;
use App\Imports\DetailSalesImport;
use App\Imports\MappingProductsImport;
use App\Imports\OutstandingInvoicesImport;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\DbmReceipt;
use App\Models\DetailSale;
use App\Models\MappingCustomer;
use App\Models\MappingProduct;
use App\Models\PaymentTerm;
use App\Models\SalesReturn;
use App\Services\CoretaxItemCodeSync;
use App\Services\PelunasanDbmService;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Bangun ulang data aplikasi dari file export yang tersimpan di folder Sample.
 *
 * Urutan aman: mapping -> sales -> items -> outstanding -> returns -> customers -> dbm.
 * Tidak mengirim/menghapus apa pun ke Accurate Online.
 */
class RebuildFromSamples extends Command
{
    protected $signature = 'rebuild:samples
        {--stage=all : mapping|sales|items|outstanding|returns|customers|dbm|all}
        {--skip-errors : Lanjut ke stage berikutnya walau satu file gagal}';

    protected $description = 'Bangun ulang data dari file export di folder Sample (tanpa push ke Accurate)';

    /** @var array<int,string> */
    private array $log = [];

    public function handle(PelunasanDbmService $dbm): int
    {
        $stage = (string) $this->option('stage');
        $stages = $stage === 'all'
            ? ['mapping', 'sales', 'items', 'outstanding', 'returns', 'coretax', 'products', 'customers', 'dbm']
            : [$stage];

        foreach ($stages as $name) {
            $this->newLine();
            $this->info('=== STAGE: ' . strtoupper($name) . ' ===');

            try {
                match ($name) {
                    'mapping' => $this->runMapping(),
                    'sales' => $this->runSales(),
                    'items' => $this->runItems(),
                    'outstanding' => $this->runOutstanding(),
                    'returns' => $this->runReturns(),
                    'coretax' => $this->runCoretax(),
                    'products' => $this->runProducts(),
                    'customers' => $this->runCustomers(),
                    'dbm' => $this->runDbm($dbm),
                    default => throw new \InvalidArgumentException('Stage tidak dikenal: ' . $name),
                };
            } catch (\Throwable $e) {
                $this->error('Stage ' . $name . ' gagal: ' . $e->getMessage());
                $this->log[] = 'FAILED ' . $name . ': ' . $e->getMessage();
                if (! $this->option('skip-errors')) {
                    return self::FAILURE;
                }
            }
        }

        $this->newLine();
        $this->info('Selesai. Tidak ada data yang dikirim ke Accurate Online.');

        return self::SUCCESS;
    }

    private function sample(string $name): string
    {
        $path = base_path('Sample/' . $name);
        if (! is_file($path)) {
            throw new \RuntimeException('File tidak ditemukan: ' . $path);
        }

        return $path;
    }

    // ------------------------------------------------------------------
    // 1. Mapping customer (internal -> external, JKT/SBY)
    // ------------------------------------------------------------------
    private function runMapping(): void
    {
        $path = $this->sample('customer_mapping.xlsx');
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(false);
        $book = $reader->load($path);
        $sheet = $book->getSheet(0);

        // Kolom kode external di file ini sebagian berisi formula =VLOOKUP(...).
        // Ambil nilai hasil hitung yang tersimpan di file, bukan teks formulanya.
        $rows = [];
        $highestRow = $sheet->getHighestRow();
        for ($rowNumber = 1; $rowNumber <= $highestRow; $rowNumber++) {
            $row = [];
            foreach (range('A', 'F') as $column) {
                $cell = $sheet->getCell($column . $rowNumber);
                $value = $cell->getValue();

                if (is_string($value) && str_starts_with($value, '=')) {
                    $value = $cell->getOldCalculatedValue();
                }

                $row[] = $value;
            }
            $rows[] = $row;
        }

        $book->disconnectWorksheets();

        // Nama internal/external di file banyak yang kosong; ambil dari master
        // customer bila sudah ada agar hasil mapping tetap mudah dibaca.
        $internalNames = Customer::query()
            ->where('source_type', Customer::SOURCE_INTERNAL)
            ->pluck('customer_name', 'customer_code');
        $externalNames = Customer::query()
            ->where('source_type', Customer::SOURCE_EXTERNAL)
            ->pluck('customer_name', 'customer_code');

        $created = 0;
        $updated = 0;
        $skipped = 0;

        DB::transaction(function () use ($rows, $internalNames, $externalNames, &$created, &$updated, &$skipped) {
            foreach (array_slice($rows, 1) as $row) {
                $internal = trim((string) ($row[1] ?? ''));
                $external = trim((string) ($row[2] ?? ''));
                $nameInternal = trim((string) ($row[3] ?? ''));
                $nameExternal = trim((string) ($row[4] ?? ''));

                if ($internal === '' || $external === '') {
                    $skipped++;
                    continue;
                }

                if ($nameInternal === '') {
                    $nameInternal = (string) ($internalNames[$internal] ?? '');
                }

                if ($nameExternal === '') {
                    $nameExternal = (string) ($externalNames[$external] ?? '');
                }

                // Dua baris contoh di file Jakarta: kolom internal berisi kode external.
                if (preg_match('/^(KTP|NPWP|TNPWP|SBY)/i', $internal)
                    && ! preg_match('/^(KTP|NPWP|TNPWP|SBY)/i', $external)) {
                    $skipped++;
                    continue;
                }

                $branch = str_starts_with(strtoupper($external), 'SBY') ? 'SBY' : 'JKT';

                $model = MappingCustomer::updateOrCreate(
                    [
                        'branch' => $branch,
                        'kode_internal' => mb_substr($internal, 0, 100),
                        'kode_external' => mb_substr($external, 0, 100),
                    ],
                    [
                        'nama_internal' => mb_substr($nameInternal !== '' ? $nameInternal : $internal, 0, 255),
                        'nama_external' => mb_substr($nameExternal !== '' ? $nameExternal : $external, 0, 255),
                    ],
                );

                $model->wasRecentlyCreated ? $created++ : $updated++;
            }
        });

        $total = MappingCustomer::count();
        $this->line("Mapping customer: {$created} baru, {$updated} update, {$skipped} dilewati. Total: {$total}.");
        $this->line('  JKT: ' . MappingCustomer::where('branch', 'JKT')->count()
            . ' | SBY: ' . MappingCustomer::where('branch', 'SBY')->count());
    }

    // ------------------------------------------------------------------
    // 2. Detail sales (per invoice)
    // ------------------------------------------------------------------
    private function runSales(): void
    {
        $files = [
            ['Ext 12 2025.xls', DetailSale::SOURCE_EXTERNAL, 'Des 2025 (external)'],
            ['Ext 2026 01-09.xls', DetailSale::SOURCE_EXTERNAL, 'Jan-Sep 2026 (external)'],
            ['Induk Ext.xls', DetailSale::SOURCE_EXTERNAL, 'Okt-Nov 2026 (external)'],
            ['induk internal.xlsx', DetailSale::SOURCE_INTERNAL, 'Okt-Nov 2026 (internal)'],
        ];

        foreach ($files as [$name, $source, $label]) {
            $path = $this->sample($name);
            $import = new DetailSalesImport($source);

            $start = microtime(true);
            Excel::import($import, $path);
            $seconds = round(microtime(true) - $start, 1);

            $this->line(sprintf(
                '%s [%s]: %d baru, %d berubah, %d sama, %d dilewati (%ss)',
                $label,
                $source,
                $import->getCreatedCount(),
                $import->getChangedCount(),
                $import->getUnchangedCount(),
                $import->getSkippedCount(),
                $seconds,
            ));
        }

        $this->line('Total detail_sales: ' . DetailSale::count()
            . ' (internal ' . DetailSale::where('source_type', 'internal')->count()
            . ', external ' . DetailSale::where('source_type', 'external')->count() . ')');
    }

    // ------------------------------------------------------------------
    // 3. Item detail (per item)
    // ------------------------------------------------------------------
    private function runItems(): void
    {
        $files = [
            ['Ext 12 2025 detail.xls', DetailSale::SOURCE_EXTERNAL, 'Des 2025 (external)'],
            ['Detail Ext.xls', DetailSale::SOURCE_EXTERNAL, 'Okt-Nov 2026 (external)'],
        ];

        foreach ($files as [$name, $source, $label]) {
            $path = $this->sample($name);
            $import = new DetailSaleItemsImport($source, true);

            $start = microtime(true);
            Excel::import($import, $path);
            $seconds = round(microtime(true) - $start, 1);

            $this->line(sprintf(
                '%s [%s]: %d item, %d dokumen, %d dilewati (%ss)',
                $label,
                $source,
                $import->getCreatedCount(),
                count($import->getTouchedDocs()),
                $import->getSkippedCount(),
                $seconds,
            ));
        }

        $this->line('Catatan: Sample/Detail internal.xlsx berisi kode external/SBY yang sama '
            . 'dengan Detail Ext.xls, jadi tidak diimpor sebagai internal.');
    }

    // ------------------------------------------------------------------
    // 4. Outstanding invoices (Oct 2026)
    // ------------------------------------------------------------------
    private function runOutstanding(): void
    {
        $path = storage_path('framework/cache/laravel-excel/laravel-excel-wAh4kO6XjxQeUS6aXMlJLPB1CXfsTAfl.xlsx');
        if (! is_file($path)) {
            $path = $this->sample('Outstanding Oct 2026.xlsx');
        }

        $import = new OutstandingInvoicesImport();
        Excel::import($import, $path);

        $this->line(sprintf(
            'Outstanding: %d baru, %d update, %d dilewati. Total: %d invoice.',
            $import->getCreatedCount(),
            $import->getUpdatedCount(),
            $import->getSkippedCount(),
            count($import->getPresentInvoiceNos()),
        ));
    }

    // ------------------------------------------------------------------
    // 5. Retur penjualan
    // ------------------------------------------------------------------
    private function runReturns(): void
    {
        foreach (['Retur 2026.xls', 'retur.xls'] as $name) {
            $path = $this->sample($name);
            $rows = $this->parseReturnFile($path);

            if ($rows === []) {
                $this->warn($name . ': tidak ada baris terbaca.');
                continue;
            }

            $returnNos = array_values(array_unique(array_column($rows, 'return_no')));

            DB::transaction(function () use ($rows, $returnNos) {
                SalesReturn::whereIn('return_no', $returnNos)->delete();
                foreach (array_chunk($rows, 500) as $chunk) {
                    SalesReturn::insert($chunk);
                }
            });

            $this->line("{$name}: " . count($rows) . ' baris, ' . count($returnNos) . ' nomor retur.');
        }

        $this->line('Total baris retur: ' . SalesReturn::count()
            . ' (' . SalesReturn::distinct('return_no')->count('return_no') . ' nomor).');
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function parseReturnFile(string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $book = $reader->load($path);
        $sheet = $book->getSheet(0);
        $maxRow = $sheet->getHighestDataRow();

        $rows = [];
        for ($r = 7; $r <= $maxRow; $r++) {
            $returnNo = trim((string) $sheet->getCell('H' . $r)->getValue());
            if ($returnNo === '' || strcasecmp($returnNo, 'Invoice No.') === 0) {
                continue;
            }

            $rows[] = [
                'customer_code' => $this->nullableString($sheet->getCell('B' . $r)->getValue()),
                'customer_name' => $this->nullableString($sheet->getCell('D' . $r)->getValue()),
                'invoice_no' => $this->nullableString($sheet->getCell('F' . $r)->getValue()),
                'return_no' => $returnNo,
                'return_date' => $this->parseDate($sheet->getCell('J' . $r)->getValue()),
                'item_no' => $this->nullableString($sheet->getCell('L' . $r)->getValue()),
                'item_description' => $this->nullableString($sheet->getCell('N' . $r)->getValue()),
                'unit_price' => $this->parseNumber($sheet->getCell('P' . $r)->getValue()),
                'quantity' => $this->parseNumber($sheet->getCell('R' . $r)->getValue()),
                'unit' => $this->nullableString($sheet->getCell('T' . $r)->getValue()),
                'amount' => $this->parseNumber($sheet->getCell('V' . $r)->getValue()),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        $book->disconnectWorksheets();

        return $rows;
    }

    // ------------------------------------------------------------------
    // 6. Kode Barang/Jasa Coretax (sheet "Efaktur Code")
    // ------------------------------------------------------------------
    private function runCoretax(): void
    {
        $path = $this->sample('coretax_codes.xlsx');
        $result = (new CoretaxItemCodeSync())->importWorkbook($path);

        $this->line(sprintf(
            'Kode Barang/Jasa: %d baru, %d update, %d dilewati. Total: %d.',
            $result['created'],
            $result['updated'],
            $result['skipped'],
            \App\Models\CoretaxItemCode::count(),
        ));
    }

    // ------------------------------------------------------------------
    // 7. Mapping Product (item internal -> external + Coretax)
    // ------------------------------------------------------------------
    private function runProducts(): void
    {
        // Gunakan file hasil perbaikan bila ada (nama external & kode Coretax sudah bersih).
        $fixed = base_path('Sample/item_mapping_fixed.xlsx');
        $path = is_file($fixed) ? $fixed : $this->sample('item_mapping.xlsx');

        $import = new MappingProductsImport();
        Excel::import($import, $path);

        $backfilled = (new CoretaxItemCodeSync())->backfillMappingProducts();
        $total = MappingProduct::count();
        $withCode = MappingProduct::whereNotNull('code_coretax')->where('code_coretax', '!=', '')->count();

        $this->line(sprintf(
            'Mapping Product: %d baru, %d update, %d dilewati. Total: %d.',
            $import->getCreatedCount(),
            $import->getUpdatedCount(),
            $import->getSkippedCount(),
            $total,
        ));
        $this->line("  code_coretax terisi otomatis: {$backfilled} ; total punya kode: {$withCode}");
    }

    // ------------------------------------------------------------------
    // 8. Customers dari detail sales + mapping
    // ------------------------------------------------------------------
    private function runCustomers(): void
    {
        $group = CustomerGroup::query()->orderBy('id')->first();
        if ($group === null) {
            $group = CustomerGroup::create([
                'group_code' => 'GRP-001',
                'group_name' => 'Distributor',
                'description' => 'Default',
            ]);
        }

        $term = PaymentTerm::query()->orderBy('id')->first();
        if ($term === null) {
            $term = PaymentTerm::create([
                'term_code' => 'COD',
                'term_name' => 'Cash On Delivery',
                'days' => 0,
            ]);
        }

        $created = 0;
        $existing = 0;

        $upsert = function (string $code, string $name, string $source) use ($group, $term, &$created, &$existing) {
            $code = trim($code);
            if ($code === '') {
                return;
            }

            $model = Customer::firstOrCreate(
                ['customer_code' => mb_substr($code, 0, 100)],
                [
                    'source_type' => $source,
                    'customer_name' => mb_substr($name !== '' ? $name : $code, 0, 255),
                    'customer_group_id' => $group->id,
                    'payment_term_id' => $term->id,
                    'customer_type' => 'CORPORATE',
                    'status' => 'ACTIVE',
                ],
            );

            $model->wasRecentlyCreated ? $created++ : $existing++;
        };

        // Dari detail sales
        DetailSale::query()
            ->select('source_type', 'customer_code', 'customer_name')
            ->whereNotNull('customer_code')
            ->where('customer_code', '!=', '')
            ->orderBy('id')
            ->chunk(2000, function ($rows) use ($upsert) {
                foreach ($rows as $row) {
                    $upsert((string) $row->customer_code, (string) $row->customer_name, (string) $row->source_type);
                }
            });

        // Dari mapping customer (internal & external)
        MappingCustomer::query()
            ->select('kode_internal', 'nama_internal', 'kode_external', 'nama_external')
            ->orderBy('id')
            ->chunk(500, function ($rows) use ($upsert) {
                foreach ($rows as $row) {
                    $upsert((string) $row->kode_internal, (string) $row->nama_internal, 'internal');
                    $upsert((string) $row->kode_external, (string) $row->nama_external, 'external');
                }
            });

        $this->line("Customers: {$created} baru, {$existing} sudah ada. Total: " . Customer::count()
            . ' (internal ' . Customer::where('source_type', 'internal')->count()
            . ', external ' . Customer::where('source_type', 'external')->count() . ')');
    }

    // ------------------------------------------------------------------
    // 7. Upload XML DBM (tanpa push)
    // ------------------------------------------------------------------
    private function runDbm(PelunasanDbmService $service): void
    {
        $files = [
            'des-2025.xml',
            '22 23.xml',
            'export data int 01-02 01 2026 int sby.xml',
        ];

        foreach ($files as $name) {
            $path = $this->sample($name);
            $uploaded = new UploadedFile($path, $name, 'text/xml', null, true);

            $result = $service->storeXml($uploaded, null);
            $upload = $result['upload'];

            $ready = $upload->receipts->where('status', DbmReceipt::STATUS_READY)->count();
            $skipped = $upload->receipts->where('status', DbmReceipt::STATUS_SKIPPED)->count();

            $this->line(sprintf(
                '%s: cabang %s, %d receipt (%d siap, %d dilewati)',
                $name,
                $upload->branch ?: '-',
                $upload->receipt_count,
                $ready,
                $skipped,
            ));

            foreach ($result['warnings'] as $warning) {
                $this->warn('  ' . $warning);
            }
        }

        $this->line('Total DBM: ' . DbmReceipt::count() . ' receipt, '
            . DbmReceipt::where('status', DbmReceipt::STATUS_READY)->count() . ' siap dikirim.');
        $this->line('Tidak ada receipt yang dikirim ke Accurate.');
    }

    // ------------------------------------------------------------------
    // Helper
    // ------------------------------------------------------------------
    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function parseDate(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    private function parseNumber(mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $value = trim((string) $value);
        if ($value === '') {
            return 0.0;
        }

        $normalized = str_replace([' ', "\xc2\xa0"], '', $value);

        if (str_contains($normalized, ',') && str_contains($normalized, '.')) {
            if (strrpos($normalized, ',') > strrpos($normalized, '.')) {
                $normalized = str_replace('.', '', $normalized);
                $normalized = str_replace(',', '.', $normalized);
            } else {
                $normalized = str_replace(',', '', $normalized);
            }
        } elseif (str_contains($normalized, ',')) {
            $normalized = preg_match('/,\d{1,2}$/', $normalized)
                ? str_replace(',', '.', $normalized)
                : str_replace(',', '', $normalized);
        }

        return is_numeric($normalized) ? (float) $normalized : 0.0;
    }
}
