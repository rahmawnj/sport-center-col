<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class MidtransPlaygroundController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'server_key' => ['required', 'in:1,2'],
            'action' => ['required', 'in:status,charge'],
            'order_id' => ['required', 'string', 'max:100'],
            'payload' => ['nullable', 'array'],
        ]);

        $key = config('services.midtrans.server_keys.'.$data['server_key']);
        if (! is_string($key) || trim($key) === '') {
            return response()->json([
                'message' => 'Server Key '.$data['server_key'].' belum dikonfigurasi di .env server.',
                'configured' => false,
            ], 422);
        }

        $production = (bool) config('services.midtrans.is_production', false);
        $baseUrl = $production ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';

        if ($data['action'] === 'status') {
            $method = 'GET';
            $url = $baseUrl.'/v2/'.rawurlencode($data['order_id']).'/status';
            $payload = null;
        } else {
            $method = 'POST';
            $url = $baseUrl.'/v2/charge';
            $payload = $data['payload'] ?? [];
            $details = $payload['transaction_details'] ?? [];

            if (($details['order_id'] ?? null) !== $data['order_id']) {
                throw ValidationException::withMessages([
                    'payload.transaction_details.order_id' => 'Order ID pada payload harus sama dengan Order ID di form.',
                ]);
            }

            if (! isset($details['gross_amount']) || ! is_numeric($details['gross_amount']) || (float) $details['gross_amount'] <= 0) {
                throw ValidationException::withMessages([
                    'payload.transaction_details.gross_amount' => 'gross_amount wajib berupa angka lebih dari 0.',
                ]);
            }
        }

        $startedAt = microtime(true);

        try {
            $client = Http::acceptJson()
                ->withBasicAuth($key, '')
                ->withHeaders(['User-Agent' => 'SportCenter-API-Playground/1.0'])
                ->timeout(30);

            $response = $method === 'GET' ? $client->get($url) : $client->post($url, $payload);

            return response()->json([
                'environment' => $production ? 'production' : 'sandbox',
                'method' => $method,
                'url' => $url,
                'http_status' => $response->status(),
                'elapsed_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'response_headers' => [
                    'content-type' => $response->header('Content-Type'),
                    'x-request-id' => $response->header('X-Request-Id'),
                ],
                'raw_body' => $response->body(),
            ]);
        } catch (ConnectionException $exception) {
            return response()->json([
                'message' => 'Tidak dapat terhubung ke Midtrans.',
                'error' => $exception->getMessage(),
                'elapsed_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ], 502);
        }
    }
}
