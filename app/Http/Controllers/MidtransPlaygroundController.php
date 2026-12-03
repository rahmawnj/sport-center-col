<?php

namespace App\Http\Controllers;

use App\Models\Transaction;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MidtransPlaygroundController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'server_key' => ['required', 'in:1,2'],
            'action' => ['required', 'in:status,va,qris,notify_status'],
            'order_id' => ['required', 'string', 'max:100'],
            'payload' => ['required_if:action,va,qris', 'array'],
            'payload.payment_type' => ['required_if:action,va,qris', 'string', 'in:bank_transfer,qris'],
            'payload.transaction_details' => ['required_if:action,va,qris', 'array'],
            'payload.transaction_details.order_id' => ['required_if:action,va,qris', 'string', 'max:100'],
            'payload.transaction_details.gross_amount' => ['required_if:action,va,qris', 'numeric', 'gt:0'],
            'payload.bank_transfer.bank' => ['required_if:action,va', 'string', 'in:bca,bni,bri,cimb'],
            'payload.qris.acquirer' => ['required_if:action,qris', 'string', 'in:gopay,airpay'],
            'transaction_status' => ['required_if:action,notify_status', 'string', 'in:pending,settlement,capture,expire,cancel,deny'],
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

        if ($data['action'] === 'notify_status') {
            if ($production) {
                return response()->json(['message' => 'Simulasi notification hanya diizinkan menggunakan Sandbox Server Key.'], 422);
            }

            $transaction = Transaction::query()
                ->where('invoice_number', $data['order_id'])
                ->where('transactionable_type', 'walk_in')
                ->first();

            if (! $transaction || $transaction->payment_method !== 'qris') {
                return response()->json(['message' => 'Invoice Walk-in QRIS tidak ditemukan. Gunakan invoice dari transaksi Walk-in QRIS yang dibuat di aplikasi.'], 404);
            }

            if ($transaction->midtrans_environment !== 'sandbox') {
                return response()->json(['message' => 'Transaksi ini bukan transaksi Sandbox. Simulasi ditolak.'], 422);
            }

            if ($transaction->payment_review_status === 'accepted') {
                return response()->json(['message' => 'Pembayaran transaksi ini sudah diterima.'], 409);
            }

            $grossAmount = number_format((float) $transaction->total_amount, 2, '.', '');
            $transactionStatus = $data['transaction_status'];
            $statusCode = match ($transactionStatus) {
                'pending' => '201',
                'deny' => '202',
                default => '200',
            };
            $notification = [
                'order_id' => $transaction->invoice_number,
                'status_code' => $statusCode,
                'gross_amount' => $grossAmount,
                'transaction_id' => 'SIMULATED-'.strtoupper(Str::random(12)),
                'transaction_status' => $transactionStatus,
                'signature_key' => hash('sha512', $transaction->invoice_number.$statusCode.$grossAmount.$key),
            ];

            $startedAt = microtime(true);
            try {
                $response = Http::acceptJson()->timeout(15)->post(route('payments.midtrans.notification'), $notification);
            } catch (ConnectionException $exception) {
                return response()->json([
                    'message' => 'Tidak dapat menghubungi callback aplikasi.',
                    'error' => $exception->getMessage(),
                    'elapsed_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                ], 502);
            }

            $callbackBody = $response->json() ?? $response->body();
            return response()->json([
                'environment' => 'sandbox',
                'method' => 'POST',
                'url' => route('payments.midtrans.notification'),
                'http_status' => $response->status(),
                'simulated_as' => 'Midtrans payment notification',
                'notification_payload' => $notification,
                'callback_response' => $callbackBody,
                'raw_body' => json_encode([
                    'simulated_as' => 'Midtrans payment notification',
                    'notification' => $notification,
                    'application_callback' => $callbackBody,
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'elapsed_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ], $response->status());
        }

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
            $originalOrderId = $data['order_id'];
            $retriedAfterOrderIdConflict = false;

            // Midtrans returns 406 when an Order ID has already been used.
            // In Sandbox only, retry once with a fresh ID so the playground remains usable.
            if ($response->status() === 406 && ! $production && $method === 'POST') {
                $newOrderId = substr($originalOrderId, 0, 78).'-R'.strtoupper(Str::random(12));
                $payload['transaction_details']['order_id'] = $newOrderId;
                $response = $client->post($url, $payload);
                $retriedAfterOrderIdConflict = true;
            }

            return response()->json([
                'environment' => $production ? 'production' : 'sandbox',
                'method' => $method,
                'url' => $url,
                'original_order_id' => $originalOrderId,
                'effective_order_id' => $payload['transaction_details']['order_id'] ?? $originalOrderId,
                'retried_after_order_id_conflict' => $retriedAfterOrderIdConflict,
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
