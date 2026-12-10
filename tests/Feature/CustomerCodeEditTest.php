<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\MappingCustomer;
use App\Models\PaymentTerm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CustomerCodeEditTest extends TestCase
{
    use RefreshDatabase;

    private CustomerGroup $group;
    private PaymentTerm $term;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->group = CustomerGroup::create([
            'group_code' => 'GRP-001',
            'group_name' => 'Distributor',
            'status' => 'ACTIVE',
        ]);

        $this->term = PaymentTerm::create([
            'term_code' => 'COD',
            'term_name' => 'Cash On Delivery',
            'days' => 0,
            'status' => 'ACTIVE',
        ]);

        $this->user = User::factory()->create(['is_active' => true]);
        $this->user->assignRole(Role::create(['name' => 'super_admin', 'guard_name' => 'web']));
    }

    public function test_kode_customer_bisa_diedit_dan_menampilkan_peringatan_relasi(): void
    {
        $customer = $this->customer('external', 'NPWP-347', 'PT TEST');
        $this->mapping('YULI 005-T', 'NPWP-347');

        $response = $this->actingAs($this->user)->get(route('customers.edit', $customer));

        $response->assertOk();
        $response->assertSee('name="customer_code"', false);
        $response->assertSee('Kode customer ini sudah dipakai');
        $response->assertSee('memutus relasi');

        $this->assertSame(0, preg_match('/id="customer_code"[^>]*disabled/', $response->getContent()));
    }

    public function test_update_hanya_mengubah_baris_customer_tanpa_cascade(): void
    {
        $customer = $this->customer('external', 'NPWP-347', 'PT TEST');
        $this->mapping('YULI 005-T', 'NPWP-347');

        $response = $this->actingAs($this->user)->put(
            route('customers.update', $customer),
            $this->payload(['customer_code' => 'NPWP-999'])
        );

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success', function ($message) {
            return str_contains($message, 'referensi masih memakai kode lama');
        });

        $this->assertSame('NPWP-999', $customer->fresh()->customer_code);

        // Mapping tetap memakai kode lama (sesuai pilihan: tanpa cascade).
        $this->assertDatabaseHas('mapping_customers', ['kode_external' => 'NPWP-347']);
        $this->assertDatabaseMissing('mapping_customers', ['kode_external' => 'NPWP-999']);
    }

    public function test_kode_duplikat_di_source_yang_sama_ditolak(): void
    {
        $this->customer('external', 'NPWP-111', 'PT SATU');
        $customer = $this->customer('external', 'NPWP-222', 'PT DUA');

        $this->actingAs($this->user)
            ->put(route('customers.update', $customer), $this->payload([
                'customer_code' => 'NPWP-111',
                'customer_name' => 'PT DUA',
            ]))
            ->assertSessionHasErrors('customer_code');

        $this->assertSame('NPWP-222', $customer->fresh()->customer_code);
    }

    public function test_kode_sama_di_source_berbeda_diperbolehkan(): void
    {
        $this->customer('internal', 'SHARED-001', 'INTERNAL');
        $customer = $this->customer('external', 'NPWP-222', 'EXTERNAL');

        $this->actingAs($this->user)
            ->put(route('customers.update', $customer), $this->payload([
                'customer_code' => 'SHARED-001',
                'customer_name' => 'EXTERNAL',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame('SHARED-001', $customer->fresh()->customer_code);
    }

    public function test_tanpa_referensi_tidak_menampilkan_peringatan(): void
    {
        $customer = $this->customer('external', 'NPWP-347', 'PT TEST');

        $this->actingAs($this->user)
            ->get(route('customers.edit', $customer))
            ->assertOk()
            ->assertDontSee('Kode customer ini sudah dipakai');
    }

    private function customer(string $sourceType, string $code, string $name): Customer
    {
        return Customer::create([
            'source_type' => $sourceType,
            'customer_code' => $code,
            'customer_name' => $name,
            'customer_group_id' => $this->group->id,
            'customer_type' => 'CORPORATE',
            'payment_term_id' => $this->term->id,
            'credit_limit' => 0,
            'status' => 'ACTIVE',
        ]);
    }

    private function mapping(string $internal, string $external): MappingCustomer
    {
        return MappingCustomer::create([
            'branch' => 'JKT',
            'kode_internal' => $internal,
            'kode_external' => $external,
            'nama_internal' => $internal,
            'nama_external' => $external,
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'customer_code' => 'NPWP-347',
            'customer_name' => 'PT TEST',
            'customer_group_id' => $this->group->id,
            'customer_type' => 'CORPORATE',
            'tax_number' => null,
            'nitku' => null,
            'address' => null,
            'city' => null,
            'phone' => null,
            'email' => null,
            'payment_term_id' => $this->term->id,
            'credit_limit' => 0,
            'status' => 'ACTIVE',
            'notes' => null,
        ], $overrides);
    }
}
