<?php

namespace App\Services;

use App\Models\Supplier;

/**
 * Simpan satu payload vendor ke tabel suppliers secara idempotent:
 * tambah bila belum ada, update bila berbeda, restore bila soft-deleted.
 */
class SupplierWriter
{
    /**
     * @param  array<string,mixed>  $payload  hasil SupplierPayloadMapper.
     * @return string created|updated|unchanged|skipped
     */
    public function save(string $sourceType, string $code, array $payload): string
    {
        $code = trim($code);

        if ($code === '' || mb_strlen($code) > 100) {
            return 'skipped';
        }

        $name = trim((string) ($payload['supplier_name'] ?? ''));
        if ($name === '') {
            return 'skipped';
        }

        $model = Supplier::withTrashed()
            ->where('source_type', $sourceType)
            ->where('supplier_code', $code)
            ->first();

        if ($model === null) {
            Supplier::create($payload + [
                'supplier_code' => $code,
                'source_type' => $sourceType,
            ]);

            return 'created';
        }

        if ($model->trashed()) {
            $model->restore();
        }

        $model->fill($payload);

        if (! $model->isDirty()) {
            return 'unchanged';
        }

        $model->save();

        return 'updated';
    }
}
