<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Models\MemberProfile;
use App\Models\MemberTrainerPackage;
use App\Models\Package;
use App\Models\Role;
use App\Models\Trainer;
use App\Models\TrainerPackage;
use App\Models\Transaction;
use App\Models\User;
use App\Models\UserMembership;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use Throwable;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PublicMembershipRegistrationController extends Controller
{
    public function create(Request $request): Response
    {
        // Simpan pilihan checkout di session agar halaman tetap bisa dimuat
        // setelah query string dibersihkan dari address bar.
        $selectionKeys = ['package_id', 'trainer_package_id', 'trainer_id', 'payment_method', 'purchase_type'];
        $incomingSelection = $request->only($selectionKeys);
        if (collect($incomingSelection)->contains(fn ($value) => $value !== null && $value !== '')) {
            $request->session()->put('membership_registration_selection', array_merge(
                $request->session()->get('membership_registration_selection', []),
                array_filter($incomingSelection, fn ($value) => $value !== null && $value !== ''),
            ));
        }

        $storedSelection = $request->session()->get('membership_registration_selection', []);
        foreach ($selectionKeys as $key) {
            if (! $request->filled($key) && array_key_exists($key, $storedSelection)) {
                $request->merge([$key => $storedSelection[$key]]);
            }
        }

        $isTrainerOnly = $request->input('purchase_type') === 'trainer';
        $package = null;
        $trainerPackage = null;
        $trainer = null;

        if (! $isTrainerOnly) {
            $package = $this->availableMembershipPackages()
                ->whereKey($request->integer('package_id'))
                ->firstOrFail();
        }

        if ($isTrainerOnly || $request->filled('trainer_package_id')) {
            $trainerPackage = TrainerPackage::query()
                ->where('is_active', true)
                ->whereHas('sport', fn ($query) => $query
                    ->where('status', 'active')
                    ->where('has_membership', true))
                ->findOrFail($request->integer('trainer_package_id'));
            if ($package) {
                abort_unless((int) $trainerPackage->sport_id === (int) $package->sport_id, 404);
            }
        }

        if ($request->filled('trainer_id')) {
            abort_unless($trainerPackage, 404);
            $sportId = $package?->sport_id ?? $trainerPackage->sport_id;
            $trainer = Trainer::query()
                ->whereHas('sports', fn ($query) => $query->where('sports.id', $sportId))
                ->findOrFail($request->integer('trainer_id'));
        }

        abort_if($trainerPackage && ! $trainer, 404, 'Pilih trainer untuk paket yang dipilih.');

        return Inertia::render('landing-page/membership/Register', [
            'selection' => [
                'purchase_type' => $isTrainerOnly ? 'trainer' : 'membership',
                'package' => $package ? [
                    'id' => $package->id,
                    'name' => $package->name,
                    'sport_id' => $package->sport_id,
                    'sport' => $package->sport?->name,
                    'duration_days' => (int) $package->duration_days,
                    'price' => (float) $package->price,
                ] : null,
                'trainer_package' => $trainerPackage ? [
                    'id' => $trainerPackage->id,
                    'sport_id' => $trainerPackage->sport_id,
                    'sport' => $trainerPackage->sport?->name,
                    'name' => $trainerPackage->name,
                    'total_sessions' => (int) $trainerPackage->total_sessions,
                    'duration_days' => (int) $trainerPackage->duration_days,
                    'price' => (float) $trainerPackage->price,
                ] : null,
                'trainer' => $trainer ? [
                    'id' => $trainer->id,
                    'name' => $trainer->name,
                    'specialty' => $trainer->specialty,
                ] : null,
                'total' => (float) ($package?->price ?? 0) + (float) ($trainerPackage?->price ?? 0),
                'payment_method' => 'qris',
            ],
            'appName' => config('app.name'),
            'currentUser' => $request->user()?->role?->name === 'Member' && $request->user()->memberProfile()->exists() ? [
                'name' => $request->user()->name,
                'email' => $request->user()->email,
            ] : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        try {
            return $this->processStore($request);
        } catch (Throwable $exception) {
            Log::error('Membership registration checkout gagal.', [
                'user_id' => $request->user()?->id,
                'purchase_type' => $request->input('purchase_type', 'membership'),
                'package_id' => $request->input('package_id'),
                'trainer_package_id' => $request->input('trainer_package_id'),
                'trainer_id' => $request->input('trainer_id'),
                'payment_method' => $request->input('payment_method'),
                'request_url' => $request->fullUrl(),
                'exception' => get_class($exception),
                'message' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'trace' => $exception->getTraceAsString(),
            ]);

            throw $exception;
        }
    }

    private function processStore(Request $request): RedirectResponse
    {
        $isExistingMember = $request->user()?->role?->name === 'Member'
            && $request->user()->memberProfile()->exists();
        $isTrainerOnly = $request->input('purchase_type') === 'trainer';

        $rules = [
            'package_id' => [$isTrainerOnly ? 'nullable' : 'required', 'integer', 'exists:packages,id'],
            'trainer_package_id' => [$isTrainerOnly ? 'required' : 'nullable', 'integer', 'exists:trainer_packages,id'],
            'trainer_id' => ['nullable', 'required_with:trainer_package_id', 'integer', 'exists:trainers,id'],
            'purchase_type' => ['nullable', Rule::in(['membership', 'trainer'])],
            'terms_accepted' => ['required', 'accepted'],
            'payment_method' => ['nullable', Rule::in(['qris'])],
        ];

        if (! $isExistingMember) {
            $rules += [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
                'phone' => ['required', 'string', 'max:25'],
                'password' => ['required', 'string', 'min:8', 'confirmed'],
            ];
        }

        $data = $request->validate($rules);
        $package = ! empty($data['package_id'])
            ? $this->availableMembershipPackages()->findOrFail($data['package_id'])
            : null;
        $trainerPackage = null;
        $trainer = null;
        $sportId = $package?->sport_id;

        if (! empty($data['trainer_package_id'])) {
            $trainerPackage = TrainerPackage::query()
                ->where('is_active', true)
                ->whereHas('sport', fn ($query) => $query
                    ->where('status', 'active')
                    ->where('has_membership', true))
                ->findOrFail($data['trainer_package_id']);
            $sportId ??= $trainerPackage->sport_id;
            abort_unless((int) $trainerPackage->sport_id === (int) $sportId, 422, 'Fasilitas paket trainer tidak sesuai.');
            $trainer = Trainer::query()
                ->whereHas('sports', fn ($query) => $query->where('sports.id', $sportId))
                ->findOrFail($data['trainer_id']);
        }

        if (! $package && ! $trainerPackage) {
            abort(422, 'Pilih paket yang ingin dibeli.');
        }

        $result = DB::transaction(function () use ($request, $data, $package, $trainerPackage, $trainer, $sportId, $isExistingMember) {
            $user = $isExistingMember ? $request->user() : null;

            if (! $user) {
                $memberRole = Role::firstOrCreate(['name' => 'Member']);
                $user = new User([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'password' => $data['password'],
                ]);
                $user->role()->associate($memberRole);
                $user->save();
                MemberProfile::create(['user_id' => $user->id, 'phone' => $data['phone']]);
            }

            // Serialisasi pembelian member yang sama agar dua checkout bersamaan
            // tidak mendapatkan tanggal mulai yang bertabrakan.
            User::query()->lockForUpdate()->findOrFail($user->id);

            // Semua pembelian membership dan trainer memakai satu antrean
            // global per member, tanpa membedakan fasilitas atau jenis paket.
            $latestMembershipEnd = UserMembership::query()
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->whereDate('end_date', '>=', today())
                ->lockForUpdate()
                ->max('end_date');

            $latestTrainerEnd = MemberTrainerPackage::query()
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->whereDate('expires_at', '>=', today())
                ->lockForUpdate()
                ->max('expires_at');

            $latestEnd = collect([$latestMembershipEnd, $latestTrainerEnd])
                ->filter()
                ->map(fn ($date) => \Illuminate\Support\Carbon::parse($date))
                ->sort()
                ->last();

            $start = $latestEnd ? $latestEnd->copy()->addDay() : today();

            $transaction = Transaction::create([
                'user_id' => $user->id,
                'transactionable_type' => $package ? 'membership' : 'trainer_package',
                'booking_source' => 'website',
                'input_by' => null,
                'input_by_automatic' => true,
                'handled_by' => null,
                'handled_by_automatic' => true,
                'guest_name' => $user->name,
                'total_amount' => (float) ($package?->price ?? 0) + (float) ($trainerPackage?->price ?? 0),
                'payment_method' => 'qris',
                'payment_status' => 'unpaid',
            ]);

            if ($package) {
                $membershipEnd = $start->copy()->addDays(max(1, (int) $package->duration_days) - 1);
                UserMembership::create([
                    'user_id' => $user->id,
                    'package_id' => $package->id,
                    'device_id' => Device::forSport($package->sport_id)?->id,
                    'start_date' => $start->toDateString(),
                    'end_date' => $membershipEnd->toDateString(),
                    // Checkout is not activation. The membership becomes
                    // active only after its linked transaction is approved as paid.
                    'status' => 'pending',
                    'transaction_id' => $transaction->id,
                ]);
            }

            if ($trainerPackage && $trainer) {
                $trainerEnd = $start->copy()->addDays(max(1, (int) $trainerPackage->duration_days) - 1);
                MemberTrainerPackage::create([
                    'user_id' => $user->id,
                    'trainer_package_id' => $trainerPackage->id,
                    'trainer_id' => $trainer->id,
                    'sport_id' => $sportId,
                    'start_date' => $start->toDateString(),
                    'expires_at' => $trainerEnd->toDateString(),
                    'total_sessions' => $trainerPackage->total_sessions,
                    'used_sessions' => 0,
                    'trainer_share_percentage' => $trainerPackage->trainer_share_percentage,
                    'status' => 'pending',
                    'transaction_id' => $transaction->id,
                ]);
            }

            return ['user' => $user, 'transaction' => $transaction];
        });

        $user = $result['user'];
        $transaction = $result['transaction'];

        if (! $isExistingMember) {
            Auth::login($user);
            $request->session()->regenerate();
        }

        $request->session()->forget('membership_registration_selection');

        $production = (bool) config('services.midtrans.is_production');
        $serverKey = config('services.midtrans.server_keys.'.($production ? '1' : '2'));
        if (! is_string($serverKey) || trim($serverKey) === '') {
            Log::error('Midtrans QRIS membership charge skipped: server key is not configured.', [
                'transaction_id' => $transaction->id,
                'invoice_number' => $transaction->invoice_number,
                'amount' => (float) $transaction->total_amount,
                'environment' => $production ? 'production' : 'sandbox',
            ]);

            return redirect()->route('member.payments.show', $transaction->id)
                ->with('payment_error', 'QRIS belum dapat dibuat. Server Key Midtrans belum dikonfigurasi.');
        }

        $baseUrl = $production ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';
        $payload = [
            'payment_type' => 'qris',
            'transaction_details' => [
                'order_id' => $transaction->midtransOrderId(),
                'gross_amount' => (int) round((float) $transaction->total_amount),
            ],
            'qris' => ['acquirer' => 'gopay'],
            'customer_details' => array_filter([
                'first_name' => $user->name,
                'email' => $user->email,
                'phone' => $user->memberProfile?->phone,
            ]),
        ];

        try {
            $response = Http::acceptJson()->withBasicAuth($serverKey, '')->timeout(25)
                ->post($baseUrl.'/v2/charge', $payload);
            if (! $response->successful()) {
                Log::error('Midtrans QRIS membership charge failed.', [
                    'transaction_id' => $transaction->id,
                    'invoice_number' => $transaction->invoice_number,
                    'amount' => (float) $transaction->total_amount,
                    'environment' => $production ? 'production' : 'sandbox',
                    'http_status' => $response->status(),
                    'response_body' => $response->body(),
                ]);

                return redirect()->route('member.payments.show', $transaction->id)
                    ->with('payment_error', 'Midtrans gagal membuat QRIS. Silakan coba lagi atau hubungi pengelola.');
            }

            $midtrans = $response->json();
            $qrUrl = collect($midtrans['actions'] ?? [])->firstWhere('name', 'generate-qr-code')['url'] ?? null;
            if (! $qrUrl) {
                Log::error('Midtrans QRIS response missing QR URL.', [
                    'transaction_id' => $transaction->id,
                    'invoice_number' => $transaction->invoice_number,
                    'http_status' => $response->status(),
                    'response_body' => $midtrans,
                ]);
                return redirect()->route('member.payments.show', $transaction->id)
                    ->with('payment_error', 'Midtrans tidak mengembalikan tautan QRIS.');
            }

            $transaction->forceFill([
                'qris_url' => $qrUrl,
                'qris_expiry_at' => isset($midtrans['expiry_time']) ? \Illuminate\Support\Carbon::parse($midtrans['expiry_time']) : null,
                'midtrans_transaction_id' => $midtrans['transaction_id'] ?? null,
                'midtrans_transaction_status' => $midtrans['transaction_status'] ?? 'pending',
                'midtrans_environment' => $production ? 'production' : 'sandbox',
            ])->save();
        } catch (Throwable $exception) {
            Log::error('Midtrans QRIS membership connection failed.', [
                'transaction_id' => $transaction->id,
                'invoice_number' => $transaction->invoice_number,
                'amount' => (float) $transaction->total_amount,
                'environment' => $production ? 'production' : 'sandbox',
                'exception' => get_class($exception),
                'message' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);
            return redirect()->route('member.payments.show', $transaction->id)
                ->with('payment_error', 'Tidak dapat terhubung ke Midtrans untuk membuat QRIS.');
        }

        return redirect()->route('member.payments.show', $transaction->id)
            ->with('success', $package
                ? 'Checkout berhasil dibuat. Membership dan add-on trainer tergabung dalam satu transaksi.'
                : 'Checkout paket personal trainer berhasil dibuat.');
    }

    private function availableMembershipPackages()
    {
        return Package::query()
            ->with('sport:id,name,status,is_bookable_online,has_membership')
            ->where('type', 'membership')
            ->whereNotNull('duration_days')
            ->whereHas('sport', fn ($query) => $query
                ->where('status', 'active')
                ->where('has_membership', true));
    }
}
