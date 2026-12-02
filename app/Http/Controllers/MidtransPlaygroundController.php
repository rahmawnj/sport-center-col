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
            'action' => ['required', 'in:status,va,qris'],
            'order_id' => ['required', 'string', 'max:100'],
            'payload' => ['required_if:action,va,qris', 'array'],
            'payload.payment_type' => ['required_if:action,va,qris', 'string', 'in:bank_transfer,qris'],
            'payload.transaction_details' => ['required_if:action,va,qris', 'array'],
            'payload.transaction_details.order_id' => ['required_if:action,va,qris', 'string', 'max:100'],
            'payload.transaction_details.gross_amount' => ['required_if:action,va,qris', 'numeric', 'gt:0'],
            'payload.bank_transfer.bank' => ['required_if:action,va', 'string', 'in:bca,bni,bri,cimb'],
            'payload.qris.acquirer' => ['required_if:action,qris', 'string', 'in:gopay,airpay'],
        ]);

        $key = config('services.midtrans.server_keys.'.$data['server_key']);
        if (! is_string($key) || trim($key) === '') {
            return response()->json([
                'message' => ($data['server_key'] === '1' ? 'Production' : 'Sandbox').' Server Key belum dikonfigurasi di .env server.',
                'configured' => false,
            ], 422);
        }

        // The selected credential determines the Midtrans environment in this playground.
        $production = $data['server_key'] === '1';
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

            $expectedPaymentType = $data['action'] === 'va' ? 'bank_transfer' : 'qris';
            if (($payload['payment_type'] ?? null) !== $expectedPaymentType) {
                throw ValidationException::withMessages([
                    'payload.payment_type' => 'Payment type harus '.$expectedPaymentType.' untuk skenario yang dipilih.',
                ]);
            }

            if (($details['order_id'] ?? null) !== $data['order_id']) {
                throw ValidationException::withMessages([
                    'payload.transaction_details.order_id' => 'Order ID pada payload harus sama dengan Order ID di form.',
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
