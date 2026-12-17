<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AccountsController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\ClassManagementController;
use App\Http\Controllers\MemberClassController;
use App\Http\Controllers\BookingTimeSlotController;
use App\Http\Controllers\VenueController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\FacilityController;
use App\Http\Controllers\FacilityWalkInController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\MemberDashboardController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\MembershipController;
use App\Http\Controllers\MembershipPackageController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\PublicBookingController;
use App\Http\Controllers\PublicWalkInController;
use App\Http\Controllers\PublicHomeController;
use App\Http\Controllers\PublicMembershipController;
use App\Http\Controllers\PublicMembershipRegistrationController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\TrainerController;
use App\Http\Controllers\TrainerDashboardController;
use App\Http\Controllers\TrainerPackageController;
use App\Http\Controllers\TrainerSessionController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\QrCheckController;
use App\Http\Controllers\VerifyController;
use App\Http\Middleware\EnsurePublicPurchaseAllowed;
use App\Http\Middleware\EnsureUserRole;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', [PublicHomeController::class, 'index'])->name('home');
Route::get('contact', fn () => Inertia::render('landing-page/contact/Index'))->name('contact');

// Read-only availability endpoints are shared by public booking pages and the cashier.
// Purchase restrictions remain on the actual customer-facing checkout routes.
    Route::get('book/availability', [PublicBookingController::class, 'availability'])->name('booking.availability');
    Route::get('walk-in/availability', [PublicWalkInController::class, 'availability'])->name('walk-in.availability');
// Form pendaftaran boleh dibuka oleh semua role agar tautan dari homepage
// selalu menuju multistep form. Pembelian tetap dibatasi oleh middleware pada POST.
Route::get('membership/register', [PublicMembershipRegistrationController::class, 'create'])->name('membership.register');
Route::get('membership/{package}', [PublicMembershipController::class, 'show'])->whereNumber('package')->name('membership.show');

Route::middleware(EnsurePublicPurchaseAllowed::class)->group(function () {
    Route::post('membership/register', [PublicMembershipRegistrationController::class, 'store'])->name('membership.register.store');
    Route::post('membership/register/switch-account', function (Request $request) {
        Illuminate\Support\Facades\Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    })->name('membership.register.switch-account');

    Route::get('walk-in', [PublicWalkInController::class, 'index'])->name('walk-in.index');
    Route::get('walk-in/form', [PublicWalkInController::class, 'index'])->name('walk-in.form');
    Route::post('walk-in', [PublicWalkInController::class, 'store'])->name('walk-in.store');

});
Route::post('payments/midtrans/notification', [PublicWalkInController::class, 'midtransNotification'])
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
    ->name('payments.midtrans.notification');
Route::get('receipt/{invoice}', function (Request $request, string $invoice) {
    $transaction = \App\Models\Transaction::query()
        ->where('invoice_number', $invoice)
        ->firstOrFail();

    return match ($transaction->transactionable_type) {
        'walk_in' => app(PublicWalkInController::class)->receipt($invoice),
        'booking' => app(PublicBookingController::class)->receipt($request, $invoice),
        'class' => app(MemberClassController::class)->receipt($invoice),
        default => abort(404),
    };
})->name('receipt');

// Backward-compatible receipt URLs: every transaction opens the same canonical URL.
Route::get('kelas/receipt/{invoice}', fn (string $invoice) => redirect()->route('receipt', ['invoice' => $invoice]));
Route::get('walk-in/receipt/{invoice}', fn (string $invoice) => redirect()->route('receipt', ['invoice' => $invoice]));
Route::get('book/receipt/{invoice}', fn (string $invoice) => redirect()->route('receipt', ['invoice' => $invoice]));

Route::middleware(EnsurePublicPurchaseAllowed::class)->group(function () {
    Route::get('book', [PublicBookingController::class, 'index'])->name('booking.index');
    Route::post('book', [PublicBookingController::class, 'store'])->name('booking.store');

    Route::get('kelas', [MemberClassController::class, 'publicIndex'])->name('classes.public');
    Route::post('kelas/{schedule}/register', [MemberClassController::class, 'storePublic'])->name('classes.public.register');


});

Route::get('verify', [VerifyController::class, 'show'])->name('verify');

