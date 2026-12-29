<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use App\Services\SupplierAccuratePushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class SupplierAccuratePushController extends Controller
{
    public function push(Request $request, SupplierAccuratePushService $service): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer'],
        ]);

        try {
            $result = $service->pushMany($data['ids']);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
                'processed' => 0,
                'pushed' => 0,
                'exists' => 0,
                'skipped' => 0,
                'failed' => 0,
                'warnings' => [],
                'results' => [],
            ], 422);
        }

        return response()->json(['ok' => true] + $result);
    }

    public function pushOne(Supplier $supplier, SupplierAccuratePushService $service): JsonResponse
    {
        try {
            $result = $service->pushOne($supplier);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json($result, $result['ok'] ? 200 : 422);
    }
}
