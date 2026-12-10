<?php

namespace Tests\Feature;

use App\Models\InternalPayment;
use App\Models\InternalPaymentLine;
use App\Models\InternalPaymentUpload;
use App\Models\User;
use App\Services\InternalPaymentImporter;
use App\Services\InternalPaymentXmlParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InternalPaymentImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_parser_membaca_otherpayment_dan_cabang(): void
    {
        $parsed = (new InternalPaymentXmlParser())->parse($this->xml());

        $this->assertSame(3, $parsed['payment_count']);
        $this->assertSame(4, $parsed['line_count']);
        $this->assertSame(75000.0, $parsed['total_amount']);
        $this->assertSame('2650', $parsed['exim_id']);
        $this->assertSame('1127812608', $parsed['branch_code']);

        $this->assertSame('JKT', $parsed['payments'][0]['branch']);
        $this->assertSame('SBY', $parsed['payments'][1]['branch']);
        $this->assertSame('SBY', $parsed['payments'][2]['branch']);

        $this->assertCount(2, $parsed['payments'][0]['lines']);
        $this->assertSame('601601', $parsed['payments'][0]['lines'][0]['gl_account']);
        $this->assertTrue($parsed['payments'][0]['lines'][0]['posted']);
        $this->assertSame(-50000.0, $parsed['payments'][1]['amount']);
    }

    public function test_import_idempotent_dan_menyimpan_header_serta_lines(): void
    {
        $parsed = (new InternalPaymentXmlParser())->parse($this->xml());
        $importer = new InternalPaymentImporter();

        $first = $importer->import($parsed, 'Payment 202601.xml', null);

        $this->assertSame(3, $first['created']);
        $this->assertSame(0, $first['updated']);
        $this->assertSame(4, $first['line_count']);
        $this->assertSame(75000.0, $first['total_amount']);

        $this->assertDatabaseHas('internal_payments', [
            'transaction_id' => '1001',
            'jv_number' => 'DBK-2601-001',
            'branch' => 'JKT',
            'cash_bank_account' => '110101',
            'payee' => 'Toko A',
            'amount' => 100000,
        ]);
        $this->assertDatabaseHas('internal_payments', [
            'transaction_id' => '1002',
            'branch' => 'SBY',
            'amount' => -50000,
        ]);
        $this->assertDatabaseHas('internal_payments', [
            'transaction_id' => '1003',
            'branch' => 'SBY',
            'cash_bank_account' => '999999',
        ]);

        $this->assertSame(3, InternalPayment::count());
        $this->assertSame(4, InternalPaymentLine::count());
        $this->assertSame(2, InternalPayment::where('transaction_id', '1001')->first()->lines()->count());

        $upload = InternalPaymentUpload::firstOrFail();
        $this->assertSame(3, $upload->payment_count);
        $this->assertSame(4, $upload->line_count);
        $this->assertSame('75000.00', $upload->total_amount);

        // Re-import file yang sama: update, bukan duplikat.
        $again = $importer->import($parsed, 'Payment 202601.xml', null);

        $this->assertSame(0, $again['created']);
        $this->assertSame(3, $again['updated']);
        $this->assertSame(4, $again['line_count']);
        $this->assertSame(3, InternalPayment::count());
        $this->assertSame(4, InternalPaymentLine::count());
    }

    public function test_xml_tanpa_otherpayment_ditolak(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('OTHERPAYMENT');

        (new InternalPaymentXmlParser())->parse('<?xml version="1.0"?><NMEXML><TRANSACTIONS></TRANSACTIONS></NMEXML>');
    }

    public function test_halaman_dan_import_via_http(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Role::create(['name' => 'super_admin', 'guard_name' => 'web']));

        $this->actingAs($user)
            ->get(route('internal-payments.index'))
            ->assertOk()
            ->assertSee('Payment Internal');

        $path = tempnam(sys_get_temp_dir(), 'payment-xml');
        file_put_contents($path, $this->xml());

        $file = new UploadedFile($path, 'Payment 202601.xml', 'text/xml', null, true);

        $this->actingAs($user)
            ->post(route('internal-payments.import'), ['file' => $file])
            ->assertRedirect(route('internal-payments.index'))
            ->assertSessionHas('success');

        $this->assertSame(3, InternalPayment::count());
        $this->assertSame(4, InternalPaymentLine::count());

        @unlink($path);
    }

    private function xml(): string
    {
        return <<<'XML'
<?xml version="1.0"?>
<NMEXML EximID="2650" BranchCode="1127812608" ACCOUNTANTCOPYID=""><TRANSACTIONS OnError="CONTINUE">
<OTHERPAYMENT operation="Add" REQUESTID="1"><TRANSACTIONID>1001</TRANSACTIONID>
<ACCOUNTLINE operation="Add"><KeyID>1</KeyID><GLACCOUNT>601601</GLACCOUNT><GLAMOUNT>60000</GLAMOUNT><DESCRIPTION>Biaya A</DESCRIPTION><RATE>1</RATE><PRIMEAMOUNT>60000</PRIMEAMOUNT><TXDATE/><POSTED>1</POSTED><CURRENCYNAME/></ACCOUNTLINE>
<ACCOUNTLINE operation="Add"><KeyID>2</KeyID><GLACCOUNT>601602</GLACCOUNT><GLAMOUNT>40000</GLAMOUNT><DESCRIPTION>Biaya B</DESCRIPTION><RATE>1</RATE><PRIMEAMOUNT>40000</PRIMEAMOUNT><TXDATE/><POSTED/><CURRENCYNAME/></ACCOUNTLINE>
<JVNUMBER>DBK-2601-001</JVNUMBER><TRANSDATE>2026-01-05</TRANSDATE><SOURCE>GL</SOURCE><TRANSTYPE>other payment</TRANSTYPE><TRANSDESCRIPTION>Test JKT</TRANSDESCRIPTION><JVAMOUNT>100000</JVAMOUNT><CHEQUENO>CHK-1</CHEQUENO><PAYEE>Toko A</PAYEE><VOIDCHEQUE>0</VOIDCHEQUE><GLACCOUNT>110101</GLACCOUNT><RATE>1</RATE></OTHERPAYMENT>
<OTHERPAYMENT operation="Add" REQUESTID="1"><TRANSACTIONID>1002</TRANSACTIONID>
<ACCOUNTLINE operation="Add"><KeyID>1</KeyID><GLACCOUNT>601400</GLACCOUNT><GLAMOUNT>-50000</GLAMOUNT><DESCRIPTION>Koreksi</DESCRIPTION><RATE>1</RATE><PRIMEAMOUNT>-50000</PRIMEAMOUNT><TXDATE/><POSTED/><CURRENCYNAME/></ACCOUNTLINE>
<JVNUMBER>SBY-DKK-2601-002</JVNUMBER><TRANSDATE>2026-01-10</TRANSDATE><SOURCE>GL</SOURCE><TRANSTYPE>other payment</TRANSTYPE><TRANSDESCRIPTION>Test SBY</TRANSDESCRIPTION><JVAMOUNT>-50000</JVAMOUNT><CHEQUENO/><PAYEE/><VOIDCHEQUE>0</VOIDCHEQUE><GLACCOUNT>110102</GLACCOUNT><RATE>1</RATE></OTHERPAYMENT>
<OTHERPAYMENT operation="Add" REQUESTID="1"><TRANSACTIONID>1003</TRANSACTIONID>
<ACCOUNTLINE operation="Add"><KeyID>1</KeyID><GLACCOUNT>601800</GLACCOUNT><GLAMOUNT>25000</GLAMOUNT><DESCRIPTION>Biaya C</DESCRIPTION><RATE>1</RATE><PRIMEAMOUNT>25000</PRIMEAMOUNT><TXDATE>2026-01-31</TXDATE><POSTED/><CURRENCYNAME>IDR</CURRENCYNAME></ACCOUNTLINE>
<JVNUMBER>SBY-DKK-2601-003</JVNUMBER><TRANSDATE>2026-01-31</TRANSDATE><SOURCE>GL</SOURCE><TRANSTYPE>other payment</TRANSTYPE><TRANSDESCRIPTION>Test akun tak dikenal</TRANSDESCRIPTION><JVAMOUNT>25000</JVAMOUNT><CHEQUENO>CHK-3</CHEQUENO><PAYEE>Toko C</PAYEE><VOIDCHEQUE>1</VOIDCHEQUE><GLACCOUNT>999999</GLACCOUNT><RATE>1</RATE></OTHERPAYMENT>
</TRANSACTIONS></NMEXML>
XML;
    }
}