Route::get('api-docs', fn () => Inertia::render('api-docs/Index', [
    'devices' => \App\Models\Device::query()
        ->select('id', 'name', 'device_code', 'type', 'connection_type', 'status')
        ->orderBy('name')
        ->get(),
]))->name('api-docs');
Route::post('api-docs/midtrans/simulate', [PublicWalkInController::class, 'simulateMidtransNotification'])
    ->name('api-docs.midtrans.simulate');

Route::middleware(['auth'])->group(function () {
    Route::get('admin', function (Request $request) {
        if ($request->user()->role?->name === 'Member') {
            return redirect()->route('member.dashboard');
        }

        if ($request->user()->role?->name === 'Trainer') {
            return redirect()->route('trainer.dashboard');
        }

        abort_unless(in_array($request->user()->role?->name, ['Superadmin', 'Admin'], true), 403);

        return app(DashboardController::class)->index($request);
    })->name('dashboard');

    Route::post('admin/impersonation/stop', [ImpersonationController::class, 'stop'])->name('impersonation.stop');

    Route::get('admin/monitoring', [DashboardController::class, 'monitoring'])
        ->middleware(EnsureUserRole::class.':Superadmin')
        ->name('monitoring');

    Route::get('admin/monitoring/data', [DashboardController::class, 'monitoringData'])
        ->middleware(EnsureUserRole::class.':Superadmin')
        ->name('monitoring.data');

    Route::get('member/trainer-schedules/{schedule}', [TrainerSessionController::class, 'showMember'])->middleware(EnsureUserRole::class.':Member')->name('member.trainer-schedules.show');
    Route::post('member/trainer-schedules/{schedule}/confirm', [TrainerSessionController::class, 'confirmMember'])->middleware(EnsureUserRole::class.':Member')->name('member.trainer-schedules.confirm');

    Route::get('member/dashboard', [MemberDashboardController::class, 'index'])
        ->middleware(EnsureUserRole::class.':Member')
        ->name('member.dashboard');

    Route::prefix('member')->name('member.')->middleware(EnsureUserRole::class.':Member')->group(function () {
        Route::redirect('classes', '/member/bookings')->name('classes');
        Route::post('classes/{schedule}/register', [MemberClassController::class, 'store'])->name('classes.register');
        Route::get('bookings', [MemberDashboardController::class, 'bookings'])->name('bookings');
        Route::get('membership', [MemberDashboardController::class, 'membership'])->name('membership');
        Route::get('membership/{membership}', [MemberDashboardController::class, 'membershipShow'])->name('membership.show');
        Route::get('payments', [MemberDashboardController::class, 'payments'])->name('payments');
        Route::get('payments/{transaction}', [MemberDashboardController::class, 'paymentShow'])->name('payments.show');
        Route::post('payments/{transaction}/cancel', [MemberDashboardController::class, 'cancelPayment'])->name('payments.cancel');
        Route::get('qr-code', [MemberDashboardController::class, 'qrCode'])->name('qr-code');
        Route::get('profile', [MemberDashboardController::class, 'profile'])->name('profile');
        Route::post('profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::redirect('settings', '/member/profile')->name('settings');
    });

    Route::prefix('trainer')->name('trainer.')->middleware(EnsureUserRole::class.':Trainer')->group(function () {
        Route::get('schedules', [TrainerDashboardController::class, 'schedules'])->name('schedules.index');
        Route::get('schedules/{schedule}', [TrainerSessionController::class, 'showTrainer'])->name('schedules.show');
        Route::post('schedules/{schedule}/confirm', [TrainerSessionController::class, 'confirmTrainer'])->name('schedules.confirm');
        Route::get('dashboard', [TrainerDashboardController::class, 'index'])->name('dashboard');
        Route::get('income', [TrainerDashboardController::class, 'income'])->name('income');
        Route::get('members', [TrainerDashboardController::class, 'members'])->name('members');
        Route::get('members/{memberTrainerPackage}', [TrainerDashboardController::class, 'memberShow'])->name('members.show');
        Route::get('profile', [TrainerDashboardController::class, 'profile'])->name('profile');
        Route::put('profile', [TrainerDashboardController::class, 'updateProfile'])->name('profile.update');
    });

    Route::prefix('admin')->middleware([EnsureUserRole::class.':Superadmin,Admin'])->group(function () {
        Route::get('operasional/cek-qr', [QrCheckController::class, 'index'])->name('operasional.qr-check');
        Route::post('operasional/cek-qr', [QrCheckController::class, 'check'])->name('operasional.qr-check.submit');

        Route::get('transactions', [TransactionController::class, 'index'])->name('transactions.index');
        Route::get('transactions/export', [TransactionController::class, 'export'])->name('transactions.export');
        Route::get('transactions/create', [TransactionController::class, 'create'])->name('transactions.create');
        Route::post('transactions', [TransactionController::class, 'store'])->name('transactions.store');
        Route::get('transactions/{transaction}/edit', [TransactionController::class, 'edit'])->name('transactions.edit');
        Route::put('transactions/{transaction}', [TransactionController::class, 'update'])->name('transactions.update');
        Route::post('transactions/{transaction}/mqtt/retry', [TransactionController::class, 'retryMqtt'])->name('transactions.mqtt.retry');
        Route::post('transactions/{transaction}/qris/check', [TransactionController::class, 'checkQrisStatus'])->name('transactions.qris.check');
        Route::get('transactions/{transaction}', [TransactionController::class, 'show'])->name('transactions.show');
    });

    Route::prefix('admin')->middleware([EnsureUserRole::class.':Superadmin'])->group(function () {
        Route::get('accounts', [AccountsController::class, 'index'])->name('accounts.index');
        Route::post('accounts/{user}/impersonate', [ImpersonationController::class, 'start'])->whereNumber('user')->name('accounts.impersonate');
        Route::redirect('classes', '/admin/sports')->name('classes.index');
        Route::post('sports/{sport}/classes', [ClassManagementController::class, 'store'])->name('sports.classes.store');
        Route::put('classes/{sportClass}', [ClassManagementController::class, 'update'])->name('classes.update');
        Route::delete('classes/{sportClass}', [ClassManagementController::class, 'destroy'])->name('classes.destroy');
        Route::post('classes/{sportClass}/schedules', [ClassManagementController::class, 'storeSchedule'])->name('classes.schedules.store');
        Route::put('class-schedules/{schedule}', [ClassManagementController::class, 'updateSchedule'])->name('class-schedules.update');
        Route::delete('class-schedules/{schedule}', [ClassManagementController::class, 'destroySchedule'])->name('class-schedules.destroy');
        Route::put('class-schedules/{schedule}/status', [ClassManagementController::class, 'updateScheduleStatus'])->name('class-schedules.status');
        Route::put('session-participants/{participant}/attendance', [ClassManagementController::class, 'updateParticipantAttendance'])->name('session-participants.attendance');

        Route::post('sports/{sport}/booking-time-slots', [BookingTimeSlotController::class, 'store'])->name('sports.booking-time-slots.store');
        Route::put('sports/{sport}/booking-time-slots/{bookingTimeSlot}', [BookingTimeSlotController::class, 'update'])->name('sports.booking-time-slots.update');
        Route::delete('sports/{sport}/booking-time-slots/{bookingTimeSlot}', [BookingTimeSlotController::class, 'destroy'])->name('sports.booking-time-slots.destroy');

        Route::get('sports', [FacilityController::class, 'index'])->name('sports.index');
        Route::post('sports', [FacilityController::class, 'store'])->name('sports.store');
        Route::get('sports/{sport}', [FacilityController::class, 'show'])->name('sports.show');
        Route::patch('sports/{sport}/capabilities', [FacilityController::class, 'updateCapabilities'])->name('sports.capabilities.update');
        Route::post('sports/{sport}/walk-in/pricing-rules', [FacilityWalkInController::class, 'storePricingRule'])->name('sports.walk-in.pricing-rules.store');
        Route::put('walk-in/pricing-rules/{rule}', [FacilityWalkInController::class, 'updatePricingRule'])->name('walk-in.pricing-rules.update');
        Route::delete('walk-in/pricing-rules/{rule}', [FacilityWalkInController::class, 'destroyPricingRule'])->name('walk-in.pricing-rules.destroy');
        Route::put('sports/{sport}', [FacilityController::class, 'update'])->name('sports.update');
        Route::delete('sports/{sport}', [FacilityController::class, 'destroy'])->name('sports.destroy');

        Route::post('sports/{sport}/packages', [PackageController::class, 'store'])->name('packages.store');
        Route::put('packages/{package}', [PackageController::class, 'update'])->name('packages.update');
        Route::delete('packages/{package}', [PackageController::class, 'destroy'])->name('packages.destroy');

        Route::post('sports/{sport}/units', [VenueController::class, 'store'])->name('units.store');
        Route::put('units/{unit}', [VenueController::class, 'update'])->name('units.update');
        Route::delete('units/{unit}', [VenueController::class, 'destroy'])->name('units.destroy');

        Route::post('sports/{sport}/devices', [DeviceController::class, 'store'])->name('devices.store');
        Route::put('devices/{device}', [DeviceController::class, 'update'])->name('devices.update');
        Route::delete('devices/{device}', [DeviceController::class, 'destroy'])->name('devices.destroy');

        Route::get('admins', [AdminController::class, 'index'])->name('admins.index');
        Route::post('admins', [AdminController::class, 'store'])->name('admins.store');
        Route::put('admins/{admin}', [AdminController::class, 'update'])->name('admins.update');
        Route::post('admins/{admin}', [AdminController::class, 'update'])->name('admins.update.upload');
        Route::delete('admins/{admin}', [AdminController::class, 'destroy'])->name('admins.destroy');

        Route::get('members', [MemberController::class, 'index'])->name('members.index');
        Route::get('members/{member}', [MemberController::class, 'show'])->name('members.show');
        Route::post('members', [MemberController::class, 'store'])->name('members.store');
        Route::put('members/{member}', [MemberController::class, 'update'])->name('members.update');
        Route::delete('members/{member}', [MemberController::class, 'destroy'])->name('members.destroy');

        Route::redirect('membership-packages', '/admin/sports')->name('membership-packages.index');
        Route::post('membership-packages', [MembershipPackageController::class, 'store'])->name('membership-packages.store');
        Route::put('membership-packages/{package}', [MembershipPackageController::class, 'update'])->name('membership-packages.update');
        Route::delete('membership-packages/{package}', [MembershipPackageController::class, 'destroy'])->name('membership-packages.destroy');

        Route::get('memberships', [MembershipController::class, 'index'])->name('memberships.index');
        Route::get('memberships/{membership}', [MembershipController::class, 'show'])->name('memberships.show');
        Route::put('memberships/{membership}', [MembershipController::class, 'update'])->name('memberships.update');
        Route::post('memberships/{membership}/renew', [MembershipController::class, 'renew'])->name('memberships.renew');

        Route::get('reports/{type?}', [ReportController::class, 'index'])->name('reports.index');

        Route::get('trainers', [TrainerController::class, 'index'])->name('trainers.index');
        Route::get('trainers/{trainer}', [TrainerController::class, 'show'])->name('trainers.show');
        Route::post('trainers', [TrainerController::class, 'store'])->name('trainers.store');
        Route::put('trainers/{trainer}', [TrainerController::class, 'update'])->name('trainers.update');
        Route::delete('trainers/{trainer}', [TrainerController::class, 'destroy'])->name('trainers.destroy');

        Route::redirect('trainer-packages', '/admin/sports')->name('trainer-packages.index');
        Route::get('membership-trainers', [TrainerPackageController::class, 'membershipTrainers'])->name('membership-trainers.index');
        Route::get('membership-trainers/{memberTrainerPackage}', [TrainerPackageController::class, 'membershipTrainerShow'])->name('membership-trainers.show');
        Route::put('membership-trainers/{memberTrainerPackage}/trainer-share', [TrainerPackageController::class, 'updateTrainerShare'])->name('membership-trainers.trainer-share.update');
        Route::post('membership-trainers/{memberTrainerPackage}/schedules', [TrainerSessionController::class, 'store'])->name('membership-trainers.schedules.store');
        Route::put('trainer-session-schedules/{schedule}', [TrainerSessionController::class, 'update'])->name('trainer-session-schedules.update');
        Route::post('trainer-session-schedules/{schedule}/result', [TrainerSessionController::class, 'setResult'])->name('trainer-session-schedules.result');
        Route::post('trainer-packages', [TrainerPackageController::class, 'store'])->name('trainer-packages.store');
        Route::put('trainer-packages/{trainerPackage}', [TrainerPackageController::class, 'update'])->name('trainer-packages.update');
        Route::delete('trainer-packages/{trainerPackage}', [TrainerPackageController::class, 'destroy'])->name('trainer-packages.destroy');
        Route::post('trainer-packages/purchase', [TrainerPackageController::class, 'purchase'])->name('trainer-packages.purchase');
        Route::post('trainer-packages/{memberTrainerPackage}/use-session', [TrainerPackageController::class, 'useSession'])->name('trainer-packages.use-session');


    });
});

require __DIR__.'/settings.php';
