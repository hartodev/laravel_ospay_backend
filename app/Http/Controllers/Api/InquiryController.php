<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Iak\InquiryPlnService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class InquiryController extends Controller
{
    /**
     * Cek nama pemilik meter PLN sebelum membeli token.
     * POST /api/inquiry/pln  { "customer_id": "12345678901" }
     */
    public function pln(Request $request, InquiryPlnService $inquiry): JsonResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'string', 'max:20'],
        ]);

        $id = preg_replace('/[\s\-.]/', '', $data['customer_id']);

        if (! preg_match('/^[0-9]{11,12}$/', $id)) {
            return response()->json([
                'message' => 'Nomor meter (11 digit) atau ID pelanggan (12 digit) PLN harus berupa angka.',
            ], 422);
        }

        try {
            $response = $inquiry->inquiry($id);
        } catch (Throwable $e) {
            Log::warning('Inquiry PLN gagal', ['error' => $e->getMessage()]);

            return response()->json([
                'message' => 'Layanan cek meter sedang sibuk. Coba lagi sebentar.',
            ], 502);
        }

        $d = is_array($response['data'] ?? null) ? $response['data'] : [];
        $ok = (string) ($d['status'] ?? '') === '1' || (string) ($d['rc'] ?? '') === '00';
        $name = trim((string) ($d['name'] ?? ''));

        if (! $ok || $name === '') {
            return response()->json([
                'message' => 'Nomor meter tidak ditemukan. Periksa kembali nomornya.',
            ], 422);
        }

        return response()->json([
            'customer_id' => $id,
            'name' => $name,
            'meter_no' => $d['meter_no'] ?? null,
            'subscriber_id' => $d['subscriber_id'] ?? null,
            'segment_power' => $d['segment_power'] ?? null,
        ]);
    }
}