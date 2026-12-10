<?php

namespace Tests\Feature;

use App\Models\ExternalDocument;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DetailSaleBulkCreateChunkTest extends TestCase
{
    use RefreshDatabase;

    private function actingUser(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']));

        return $user;
    }

    private function enableAccurate(): void
    {
        Setting::updateOrCreate(['key' => 'accurate_api_token'], ['value' => 'dummy-token']);
        Setting::updateOrCreate(['key' => 'accurate_signature_secret'], ['value' => 'dummy-secret']);
    }

    public function test_bulk_create_menolak_lebih_dari_20_dokumen(): void
    {
        $docs = [];
        for ($i = 1; $i <= 21; $i++) {
            $docs[] = 'DMXS2602' . str_pad((string) $i, 4, '0', STR_PAD_LEFT);
        }

        $response = $this->actingAs($this->actingUser())->postJson(route('detail-sales.create-ext-bulk'), [
            'docs' => $docs,
            'types' => ['so'],
            'source' => 'internal',
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['docs']);
        $this->assertStringContainsString('Maksimal 20 dokumen', (string) $response->json('message'));
    }

    public function test_bulk_create_menerima_tepat_20_dokumen(): void
    {
        $this->enableAccurate();

        $docs = [];
        for ($i = 1; $i <= 20; $i++) {
            $doc = 'DMXS2602' . str_pad((string) $i, 4, '0', STR_PAD_LEFT);
            $docs[] = $doc;

            ExternalDocument::create([
                'doc_number' => $doc,
                'type' => ExternalDocument::TYPE_SO,
                'accurate_id' => 1000 + $i,
                'accurate_number' => $doc,
            ]);
        }

        $response = $this->actingAs($this->actingUser())->postJson(route('detail-sales.create-ext-bulk'), [
            'docs' => $docs,
            'types' => ['so'],
            'source' => 'internal',
        ]);

        $response->assertOk()->assertJson(['ok' => true]);

        $results = $response->json('results');
        $this->assertCount(20, $results);
        $this->assertTrue(collect($results)->every(fn (array $row) => $row['ok'] && $row['already']));
    }
}
