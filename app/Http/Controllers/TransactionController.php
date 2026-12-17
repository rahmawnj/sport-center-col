<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingTimeSlot;
use App\Models\ClassSchedule;
use App\Models\MemberTrainerPackage;
use App\Models\MemberProfile;
use App\Models\Role;
use App\Models\Device;
use App\Models\Sport;
use App\Models\FacilityUsageSession;
use App\Models\Package;
use App\Models\PackagePricingRule;
use App\Models\SessionParticipant;
use App\Models\Transaction;
use App\Models\TrainerPackage;
use App\Models\Trainer;
use App\Models\User;
use App\Models\UserMembership;
use App\Services\MqttDevicePublisher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TransactionController extends Controller
{
    public function index(Request $request): Response
    {
        $defaultFrom = now()->subDays(6)->toDateString();
        $defaultTo = today()->toDateString();
        $search = trim((string) $request->input('search', ''));
        $status = $request->input('status', 'all');
        $type = $request->input('type', 'all');
        $typeOptions = ['booking', 'walk_in', 'class', 'membership', 'trainer_package'];
        $type = in_array($type, $typeOptions, true) ? $type : 'all';
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $from = $filters['from'] ?? $defaultFrom;
        $to = $filters['to'] ?? $defaultTo;

        $statusMap = ['paid' => 'fully_paid', 'pending' => 'unpaid', 'partial' => 'dp_paid'];
        $dbStatus = $statusMap[$status] ?? null;

        $filteredTransactions = Transaction::query()
            ->when($search !== '', fn ($query) => $query->where('guest_name', 'like', "%{$search}%"))
            ->when($dbStatus, fn ($query) => $query->where('payment_status', $dbStatus))
            ->when($type !== 'all', fn ($query) => $query->where('transactionable_type', $type))
            ->when($from, fn ($query) => $query->whereDate('created_at', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('created_at', '<=', $to));

        $statsQuery = clone $filteredTransactions;
        $transactions = (clone $filteredTransactions)
            ->with(['inputBy:id,name', 'handledBy:id,name'])
            ->latest()
            ->paginate(10)
            ->withQueryString()
            ->through(fn (Transaction $transaction) => [
                'id' => $transaction->id,
                'transactionable_type' => $transaction->transactionable_type,
                'invoice_number' => $transaction->invoice_number,
                'receipt_url' => match ($transaction->transactionable_type) {
                    'booking' => $transaction->invoice_number
                        ? route('receipt', ['invoice' => $transaction->invoice_number])
                        : null,
                    'walk_in' => route('receipt', ['invoice' => $transaction->invoice_number]),
                    'class' => route('receipt', ['invoice' => $transaction->invoice_number]),
                    default => null,
                },
                'customer_name' => $transaction->customer_name,
                'reference' => $this->reference($transaction),
                'amount' => (float) $transaction->amount,
                'payment_method' => $transaction->payment_method,
                'payment_status' => $this->normalizeStatus($transaction->payment_status),
                'booking_source' => $transaction->booking_source,
                'booking_source_label' => $transaction->booking_source === 'cashier' ? 'Cashier' : 'Website',
                'is_free' => (bool) $transaction->is_free,
                'free_reason' => $transaction->free_reason,
                'input_by_label' => $transaction->inputBy?->name ?? ($transaction->input_by_automatic ? 'Otomatis (System)' : 'Akun dihapus'),
                'handled_by_label' => $transaction->handledBy?->name ?? ($transaction->handled_by_automatic ? 'Otomatis (System)' : 'Akun dihapus'),
                'type' => $transaction->transactionable_type,
                'type_label' => $this->transactionTypeLabel($transaction->transactionable_type),
                'item_summary' => $this->transactionItemSummary($transaction),
                'access_count' => $this->transactionAccessCount($transaction),
                'created_at' => $transaction->created_at?->toISOString(),
            ]);

        return Inertia::render('admin/transactions/Index', [
            'transactions' => $transactions,
            'filters' => ['search' => $search, 'status' => $status, 'type' => $type, 'from' => $from, 'to' => $to],
            'stats' => [
                'income' => (float) (clone $statsQuery)->where('payment_status', 'fully_paid')->sum('total_amount'),
                'total' => (clone $statsQuery)->count(),
                'paid' => (clone $statsQuery)->where('payment_status', 'fully_paid')->count(),
                'pending' => (clone $statsQuery)->where('payment_status', 'unpaid')->count(),
            ],
        ]);
    }

    public function export(Request $request)
    {
        $defaultFrom = now()->subDays(6)->toDateString();
        $defaultTo = today()->toDateString();
        $search = trim((string) $request->input('search', ''));
        $status = $request->input('status', 'all');
        $type = $request->input('type', 'all');
        $typeOptions = ['booking', 'walk_in', 'class', 'membership', 'trainer_package'];
        $type = in_array($type, $typeOptions, true) ? $type : 'all';
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $statusMap = ['paid' => 'fully_paid', 'pending' => 'unpaid', 'partial' => 'dp_paid'];
        $dbStatus = $statusMap[$status] ?? null;

        $from = $filters['from'] ?? $defaultFrom;
        $to = $filters['to'] ?? $defaultTo;

        $transactions = Transaction::query()
            ->with(['inputBy:id,name', 'handledBy:id,name'])
            ->when($search !== '', fn ($query) => $query->where('guest_name', 'like', "%{$search}%"))
            ->when($dbStatus, fn ($query) => $query->where('payment_status', $dbStatus))
            ->when($type !== 'all', fn ($query) => $query->where('transactionable_type', $type))
            ->whereDate('created_at', '>=', $from)
            ->whereDate('created_at', '<=', $to)
            ->latest()
            ->limit(10000)
            ->get();

        $period = $from && $to
            ? Carbon::parse($from)->format('d/m/Y').' - '.Carbon::parse($to)->format('d/m/Y')
            : ($from
                ? 'Mulai '.Carbon::parse($from)->format('d/m/Y')
                : ($to ? 'Sampai '.Carbon::parse($to)->format('d/m/Y') : 'Seluruh periode'));
        $headers = ['No.', 'Waktu', 'Invoice', 'Pelanggan', 'Sumber', 'Input By', 'Handled By', 'Jenis', 'Detail Pesanan', 'Referensi', 'Metode Pembayaran', 'Status', 'Jumlah (Rp)'];

        $rows = [];
        foreach ($transactions as $index => $transaction) {
            $statusLabel = match ($this->normalizeStatus($transaction->payment_status)) {
                'paid' => 'Lunas', 'pending' => 'Pending', 'partial' => 'DP / Sebagian',
                'failed' => 'Gagal', 'refunded' => 'Refund', default => $transaction->payment_status,
            };
            $methodLabel = match ($transaction->payment_method) {
                'cash' => 'Tunai', 'bank_transfer' => 'Transfer', 'qris' => 'QRIS', default => $transaction->payment_method ?? '—',
            };

            $rows[] = [
                $index + 1,
                $transaction->created_at?->format('d/m/Y H:i:s') ?? '—',
                $transaction->invoice_number ?? '—',
                $transaction->customer_name ?? 'Umum',
                $transaction->booking_source === 'cashier' ? 'Kasir' : 'Website',
                $transaction->inputBy?->name ?? ($transaction->input_by_automatic ? 'Otomatis (Sistem)' : 'Akun dihapus'),
                $transaction->handledBy?->name ?? ($transaction->handled_by_automatic ? 'Otomatis (Sistem)' : 'Akun dihapus'),
                $this->transactionTypeLabel($transaction->transactionable_type),
                $this->transactionItemSummary($transaction),
                $this->reference($transaction),
                $methodLabel,
                $statusLabel,
                (float) $transaction->amount,
            ];
        }

        $filename = 'laporan-transaksi-'.now()->format('Ymd-His').'.xlsx';

        if (! class_exists(\ZipArchive::class)) {
            return response()->streamDownload(function () use ($headers, $rows, $period) {
                $output = fopen('php://output', 'w');
                fwrite($output, "\xEF\xBB\xBF");
                fputcsv($output, ['LAPORAN TRANSAKSI SPORT CENTER']);
                fputcsv($output, ['Periode: '.$period]);
                fputcsv($output, ['Diekspor pada: '.now()->format('d/m/Y H:i:s')]);
                fputcsv($output, []);
                fputcsv($output, $headers);
                foreach ($rows as $row) {
                    fputcsv($output, $row);
                }
                fclose($output);
            }, str_replace('.xlsx', '.csv', $filename), ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $tempPath = tempnam(sys_get_temp_dir(), 'sport-center-report-');
        $zip = new \ZipArchive();
        if ($zip->open($tempPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            @unlink($tempPath);
            abort(500, 'File laporan tidak dapat dibuat.');
        }

        $xml = fn (string $value) => htmlspecialchars($value, ENT_XML1 | ENT_COMPAT, 'UTF-8');
        $columnName = function (int $number): string {
            $name = '';
            while ($number > 0) {
                $number--;
                $name = chr(65 + ($number % 26)).$name;
                $number = intdiv($number, 26);
            }
            return $name;
        };
        $cell = function (string $reference, mixed $value, int $style = 5) use ($xml): string {
            if (is_int($value) || is_float($value)) {
                return '<c r="'.$reference.'" s="'.$style.'"><v>'.$value.'</v></c>';
            }

            return '<c r="'.$reference.'" s="'.$style.'" t="inlineStr"><is><t xml:space="preserve">'.$xml((string) $value).'</t></is></c>';
        };

        $sheetRows = [];
        $sheetRows[] = '<row r="1" ht="30" customHeight="1">'.$cell('A1', 'LAPORAN TRANSAKSI SPORT CENTER', 1).'</row>';
        $sheetRows[] = '<row r="2" ht="23" customHeight="1">'.$cell('A2', 'Periode transaksi: '.$period, 2).'</row>';
        $sheetRows[] = '<row r="3" ht="20" customHeight="1">'.$cell('A3', 'Diekspor pada: '.now()->format('d/m/Y H:i:s').' | Total data: '.number_format(count($rows), 0, ',', '.'), 3).'</row>';
        $headerCells = '';
        foreach ($headers as $index => $header) {
            $headerCells .= $cell($columnName($index + 1).'4', $header, 4);
        }
        $sheetRows[] = '<row r="4" ht="26" customHeight="1">'.$headerCells.'</row>';

        foreach ($rows as $rowIndex => $row) {
            $excelRow = $rowIndex + 5;
            $cells = '';
            foreach ($row as $columnIndex => $value) {
                $style = $columnIndex === 12 ? 6 : 5;
                $cells .= $cell($columnName($columnIndex + 1).$excelRow, $value, $style);
            }
            $sheetRows[] = '<row r="'.$excelRow.'">'.$cells.'</row>';
        }

        $lastRow = max(4, count($rows) + 4);
        $widths = [7, 20, 18, 24, 14, 24, 24, 18, 48, 20, 22, 16, 20];
        $cols = '';
        foreach ($widths as $index => $width) {
            $number = $index + 1;
            $cols .= '<col min="'.$number.'" max="'.$number.'" width="'.$width.'" customWidth="1"/>';
        }

        $worksheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<dimension ref="A1:M'.$lastRow.'"/>'
            .'<sheetViews><sheetView showGridLines="0" workbookViewId="0"><pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A5" sqref="A5"/></sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="18"/>'
            .'<cols>'.$cols.'</cols><sheetData>'.implode('', $sheetRows).'</sheetData>'
            .'<autoFilter ref="A4:M'.$lastRow.'"/>'
            .'<mergeCells count="3"><mergeCell ref="A1:M1"/><mergeCell ref="A2:M2"/><mergeCell ref="A3:M3"/></mergeCells>'
            .'<pageMargins left="0.25" right="0.25" top="0.5" bottom="0.5" header="0.2" footer="0.2"/>'
            .'</worksheet>';

        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="1"><numFmt numFmtId="164" formatCode="&quot;Rp&quot; #,##0;[Red]-&quot;Rp&quot; #,##0"/></numFmts>'
            .'<fonts count="4"><font><sz val="10"/><color rgb="FF000000"/><name val="Aptos"/></font><font><b/><color rgb="FF000000"/><sz val="15"/><name val="Aptos Display"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="10"/><name val="Aptos"/></font><font><b/><color rgb="FF000000"/><sz val="10"/><name val="Aptos"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF166534"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="2"><border/><border><left style="thin"><color rgb="FFE2E8F0"/></left><right style="thin"><color rgb="FFE2E8F0"/></right><top style="thin"><color rgb="FFE2E8F0"/></top><bottom style="thin"><color rgb="FFE2E8F0"/></bottom></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="7"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="2" fillId="2" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf><xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf><xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1"/></cellXfs>'
            .'</styleSheet>';

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Laporan Transaksi" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', $styles);
        $zip->addFromString('xl/worksheets/sheet1.xml', $worksheet);
        if (! $zip->close() || ! is_file($tempPath) || filesize($tempPath) < 500) {
            @unlink($tempPath);
            abort(500, 'File Excel gagal dibuat. Periksa ekstensi ZIP PHP dan izin folder temporary.');
        }

        return response()->download($tempPath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    private function transactionAccessCount(Transaction $transaction): ?int
    {
        return match ($transaction->transactionable_type) {
            'booking' => (function () use ($transaction) {
                $bookingId = preg_match('/^BK-(\\d+)$/', (string) $transaction->invoice_number, $matches)
                    ? (int) $matches[1]
                    : null;

                return $bookingId
                    ? (int) (Booking::query()->whereKey($bookingId)->value('access_count') ?? 0)
                    : 0;
            })(),
            'walk_in' => (int) (FacilityUsageSession::query()
                ->where('transaction_id', $transaction->id)
                ->value('access_count') ?? 0),
            'class' => (int) (SessionParticipant::query()
                ->where('transaction_id', $transaction->id)
                ->value('access_count') ?? 0),
            'membership' => (int) (UserMembership::query()
                ->where('transaction_id', $transaction->id)
                ->value('access_count') ?? 0),
            default => null,
        };
    }

    private function transactionTypeLabel(?string $type): string
    {
        return match ($type) {
            'membership' => 'Membership',
            'trainer_package' => 'Paket Trainer',
            'booking' => 'Booking Tipe Unit',
            'class' => 'Kelas',
            'entry' => 'Tiket Masuk',
            'walk_in' => 'Walk-in',
            default => ucfirst(str_replace('_', ' ', (string) $type)),
        };
    }

    private function transactionItemSummary(Transaction $transaction): string
    {
        if ($transaction->transactionable_type === 'membership') {
            $membership = UserMembership::query()->with('package.sport')->where('transaction_id', $transaction->id)->first();
            $trainer = MemberTrainerPackage::query()->with(['trainerPackage', 'trainer'])->where('transaction_id', $transaction->id)->first();
            $parts = array_filter([
                $membership?->package?->name,
                $membership?->package?->sport?->name,
                $trainer ? 'Coach: '.($trainer->trainer?->name ?? 'Belum ditentukan').' · '.($trainer->trainerPackage?->name ?? 'Paket trainer') : null,
            ]);

            return implode(' · ', $parts) ?: 'Detail membership belum tersedia';
        }

        if ($transaction->transactionable_type === 'trainer_package') {
            $purchase = MemberTrainerPackage::query()->with(['trainerPackage', 'sport', 'trainer'])->where('transaction_id', $transaction->id)->first();

            return implode(' · ', array_filter([
                $purchase?->trainerPackage?->name,
                $purchase?->sport?->name,
                $purchase?->trainer?->name ? 'Coach: '.$purchase->trainer->name : null,
            ])) ?: 'Detail paket trainer belum tersedia';
        }

        if ($transaction->transactionable_type === 'booking') {
            $bookingId = preg_match('/^BK-(\\d+)$/', (string) $transaction->invoice_number, $matches) ? (int) $matches[1] : null;
            $booking = $bookingId ? Booking::query()->with(['court.sport', 'trainerAddon.trainer'])->find($bookingId) : null;

            return implode(' · ', array_filter([
                $booking?->court?->sport?->name,
                $booking?->court?->name,
                $booking?->date?->format('d/m/Y'),
                $booking?->trainerAddon?->trainer?->name ? 'Coach: '.$booking->trainerAddon->trainer->name : null,
            ])) ?: 'Detail booking belum tersedia';
        }

        if ($transaction->transactionable_type === 'walk_in') {
            $session = FacilityUsageSession::query()->with(['sport:id,name', 'court:id,name'])->where('transaction_id', $transaction->id)->first();

            return implode(' · ', array_filter([
                $session?->sport?->name,
                $session?->court?->name,
                $session?->start_time?->format('d/m/Y H:i'),
                $session?->end_time?->format('H:i'),
            ])) ?: 'Detail Walk-in belum tersedia';
        }

        if ($transaction->transactionable_type === 'class') {
            $participant = SessionParticipant::query()->with(['schedule.sportClass.sport', 'schedule.trainer'])->where('transaction_id', $transaction->id)->first();

            return implode(' · ', array_filter([
                $participant?->schedule?->sportClass?->name,
                $participant?->schedule?->sportClass?->sport?->name,
                $participant?->schedule?->trainer?->name ? 'Coach: '.$participant->schedule->trainer->name : null,
                $participant?->session_date?->format('d/m/Y'),
            ])) ?: 'Detail kelas belum tersedia';
        }

        return '—';
    }

    /**
     * Return the transaction reference displayed in transaction lists and details.
     */
    private function reference(Transaction $transaction): string
    {
        return $transaction->booking_code
            ?: 'TRX-'.str_pad((string) $transaction->id, 6, '0', STR_PAD_LEFT);
    }

    private function normalizeStatus(?string $status): string
    {
        return match ($status) {
            'fully_paid' => 'paid',
            'dp_paid' => 'partial',
            'unpaid' => 'pending',
            default => (string) $status,
        };
    }

    public function create(): Response
    {
        $todayDay = strtolower(now()->englishDayOfWeek);

        $sports = Sport::query()
            ->where('status', 'active')
            ->with([
                'units',
                'packages' => fn ($query) => $query
                    ->orderBy('name')
                    ->with([
                        'pricingRules' => fn ($rules) => $rules->orderByDesc('priority'),
                    ]),
                'walkInPricingRules' => fn ($query) => $query
                    ->where('day_of_week', $todayDay)
                    ->where('is_active', true)
                    ->whereIn('pricing_type', ['regular', 'promo'])
                    ->orderBy('start_time'),
            ])
            ->orderBy('name')
            ->get()
            ->map(fn (Sport $sport) => [
                'id' => $sport->id,
                'name' => $sport->name,
                'icon' => $sport->icon,
                'unit_type' => $sport->unit_type,
                'booking_mode' => $sport->booking_mode ?? 'exclusive',
                'has_booking' => (bool) $sport->has_booking,
                'turnaround_minutes' => max(1, (int) $sport->turnaround_minutes),
                'has_session' => (bool) $sport->has_session,
                'has_membership' => (bool) $sport->has_membership,
                'has_walk_in' => (bool) $sport->has_walk_in,
                'units' => $sport->units->where('status', 'available')->map(fn ($unit) => [
                    'id' => (int) $unit->id,
                    'name' => $unit->name,
                    'image' => $unit->image ? asset('storage/'.$unit->image) : null,
                    'amenities' => $unit->amenities ?? [],
                    'capacity' => $unit->capacity !== null ? (int) $unit->capacity : null,
                    'price_adjustment' => (float) $unit->price_adjustment,
                ])->values(),
                'walk_in_pricing_rules' => $sport->walkInPricingRules->map(fn ($rule) => [
                    'id' => $rule->id,
                    'day_of_week' => $rule->day_of_week,
                    'start_time' => substr((string) $rule->start_time, 0, 5),
                    'end_time' => substr((string) $rule->end_time, 0, 5),
                    'pricing_type' => $rule->pricing_type,
                    'price' => (float) $rule->price,
                    'min_duration_minutes' => (int) ($rule->min_duration_minutes ?? 30),
                ])->values(),
                'packages' => $sport->packages
                    ->filter(fn (Package $package) => match ($package->type) {
                        'membership' => (bool) $sport->has_membership,
                        'entry' => (bool) $sport->has_session,
                        default => false,
                    })
                    ->map(fn (Package $package) => [
                    'id' => $package->id,
                    'name' => $package->name,
                    'type' => $package->type,
                    'duration_minutes' => $package->duration_minutes,
                    'duration_days' => $package->duration_days,
                    'price' => $package->type === 'membership' ? (float) $package->price : null,
                    'pricing_rules' => ($package->type === 'membership' ? collect() : $package->pricingRules)->map(fn ($rule) => [
                        'id' => $rule->id,
                        'label' => $this->ruleLabel($rule),
                        'price' => (float) $rule->price,
                    ])->values(),
                ])->values(),
            ]);

        $trainerPackages = TrainerPackage::query()
            ->where('is_active', true)
            ->whereHas('sport', fn ($query) => $query->where('status', 'active')->where('has_membership', true))
            ->orderBy('name')
            ->get(['id', 'sport_id', 'name', 'price', 'total_sessions', 'duration_days'])
            ->map(fn (TrainerPackage $package) => [
                'id' => $package->id,
                'sport_id' => (int) $package->sport_id,
                'name' => $package->name,
                'price' => (float) $package->price,
                'total_sessions' => (int) $package->total_sessions,
                'duration_days' => (int) $package->duration_days,
            ]);

        $trainers = Trainer::query()
            ->whereHas('sports', fn ($query) => $query->where('sports.status', 'active')->where('sports.has_membership', true))
            ->with(['sports:id'])
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Trainer $trainer) => [
                'id' => $trainer->id,
                'name' => $trainer->name,
                'sport_ids' => $trainer->sports->pluck('id')->map(fn ($id) => (int) $id)->values(),
            ]);

        $members = User::query()
            ->whereHas('memberProfile')
            ->with('memberProfile:id,user_id,phone')
            ->orderBy('name')
            ->get(['id', 'name', 'email'])
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->memberProfile?->phone,
            ]);

        $classRegistrationCounts = SessionParticipant::query()
            ->select('class_schedule_id', 'session_date', DB::raw('COUNT(*) as registered_count'))
            ->whereIn('status', ['pending', 'confirmed'])
            ->groupBy('class_schedule_id', 'session_date')
            ->get()
            ->groupBy('class_schedule_id')
            ->map(fn ($rows) => $rows->mapWithKeys(fn ($row) => [
                Carbon::parse($row->session_date)->toDateString() => (int) $row->registered_count,
            ]));

        $classSchedules = ClassSchedule::query()
            ->with(['sportClass.sport', 'trainer'])
            ->where('is_active', true)
            ->whereHas('sportClass', fn ($query) => $query
                ->where('is_active', true)
                ->whereHas('sport', fn ($sport) => $sport
                    ->where('status', 'active')
                    ->where('has_session', true)))
            ->withCount(['participants as registered_count' => fn ($query) => $query
                ->whereIn('status', ['pending', 'confirmed'])])
            ->orderBy('day')
            ->orderBy('start_time')
            ->get()
            ->map(fn (ClassSchedule $schedule) => [
                'id' => $schedule->id,
                'class_id' => (int) $schedule->class_id,
                'class_name' => $schedule->sportClass?->name ?? 'Kelas',
                'sport_id' => (int) ($schedule->sportClass?->sport_id ?? 0),
                'day' => $schedule->day,
                'start_time' => substr((string) $schedule->start_time, 0, 5),
                'end_time' => substr((string) $schedule->end_time, 0, 5),
                'trainer' => $schedule->trainer?->name,
                'capacity' => (int) ($schedule->capacity ?? $schedule->sportClass?->default_capacity ?? 1),
                'registered_count' => (int) $schedule->registered_count,
                'registered_by_date' => $classRegistrationCounts->get($schedule->id, collect())->all(),
                'price' => (float) $schedule->price,
            ])->values();

        return Inertia::render('admin/transactions/Create', [
            'sports' => $sports,
            'members' => $members,
            'trainerPackages' => $trainerPackages,
            'trainers' => $trainers,
            'classSchedules' => $classSchedules,
        ]);
    }

    public function edit(Transaction $transaction): Response
    {
        $item = [
            'type' => $transaction->transactionable_type,
            'title' => $this->transactionTypeLabel($transaction->transactionable_type),
            'fields' => [],
            'options' => [],
        ];

        if ($transaction->transactionable_type === 'membership') {
            $membership = UserMembership::query()->with('package.sport')->where('transaction_id', $transaction->id)->first();
            $trainerPurchase = MemberTrainerPackage::query()->with(['trainerPackage', 'sport', 'trainer'])->where('transaction_id', $transaction->id)->first();

            if ($membership) {
                $accessTracking[] = [
                    'label' => 'Membership',
                    'access_count' => (int) ($membership->access_count ?? 0),
                    'last_accessed_at' => $membership->last_accessed_at?->toISOString(),
                    'last_device_name' => $membership->lastAccessDevice?->name,
                    'last_device_code' => $membership->lastAccessDevice?->device_code,
                    'device_dispatched_at' => null,
                ];
                $sportId = (int) ($membership->package?->sport_id ?? 0);
                $item['fields'] = [
                    'package_id' => $membership->package_id,
                    'package_name' => $membership->package?->name,
                    'sport_name' => $membership->package?->sport?->name,
                    'start_date' => $membership->start_date?->toDateString(),
                    'end_date' => $membership->end_date?->toDateString(),
                    'trainer_package_id' => $trainerPurchase?->trainer_package_id,
                    'trainer_name' => $trainerPurchase?->trainer?->name,
                    'trainer_package_name' => $trainerPurchase?->trainerPackage?->name,
                ];
                $item['options']['packages'] = Package::query()
                    ->where('type', 'membership')
                    ->where('sport_id', $sportId)
                    ->orderBy('name')
                    ->get(['id', 'name', 'price', 'duration_days'])
                    ->map(fn (Package $package) => [
                        'id' => $package->id, 'name' => $package->name,
                        'price' => (float) $package->price, 'duration_days' => (int) $package->duration_days,
                    ])->values();
                $item['options']['trainer_packages'] = TrainerPackage::query()
                    ->where('sport_id', $sportId)->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $trainerPurchase?->trainer_package_id))
                    ->orderBy('name')->get(['id', 'name', 'price', 'total_sessions', 'duration_days'])
                    ->map(fn (TrainerPackage $package) => [
                        'id' => $package->id, 'name' => $package->name,
                        'price' => (float) $package->price, 'total_sessions' => (int) $package->total_sessions,
                    ])->values();
            }
        } elseif ($transaction->transactionable_type === 'trainer_package') {
            $purchase = MemberTrainerPackage::query()->with(['trainerPackage.sport', 'sport', 'trainer'])->where('transaction_id', $transaction->id)->first();
            if ($purchase) {
                $sportId = (int) ($purchase->sport_id ?: $purchase->trainerPackage?->sport_id);
                $item['fields'] = [
                    'trainer_package_id' => $purchase->trainer_package_id,
                    'package_name' => $purchase->trainerPackage?->name,
                    'sport_name' => $purchase->sport?->name ?? $purchase->trainerPackage?->sport?->name,
                    'trainer_name' => $purchase->trainer?->name,
                    'total_sessions' => (int) $purchase->total_sessions,
                    'used_sessions' => (int) $purchase->used_sessions,
                    'start_date' => $purchase->start_date?->toDateString(),
                    'end_date' => $purchase->expires_at?->toDateString(),
                ];
                $item['options']['trainer_packages'] = TrainerPackage::query()
                    ->where('sport_id', $sportId)->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $purchase->trainer_package_id))
                    ->orderBy('name')->get(['id', 'name', 'price', 'total_sessions'])
                    ->map(fn (TrainerPackage $package) => [
                        'id' => $package->id, 'name' => $package->name,
                        'price' => (float) $package->price, 'total_sessions' => (int) $package->total_sessions,
                    ])->values();
            }
        } elseif ($transaction->transactionable_type === 'booking') {
            $bookingId = preg_match('/^BK-(\d+)$/', (string) $transaction->invoice_number, $matches) ? (int) $matches[1] : null;
            $booking = $bookingId ? Booking::query()->with(['court.sport', 'trainerAddon.trainer'])->find($bookingId) : null;
            if ($booking) {
                $sport = $booking->court?->sport;
                $item['fields'] = [
                    'sport_name' => $sport?->name,
                    'unit_id' => $booking->unit_id,
                    'unit_name' => $booking->court?->name,
                    'date' => $booking->date?->toDateString(),
                    'start_time' => substr((string) $booking->start_time, 0, 5),
                    'end_time' => substr((string) $booking->end_time, 0, 5),
                    'trainer_name' => $booking->trainerAddon?->trainer?->name,
                ];
                $item['options']['units'] = $sport
                    ? $sport->units()->where(fn ($query) => $query->where('status', 'available')->orWhere('id', $booking->unit_id))->orderBy('name')->get(['id', 'name'])
                    : collect();
            }
        } elseif ($transaction->transactionable_type === 'class') {
            $participants = SessionParticipant::query()->with(['schedule.sportClass.sport', 'schedule.trainer'])
                ->where('transaction_id', $transaction->id)->get();
            $participant = $participants->first();
            $schedule = $participant?->schedule;
            if ($schedule) {
                $item['fields'] = [
                    'class_name' => $schedule->sportClass?->name,
                    'sport_name' => $schedule->sportClass?->sport?->name,
                    'class_schedule_id' => $schedule->id,
                    'schedule_label' => substr((string) $schedule->start_time, 0, 5).' - '.substr((string) $schedule->end_time, 0, 5),
                    'session_date' => $participant->session_date?->toDateString(),
                    'participants' => $participants->map(fn (SessionParticipant $p) => $p->guest_name ?: 'Umum')->values(),
                ];
                $item['options']['schedules'] = ClassSchedule::query()
                    ->with('sportClass.sport')->where('class_id', $schedule->class_id)
                    ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $schedule->id))
                    ->orderBy('day')->orderBy('start_time')->get()
                    ->map(fn (ClassSchedule $option) => [
                        'id' => $option->id,
                        'label' => ($option->sportClass?->name ?? 'Kelas').' · '.ucfirst($option->day).' · '.substr((string) $option->start_time, 0, 5).'-'.substr((string) $option->end_time, 0, 5),
                        'price' => (float) $option->price,
                    ])->values();
            }
        }

        return Inertia::render('admin/transactions/Edit', [
            'transaction' => [
                'id' => $transaction->id,
                'invoice_number' => $transaction->invoice_number,
                'customer_name' => $transaction->customer_name,
                'amount' => (float) $transaction->amount,
                'paid_amount' => (float) ($transaction->paid_amount ?? 0),
                'payment_method' => $transaction->payment_method,
                'payment_review_status' => $transaction->payment_review_status ?? 'pending',
                'payment_status' => $this->normalizeStatus($transaction->payment_status),
                'qris_url' => $transaction->qris_url,
                'qris_expiry_at' => $transaction->qris_expiry_at?->toISOString(),
                'reference' => $this->reference($transaction),
            ],
            'item' => $item,
        ]);
    }

    public function update(Request $request, Transaction $transaction): RedirectResponse
    {
        $data = $request->validate([
            'customer_name' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0'],
            'paid_amount' => ['required', 'numeric', 'min:0', 'lte:amount'],
            'payment_method' => ['required', Rule::in(['cash', 'bank_transfer', 'qris'])],
            'payment_review_status' => ['required', Rule::in(['pending', 'accepted', 'rejected'])],
            'item_package_id' => ['nullable', 'integer'],
            'item_trainer_package_id' => ['nullable', 'integer'],
            'item_unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'item_date' => ['nullable', 'date', 'after_or_equal:today'],
            'item_start_time' => ['nullable', 'date_format:H:i'],
            'item_end_time' => ['nullable', 'date_format:H:i', 'after:item_start_time'],
            'item_class_schedule_id' => ['nullable', 'integer', 'exists:class_schedules,id'],
            'item_session_date' => ['nullable', 'date', 'after_or_equal:today'],
        ]);

        $mqttDispatch = DB::transaction(function () use ($transaction, $data): ?array {
            $locked = Transaction::query()->lockForUpdate()->findOrFail($transaction->id);
            $wasFullyPaid = $locked->payment_status === 'fully_paid';

            // Update the purchased item and recalculate its authoritative price.
            if ($locked->transactionable_type === 'membership' && ! empty($data['item_package_id'])) {
                $membership = UserMembership::query()->where('transaction_id', $locked->id)->lockForUpdate()->firstOrFail();
                $package = Package::query()->where('type', 'membership')->where('sport_id', $membership->package?->sport_id)
                    ->findOrFail($data['item_package_id']);
                $membership->package_id = $package->id;
                if ($membership->start_date) {
                    $membership->end_date = Carbon::parse($membership->start_date)->addDays(max(1, (int) $package->duration_days) - 1)->toDateString();
                }
                $membership->save();
                $data['amount'] = (float) $package->price;

                $trainerPurchase = MemberTrainerPackage::query()->where('transaction_id', $locked->id)->lockForUpdate()->first();
                if ($trainerPurchase && ! empty($data['item_trainer_package_id'])) {
                    $trainerPackage = TrainerPackage::query()->where('sport_id', $package->sport_id)->findOrFail($data['item_trainer_package_id']);
                    if ((int) $trainerPurchase->used_sessions > 0 && (int) $trainerPurchase->trainer_package_id !== (int) $trainerPackage->id) {
                        throw ValidationException::withMessages(['item_trainer_package_id' => 'Paket trainer tidak dapat diganti karena sesi sudah pernah digunakan.']);
                    }
                    $trainerPurchase->update([
                        'trainer_package_id' => $trainerPackage->id,
                        'total_sessions' => $trainerPackage->total_sessions,
                        'sport_id' => $package->sport_id,
                        'expires_at' => $trainerPurchase->start_date
                            ? Carbon::parse($trainerPurchase->start_date)->addDays(max(1, (int) $trainerPackage->duration_days) - 1)->toDateString()
                            : $trainerPurchase->expires_at,
                    ]);
                    $data['amount'] += (float) $trainerPackage->price;
                }
            } elseif ($locked->transactionable_type === 'trainer_package' && ! empty($data['item_trainer_package_id'])) {
                $purchase = MemberTrainerPackage::query()->where('transaction_id', $locked->id)->lockForUpdate()->firstOrFail();
                $sportId = $purchase->sport_id ?: $purchase->trainerPackage?->sport_id;
                $trainerPackage = TrainerPackage::query()->where('sport_id', $sportId)->findOrFail($data['item_trainer_package_id']);
                if ((int) $purchase->used_sessions > 0 && (int) $purchase->trainer_package_id !== (int) $trainerPackage->id) {
                    throw ValidationException::withMessages(['item_trainer_package_id' => 'Paket tidak dapat diganti karena sesi sudah digunakan.']);
                }
                $purchase->update([
                    'trainer_package_id' => $trainerPackage->id,
                    'total_sessions' => $trainerPackage->total_sessions,
                    'expires_at' => $purchase->start_date
                        ? Carbon::parse($purchase->start_date)->addDays(max(1, (int) $trainerPackage->duration_days) - 1)->toDateString()
                        : $purchase->expires_at,
                ]);
                $data['amount'] = (float) $trainerPackage->price;
            } elseif ($locked->transactionable_type === 'booking' && ! empty($data['item_unit_id'])) {
                $bookingId = preg_match('/^BK-(\d+)$/', (string) $locked->invoice_number, $matches) ? (int) $matches[1] : null;
                $booking = $bookingId ? Booking::query()->with('court.sport')->lockForUpdate()->findOrFail($bookingId) : null;
                if ($booking) {
                    $court = \App\Models\Unit::query()->where('sport_id', $booking->court?->sport_id)
                        ->where('status', 'available')->findOrFail($data['item_unit_id']);
                    $date = Carbon::parse($data['item_date'] ?? $booking->date)->startOfDay();
                    $start = $this->toMinutes($data['item_start_time'] ?? substr((string) $booking->start_time, 0, 5));
                    $end = $this->toMinutes($data['item_end_time'] ?? substr((string) $booking->end_time, 0, 5));
                    $sport = $booking->court->sport;
                    $turnaround = max(1, (int) $sport->turnaround_minutes);
                    $step = 60 + $turnaround;
                    if ($end <= $start || (($end - $start + $turnaround) % $step) !== 0) {
                        throw ValidationException::withMessages(['item_end_time' => 'Rentang booking harus terdiri dari slot 1 jam sesuai jeda fasilitas.']);
                    }
                    if ($date->isToday() && $start < (now()->hour * 60 + now()->minute)) {
                        throw ValidationException::withMessages(['item_start_time' => 'Jam booking sudah lewat.']);
                    }
                    $windows = BookingTimeSlot::query()->where('sport_id', $sport->id)
                        ->where('day', strtolower($date->englishDayOfWeek))->where('is_active', true)->get();
                    $slotCount = intdiv(($end - $start + $turnaround), $step);
                    $slotPrices = [];
                    for ($i = 0; $i < $slotCount; $i++) {
                        $slotStart = $start + ($i * $step);
                        $slotEnd = $slotStart + 60;
                        $window = $windows->first(fn (BookingTimeSlot $w) =>
                            $slotStart >= $this->toMinutes((string) $w->start_time)
                            && $slotEnd <= $this->toMinutes((string) $w->end_time)
                            && (($slotStart - $this->toMinutes((string) $w->start_time)) % $step) === 0
                        );
                        if (! $window) {
                            throw ValidationException::withMessages(['item_start_time' => 'Jam tidak sesuai master slot booking pada tanggal tersebut.']);
                        }
                        $slotPrices[] = (float) $window->price;
                    }
                    $conflict = Booking::query()->where('unit_id', $court->id)->whereDate('date', $date->toDateString())
                        ->where('id', '!=', $booking->id)->whereNotIn('status', ['cancelled'])->lockForUpdate()->get()
                        ->contains(fn (Booking $other) => $this->windowsOverlap(
                            $start, $end, $this->toMinutes((string) $other->start_time),
                            $this->toMinutes((string) $other->end_time), $turnaround
                        ));
                    if ($conflict) {
                        throw ValidationException::withMessages(['item_unit_id' => 'Unit sudah terisi pada rentang waktu tersebut.']);
                    }
                    $booking->update([
                        'unit_id' => $court->id,
                        'device_id' => Device::forUnit($court->id)?->id,
                        'date' => $date->toDateString(),
                        'start_time' => $this->toTime($start),
                        'end_time' => $this->toTime($end),
                    ]);
                    $data['amount'] = array_sum($slotPrices) + (float) $court->price_adjustment + (float) ($booking->trainerAddon?->price ?? 0);
                }
            } elseif ($locked->transactionable_type === 'class' && ! empty($data['item_class_schedule_id'])) {
                $participants = SessionParticipant::query()->where('transaction_id', $locked->id)->lockForUpdate()->get();
                $first = $participants->first();
                if ($first) {
                    $schedule = ClassSchedule::query()->with('sportClass')->where('class_id', $first->schedule?->class_id)
                        ->findOrFail($data['item_class_schedule_id']);
                    $date = Carbon::parse($data['item_session_date'] ?? $first->session_date)->startOfDay();
                    if (strtolower($date->englishDayOfWeek) !== strtolower((string) $schedule->day)
                        || ($date->isToday() && $schedule->start_time <= now()->format('H:i:s'))) {
                        throw ValidationException::withMessages(['item_session_date' => 'Tanggal tidak sesuai hari jadwal atau jadwal sudah dimulai.']);
                    }
                    $capacity = (int) ($schedule->capacity ?? $schedule->sportClass?->default_capacity ?? 1);
                    $otherCount = SessionParticipant::query()->where('class_schedule_id', $schedule->id)
                        ->whereDate('session_date', $date->toDateString())->whereIn('status', ['pending', 'confirmed'])
                        ->whereNotIn('id', $participants->pluck('id'))->count();
                    if ($otherCount + $participants->count() > $capacity) {
                        throw ValidationException::withMessages(['item_class_schedule_id' => 'Kuota jadwal kelas tidak mencukupi.']);
                    }
                    SessionParticipant::query()->whereIn('id', $participants->pluck('id'))->update([
                        'class_schedule_id' => $schedule->id, 'session_date' => $date->toDateString(),
                        'price' => $schedule->price,
                    ]);
                    $data['amount'] = (float) $schedule->price * $participants->count();
                }
            }

            if ((float) ($data['paid_amount'] ?? 0) > (float) ($data['amount'] ?? 0)) {
                throw ValidationException::withMessages([
                    'paid_amount' => 'Nominal pembayaran tidak boleh melebihi total harga item setelah perubahan.',
                ]);
            }

            $locked->customer_name = $data['customer_name'] ?? null;
            $locked->amount = $data['amount'];
            $locked->paid_amount = $data['paid_amount'];
            $locked->payment_method = $data['payment_method'];
            $locked->payment_review_status = $data['payment_review_status'];
            if ($locked->payment_review_status !== ($locked->getOriginal('payment_review_status') ?? 'pending')) {
                $locked->handled_by = auth()->id();
                $locked->handled_by_automatic = false;
            }

            // Only verified money counts as received. A rejected or unverified
            // payment never advances the financial status.
            $locked->payment_status = $data['payment_review_status'] === 'accepted'
                ? ((float) $data['paid_amount'] >= (float) $data['amount'] && (float) $data['amount'] > 0
                    ? 'fully_paid'
                    : ((float) $data['paid_amount'] > 0 ? 'dp_paid' : 'unpaid'))
                : 'unpaid';
            $locked->save();

            // A verified DP can secure a booking. Membership and trainer
            // purchases require full settlement before activation.
            $isVerified = $locked->payment_review_status === 'accepted';
            $hasVerifiedPayment = $isVerified && (float) $locked->paid_amount > 0;
            $childStatus = in_array($locked->payment_status, ['failed', 'refunded'], true)
                ? 'cancelled'
                : (($hasVerifiedPayment && (
                    $locked->transactionable_type === 'booking'
                    || $locked->payment_status === 'fully_paid'
                )) ? 'active' : 'pending');

            if ($locked->transactionable_type === 'membership') {
                $membership = UserMembership::query()
                    ->with('package')
                    ->where('transaction_id', $locked->id)
                    ->whereIn('status', ['pending', 'active'])
                    ->lockForUpdate()
                    ->first();

                if ($membership) {
                    if ($childStatus === 'active' && $membership->status === 'pending') {
                        // Start the membership only when payment is approved.
                        // Paid future memberships remain in the queue.
                        User::query()->lockForUpdate()->findOrFail($locked->user_id);

                        // Gunakan antrean global: membership maupun trainer,
                        // dari fasilitas mana pun, tidak boleh berjalan bersamaan.
                        // Keep the activation date selected at the cashier; fall back to the queue only when none was stored.
                        $start = $membership->start_date
                            ? Carbon::parse($membership->start_date)
                            : $this->nextPurchaseStartDate($locked->user_id, $membership->id);
                        $purchaseStart = $start;
                        $end = $start->copy()->addDays(max(1, (int) ($membership->package?->duration_days ?? 30)) - 1);

                        $membership->update([
                            'start_date' => $start->toDateString(),
                            'end_date' => $end->toDateString(),
                            'status' => 'active',
                        ]);
                    } else {
                        $membership->update(['status' => $childStatus]);
                    }
                }

                $trainerPurchase = MemberTrainerPackage::query()
                    ->with('trainerPackage')
                    ->where('transaction_id', $locked->id)
                    ->whereIn('status', ['pending', 'active'])
                    ->lockForUpdate()
                    ->first();

                if ($trainerPurchase) {
                    if ($childStatus === 'active' && $trainerPurchase->status === 'pending') {
                        $trainerStart = $purchaseStart ?? $this->nextPurchaseStartDate($locked->user_id, null, $trainerPurchase->id);
                        $trainerEnd = $trainerStart->copy()->addDays(max(1, (int) ($trainerPurchase->trainerPackage?->duration_days ?? 30)) - 1);

                        $trainerPurchase->update([
                            'start_date' => $trainerStart->toDateString(),
                            'expires_at' => $trainerEnd->toDateString(),
                            'status' => 'active',
                        ]);
                    } else {
                        $trainerPurchase->update(['status' => $childStatus]);
                    }
                }
            } elseif ($locked->transactionable_type === 'trainer_package') {
                $trainerPurchase = MemberTrainerPackage::query()
                    ->with('trainerPackage')
                    ->where('transaction_id', $locked->id)
                    ->whereIn('status', ['pending', 'active'])
                    ->lockForUpdate()
                    ->first();

                if ($trainerPurchase) {
                    if ($childStatus === 'active') {
                        $trainerStart = $this->nextPurchaseStartDate($locked->user_id, null, $trainerPurchase->id);
                        $trainerEnd = $trainerStart->copy()->addDays(max(1, (int) ($trainerPurchase->trainerPackage?->duration_days ?? 30)) - 1);

                        $trainerPurchase->update([
                            'start_date' => $trainerStart->toDateString(),
                            'expires_at' => $trainerEnd->toDateString(),
                            'status' => 'active',
                        ]);
                    } else {
                        $trainerPurchase->update(['status' => $childStatus]);
                    }
                }
            } elseif ($locked->transactionable_type === 'booking') {
                if (preg_match('/^BK-(\\d+)$/', (string) $locked->invoice_number, $matches)) {
                    $booking = Booking::query()->lockForUpdate()->find((int) $matches[1]);
                    if ($booking) {
                        $booking->update([
                            'status' => match ($childStatus) {
                                'active' => 'confirmed',
                                'cancelled' => 'cancelled',
                                default => 'pending',
                            },
                        ]);
                    }
                }
            } elseif ($locked->transactionable_type === 'class') {
                $participants = SessionParticipant::query()
                    ->with('schedule')
                    ->where('transaction_id', $locked->id)
                    ->whereIn('status', ['pending', 'confirmed'])
                    ->lockForUpdate()
                    ->get();

                $hasCancelledParticipant = SessionParticipant::query()
                    ->where('transaction_id', $locked->id)
                    ->where('status', 'cancelled')
                    ->exists();

                if ($childStatus === 'active' && (
                    $participants->isEmpty()
                    || $hasCancelledParticipant
                    || $participants->contains(fn (SessionParticipant $participant) => ! $participant->schedule?->is_active
                        || $participant->session_date?->lt(today())
                        || ($participant->session_date?->isToday() && $participant->schedule?->start_time <= now()->format('H:i:s')))
                )) {
                    throw ValidationException::withMessages([
                        'payment_status' => 'Jadwal kelas sudah dibatalkan atau selesai. Pembayaran tidak dapat dikonfirmasi.',
                    ]);
                }

                $participantStatus = match ($childStatus) {
                    'active' => 'confirmed',
                    'cancelled' => 'cancelled',
                    default => 'pending',
                };

                SessionParticipant::query()
                    ->whereKey($participants->pluck('id'))
                    ->update(['status' => $participantStatus]);
            }
            if (! $wasFullyPaid && $locked->payment_status === 'fully_paid') {
                $deviceId = null;

                if ($locked->transactionable_type === 'booking'
                    && preg_match('/^BK-(\\d+)$/', (string) $locked->invoice_number, $matches)) {
                    $deviceId = Booking::query()->whereKey((int) $matches[1])->value('device_id');
                } elseif ($locked->transactionable_type === 'walk_in') {
                    $deviceId = FacilityUsageSession::query()
                        ->where('transaction_id', $locked->id)
                        ->value('device_id');
                }

                if ($deviceId) {
                    return [
                        'device_id' => (int) $deviceId,
                        'transaction_id' => (int) $locked->id,
                        'invoice_number' => $locked->invoice_number,
                    ];
                }
            }

            return null;
        });

        if ($mqttDispatch) {
            $device = Device::query()->find($mqttDispatch['device_id']);

            if ($device) {
                try {
                    app(MqttDevicePublisher::class)->publish($device, [
                                'action' => 'access',
                        'type' => $transaction->transactionable_type === 'booking' ? 'booking' : 'walkin',
                        'transaction_id' => $mqttDispatch['transaction_id'],
                        'invoice_number' => $mqttDispatch['invoice_number'],
                        'source' => 'payment-verification',
                    ]);
                } catch (\Throwable $exception) {
                    report($exception);
                }
            }
        }

        return redirect()->route('transactions.index')->with('success', 'Transaksi berhasil diperbarui.');
    }

    /**
     * Resolve the devices displayed for a transaction.
     * A recorded device_id takes precedence; otherwise show every active device
     * configured for the sport, including devices attached to individual units.
     */
    private function resolveAccessDevices(?int $sportId, ?int $deviceId = null, ?int $unitId = null)
    {
        $query = Device::query()->with(['unit:id,name,sport_id', 'sport:id,name']);

        if ($deviceId) {
            $query->whereKey($deviceId);
        } elseif ($unitId) {
            $query->where('unit_id', $unitId)->where('status', 'active');
        } elseif ($sportId) {
            $query->where('status', 'active')
                ->where(function ($devices) use ($sportId) {
                    $devices->where('sport_id', $sportId)
                        ->orWhereHas('unit', fn ($unit) => $unit->where('sport_id', $sportId));
                });
        } else {
            return collect();
        }

        return $query->orderBy('name')
            ->get(['id', 'sport_id', 'unit_id', 'name', 'type', 'connection_type', 'device_code', 'status'])
            ->map(fn (Device $device) => [
                'id' => (int) $device->id,
                'name' => $device->name,
                'type' => $device->type,
                'connection_type' => strtoupper((string) ($device->connection_type ?? '—')),
                'device_code' => $device->device_code,
                'unit_name' => $device->unit?->name,
                'sport_name' => $device->sport?->name,
                'status' => $device->status,
            ])->values();
    }

    private function resolveDeviceConnectionType(?int $unitId, ?int $sportId, ?int $deviceId = null, string $column = 'connection_type'): string
    {
        $query = Device::query();

        if ($deviceId) {
            $query->whereKey($deviceId);
        } elseif ($unitId) {
            $query->where('unit_id', $unitId);
        } elseif ($sportId) {
            $query->where('sport_id', $sportId)->whereNull('unit_id');
        } else {
            return '—';
        }

        $types = $query->pluck($column)
            ->filter()
            ->map(fn ($type) => $column === 'type'
                ? match ((string) $type) {
                    'qrcode' => 'QR CODE',
                    'faceid' => 'FACE ID',
                    default => strtoupper((string) $type),
                }
                : strtoupper((string) $type))
            ->unique()
            ->values();

        return $types->isNotEmpty() ? $types->implode(' / ') : '—';
    }

    public function show(Transaction $transaction): Response
    {
        $transaction->load(['inputBy:id,name', 'handledBy:id,name', 'sessionParticipants.user:id,name', 'sessionParticipants.lastAccessDevice:id,name,device_code', 'sessionParticipants.schedule.sportClass.sport', 'sessionParticipants.schedule.trainer']);
        $details = [];
        $itemName = 'Transaksi';
        $accessDevices = collect();
        $accessTracking = [];

        if ($transaction->transactionable_type === 'booking') {
            // Booking menyimpan ID-nya di kode BK-xxxx pada invoice transaksi.
            $bookingId = preg_match('/^BK-(\\d+)$/', (string) $transaction->invoice_number, $matches)
                ? (int) $matches[1]
                : null;

            $booking = $bookingId
                ? Booking::query()->with(['court.sport', 'trainerAddon.trainer', 'lastAccessDevice:id,name,device_code'])->find($bookingId)
                : null;

            if ($booking) {
                $accessTracking[] = [
                    'label' => 'Booking',
                    'access_count' => (int) ($booking->access_count ?? 0),
                    'last_accessed_at' => $booking->last_accessed_at?->toISOString(),
                    'last_device_name' => $booking->lastAccessDevice?->name,
                    'last_device_code' => $booking->lastAccessDevice?->device_code,
                    'device_dispatched_at' => $booking->device_dispatched_at?->toISOString(),
                ];
                $accessDevices = $this->resolveAccessDevices(
                    $booking->court?->sport_id ? (int) $booking->court->sport_id : null,
                    $booking->device_id ? (int) $booking->device_id : null,
                    $booking->unit_id ? (int) $booking->unit_id : null,
                );
                $itemName = 'Booking Tipe Unit';
                $details = [
                    ['label' => 'Jenis pesanan', 'value' => 'Booking unit'],
                    ['label' => 'Fasilitas / olahraga', 'value' => $booking->court?->sport?->name ?? 'Belum ditentukan'],
                    ['label' => 'Unit', 'value' => $booking->court?->name ?? 'Belum ditentukan'],
                    ['label' => 'ID Unit', 'value' => $booking->unit_id ? (string) $booking->unit_id : '—'],
                    ['label' => 'Tipe Device', 'value' => $this->resolveDeviceConnectionType($booking->unit_id ? (int) $booking->unit_id : null, $booking->court?->sport_id ? (int) $booking->court->sport_id : null, $booking->device_id ? (int) $booking->device_id : null, 'type')],
                    ['label' => 'Metode komunikasi', 'value' => $this->resolveDeviceConnectionType($booking->unit_id ? (int) $booking->unit_id : null, $booking->court?->sport_id ? (int) $booking->court->sport_id : null, $booking->device_id ? (int) $booking->device_id : null)],
                    ['label' => 'Tanggal bermain', 'value' => $booking->date?->translatedFormat('l, d F Y')],
                    ['label' => 'Jam bermain', 'value' => $booking->start_time && $booking->end_time
                        ? substr((string) $booking->start_time, 0, 5).' - '.substr((string) $booking->end_time, 0, 5)
                        : 'Menunggu penjadwalan'],
                    ['label' => 'Durasi', 'value' => $booking->start_time && $booking->end_time
                        ? (string) max(1, (int) round((strtotime((string) $booking->end_time) - strtotime((string) $booking->start_time)) / 3600)).' jam'
                        : '—'],
                    ['label' => 'Add-on trainer', 'value' => $booking->trainerAddon?->trainer?->name ?? 'Tidak ada'],
                    ['label' => 'Jumlah akses', 'value' => (string) ((int) ($booking->access_count ?? 0)).' kali'],
                    ['label' => 'Status booking', 'value' => ucfirst((string) $booking->status)],
                    ['label' => 'Waktu perintah akses dikirim', 'value' => $booking->device_dispatched_at?->format('d/m/Y H:i:s') ?? 'Belum dikirim'],
                ];
            } else {
                $membership = UserMembership::query()
                    ->with(['package.sport', 'lastAccessDevice:id,name,device_code'])
                    ->where('transaction_id', $transaction->id)
                    ->first();

                if ($membership) {
                    $accessTracking[] = [
                        'label' => 'Membership',
                        'access_count' => (int) ($membership->access_count ?? 0),
                        'last_accessed_at' => $membership->last_accessed_at?->toISOString(),
                        'last_device_name' => $membership->lastAccessDevice?->name,
                        'last_device_code' => $membership->lastAccessDevice?->device_code,
                        'device_dispatched_at' => null,
                    ];
                    $itemName = 'Membership';
                    $details = [
                        ['label' => 'Jenis pesanan', 'value' => 'Membership'],
                        ['label' => 'Paket', 'value' => $membership->package?->name],
                        ['label' => 'Fasilitas / olahraga', 'value' => $membership->package?->sport?->name],
                        ['label' => 'Masa berlaku', 'value' => $membership->start_date && $membership->end_date
                            ? $membership->start_date->translatedFormat('d F Y').' - '.$membership->end_date->translatedFormat('d F Y')
                            : 'Menunggu aktivasi pembayaran'],
                        ['label' => 'Status membership', 'value' => ucfirst((string) $membership->status)],
                    ];
                }
            }
        } elseif ($transaction->transactionable_type === 'membership') {
            $membership = UserMembership::query()
                ->with(['package.sport', 'lastAccessDevice:id,name,device_code'])
                ->where('transaction_id', $transaction->id)
                ->first();

            if ($membership) {
                $accessTracking[] = [
                    'label' => 'Membership',
                    'access_count' => (int) ($membership->access_count ?? 0),
                    'last_accessed_at' => $membership->last_accessed_at?->toISOString(),
                    'last_device_name' => $membership->lastAccessDevice?->name,
                    'last_device_code' => $membership->lastAccessDevice?->device_code,
                    'device_dispatched_at' => null,
                ];
                $sportId = (int) ($membership->package?->sport_id ?? 0);
                $accessDevices = $this->resolveAccessDevices($sportId ?: null);
                $itemName = 'Membership';
                $details = [
                    ['label' => 'Jenis pesanan', 'value' => 'Membership'],
                    ['label' => 'Paket', 'value' => $membership->package?->name],
                    ['label' => 'Fasilitas / olahraga', 'value' => $membership->package?->sport?->name],
                    ['label' => 'Masa berlaku', 'value' => $membership->start_date && $membership->end_date
                        ? $membership->start_date->translatedFormat('d F Y').' - '.$membership->end_date->translatedFormat('d F Y')
                        : 'Menunggu aktivasi pembayaran'],
                    ['label' => 'Status membership', 'value' => ucfirst((string) $membership->status)],
                ];

                $trainerPurchase = MemberTrainerPackage::query()
                    ->with(['trainerPackage', 'sport', 'trainer'])
                    ->where('transaction_id', $transaction->id)
                    ->first();

                if ($trainerPurchase) {
                    $itemName = 'Membership + Personal Trainer';
                    $details = array_merge($details, [
                        ['label' => 'Paket trainer', 'value' => $trainerPurchase->trainerPackage?->name],
                        ['label' => 'Fasilitas trainer', 'value' => $trainerPurchase->sport?->name],
                        ['label' => 'Coach', 'value' => $trainerPurchase->trainer?->name ?? 'Belum ditentukan'],
                        ['label' => 'Jumlah sesi', 'value' => (string) $trainerPurchase->total_sessions],
                        ['label' => 'Sisa sesi', 'value' => (string) $trainerPurchase->remaining_sessions],
                        ['label' => 'Status paket trainer', 'value' => ucfirst((string) $trainerPurchase->status)],
                    ]);
                }


            }
        } elseif ($transaction->transactionable_type === 'trainer_package') {
            $trainerPurchase = MemberTrainerPackage::query()
                ->with(['trainerPackage.sport', 'sport', 'trainer'])
                ->where('transaction_id', $transaction->id)
                ->first();

            if ($trainerPurchase) {
                $sportId = (int) ($trainerPurchase->sport_id ?: $trainerPurchase->trainerPackage?->sport_id);
                $accessDevices = $this->resolveAccessDevices($sportId ?: null);
                $itemName = 'Paket Personal Trainer';
                $details = [
                    ['label' => 'Jenis pesanan', 'value' => 'Paket personal trainer'],
                    ['label' => 'Paket trainer', 'value' => $trainerPurchase->trainerPackage?->name],
                    ['label' => 'Fasilitas', 'value' => $trainerPurchase->sport?->name ?? $trainerPurchase->trainerPackage?->sport?->name],
                    ['label' => 'Trainer', 'value' => $trainerPurchase->trainer?->name ?? 'Belum ditentukan'],
                    ['label' => 'Jumlah sesi', 'value' => (string) $trainerPurchase->total_sessions],
                    ['label' => 'Sesi terpakai', 'value' => (string) $trainerPurchase->used_sessions],
                    ['label' => 'Sisa sesi', 'value' => (string) $trainerPurchase->remaining_sessions],
                    ['label' => 'Masa berlaku', 'value' => $trainerPurchase->start_date && $trainerPurchase->expires_at
                        ? $trainerPurchase->start_date->translatedFormat('d F Y').' - '.$trainerPurchase->expires_at->translatedFormat('d F Y')
                        : 'Menunggu aktivasi pembayaran'],
                    ['label' => 'Status paket', 'value' => ucfirst((string) $trainerPurchase->status)],
                ];
            }
        } elseif ($transaction->transactionable_type === 'class') {
            $accessTracking = $transaction->sessionParticipants->map(fn (SessionParticipant $participant) => [
                'label' => $participant->guest_name ?: $participant->user?->name ?: 'Peserta kelas',
                'access_count' => (int) ($participant->access_count ?? 0),
                'last_accessed_at' => $participant->last_accessed_at?->toISOString(),
                'last_device_name' => $participant->lastAccessDevice?->name,
                'last_device_code' => $participant->lastAccessDevice?->device_code,
                'device_dispatched_at' => $participant->device_dispatched_at?->toISOString(),
            ])->values()->all();
            $classParticipant = $transaction->sessionParticipants->first();
            $classSchedule = $classParticipant?->schedule;

            if ($classSchedule) {
                $sportId = (int) ($classSchedule->sportClass?->sport_id ?? 0);
                $accessDevices = $this->resolveAccessDevices($sportId ?: null);
                $itemName = 'Pendaftaran Kelas';
                $details = [
                    ['label' => 'Jenis pesanan', 'value' => 'Pendaftaran kelas'],
                    ['label' => 'Kelas', 'value' => $classSchedule->sportClass?->name],
                    ['label' => 'Fasilitas', 'value' => $classSchedule->sportClass?->sport?->name],
                    ['label' => 'Trainer', 'value' => $classSchedule->trainer?->name ?? 'Belum ditentukan'],
                    ['label' => 'Tanggal kelas', 'value' => $classParticipant?->session_date?->translatedFormat('l, d F Y')],
                    ['label' => 'Waktu kelas', 'value' => substr((string) $classSchedule->start_time, 0, 5).' - '.substr((string) $classSchedule->end_time, 0, 5)],
                    ['label' => 'Peserta', 'value' => $transaction->sessionParticipants->map(fn (SessionParticipant $participant) => $participant->guest_name ?: 'Umum')->implode(', ')],
                    ['label' => 'Jumlah peserta', 'value' => (string) $transaction->sessionParticipants->count()],
                    ['label' => 'Status peserta', 'value' => ucfirst((string) $classParticipant->status)],
                ];
            }
        } elseif ($transaction->transactionable_type === 'walk_in') {
            $session = FacilityUsageSession::query()
                ->with(['sport:id,name', 'court:id,name', 'lastAccessDevice:id,name,device_code'])
                ->where('transaction_id', $transaction->id)
                ->first();

            if ($session) {
                $accessTracking[] = [
                    'label' => 'Walk-in',
                    'access_count' => (int) ($session->access_count ?? 0),
                    'last_accessed_at' => $session->last_accessed_at?->toISOString(),
                    'last_device_name' => $session->lastAccessDevice?->name,
                    'last_device_code' => $session->lastAccessDevice?->device_code,
                    'device_dispatched_at' => $session->device_dispatched_at?->toISOString(),
                ];
                $accessDevices = $this->resolveAccessDevices(
                    $session->sport_id ? (int) $session->sport_id : null,
                    $session->device_id ? (int) $session->device_id : null,
                    $session->unit_id ? (int) $session->unit_id : null,
                );
                $itemName = 'Walk-in';
                $details = [
                    ['label' => 'Jenis pesanan', 'value' => 'Penggunaan fasilitas Walk-in'],
                    ['label' => 'Fasilitas', 'value' => $session->sport?->name ?? '—'],
                    ['label' => 'Unit', 'value' => $session->court?->name ?? 'Tidak ditentukan'],
                    ['label' => 'ID Unit', 'value' => $session->unit_id ? (string) $session->unit_id : '—'],
                    ['label' => 'Tipe Device', 'value' => $this->resolveDeviceConnectionType($session->unit_id ? (int) $session->unit_id : null, $session->sport_id ? (int) $session->sport_id : null, $session->device_id ? (int) $session->device_id : null, 'type')],
                    ['label' => 'Metode komunikasi', 'value' => $this->resolveDeviceConnectionType($session->unit_id ? (int) $session->unit_id : null, $session->sport_id ? (int) $session->sport_id : null, $session->device_id ? (int) $session->device_id : null)],
                    ['label' => 'Tanggal penggunaan', 'value' => $session->start_time?->translatedFormat('l, d F Y')],
                    ['label' => 'Waktu penggunaan', 'value' => $session->start_time && $session->end_time
                        ? $session->start_time->format('H:i').' - '.$session->end_time->format('H:i')
                        : '—'],
                    ['label' => 'Durasi', 'value' => (string) $session->duration_minutes.' menit'],
                    ['label' => 'Status sesi', 'value' => ucfirst((string) $session->status)],
                    ['label' => 'Waktu perintah akses dikirim', 'value' => $session->device_dispatched_at?->format('d/m/Y H:i:s') ?? 'Belum dikirim'],
                ];
            }
        } elseif ($transaction->transactionable_type === 'entry') {
            $itemName = 'Tiket Masuk';
            $details = [
                ['label' => 'Jenis pesanan', 'value' => 'Tiket masuk per orang'],
                ['label' => 'Pelanggan', 'value' => $transaction->customer_name ?: 'Umum'],
                ['label' => 'Total pembayaran', 'value' => 'Rp '.number_format((float) $transaction->amount, 0, ',', '.')],
            ];
        }

        if ($details === []) {
            $details = [
                ['label' => 'Jenis transaksi', 'value' => match ($transaction->transactionable_type) {
                    'booking' => 'Booking / pesanan layanan',
                    'membership' => 'Membership',
                    'trainer_package' => 'Paket personal trainer',
                    'class' => 'Pendaftaran kelas',
                    'entry' => 'Tiket masuk',
                    'walk_in' => 'Walk-in',
                    default => ucfirst(str_replace('_', ' ', (string) $transaction->transactionable_type)),
                }],
                ['label' => 'Informasi pesanan', 'value' => 'Data item pesanan tidak ditemukan untuk transaksi ini.'],
            ];
        }

        $qrCodeValue = $transaction->booking_code;

        if ($transaction->transactionable_type === 'membership') {
            $memberCode = UserMembership::query()
                ->with('user.memberProfile')
                ->where('transaction_id', $transaction->id)
                ->first()
                ?->user
                ?->memberProfile
                ?->member_code;

            $qrCodeValue = $memberCode ?: null;
        }

        $mqttRetry = in_array($transaction->transactionable_type, ['booking', 'walk_in'], true)
            ? $this->mqttRetryState($transaction)
            : null;

        return Inertia::render('admin/transactions/Show', [
            'transaction' => [
                'id' => $transaction->id,
                'transactionable_type' => $transaction->transactionable_type,
                'invoice_number' => $transaction->invoice_number,
                'qr_code' => $qrCodeValue,
                'customer_name' => $transaction->customer_name,
                'amount' => (float) $transaction->amount,
                'payment_method' => $transaction->payment_method,
                'payment_status' => $this->normalizeStatus($transaction->payment_status),
                'reference' => $this->reference($transaction),
                'created_at' => $transaction->created_at?->toISOString(),
                'booking_source' => $transaction->booking_source,
                'booking_source_label' => $transaction->booking_source === 'cashier' ? 'Cashier' : 'Website',
                'is_free' => (bool) $transaction->is_free,
                'free_reason' => $transaction->free_reason,
                'input_by_label' => $transaction->inputBy?->name ?? ($transaction->input_by_automatic ? 'Otomatis (System)' : 'Akun dihapus'),
                'handled_by_label' => $transaction->handledBy?->name ?? ($transaction->handled_by_automatic ? 'Otomatis (System)' : 'Akun dihapus'),
                'item_name' => $itemName,
                'details' => $details,
                'access_devices' => $accessDevices,
                'access_tracking' => $accessTracking,
                'mqtt_retry' => $mqttRetry,
            ],
        ]);
    }

    public function checkQrisStatus(Transaction $transaction): RedirectResponse
    {
        if ($transaction->payment_method !== 'qris' || ! $transaction->midtrans_transaction_id) {
            return back()->with('error', 'Data pembayaran QRIS atau ID transaksi Midtrans tidak tersedia.');
        }

        if ($transaction->payment_status === 'fully_paid') {
            $mqttSent = $this->publishWalkInMqttIfAvailable($transaction);

            return back()->with('success', $mqttSent
                ? 'Pembayaran sudah lunas. Perintah MQTT berhasil dikirim ke device.'
                : 'Pembayaran QRIS sudah tercatat lunas. MQTT tidak dikirim karena sesi belum dimulai, sudah berakhir, atau device tidak tersedia.');
        }

        $production = $transaction->midtrans_environment === 'production';
        $serverKey = config('services.midtrans.server_keys.'.($production ? '1' : '2'));
        if (! is_string($serverKey) || trim($serverKey) === '') {
            return back()->with('error', 'Midtrans server key belum dikonfigurasi.');
        }

        $baseUrl = $production ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';

        try {
            $response = Http::acceptJson()
                ->withBasicAuth($serverKey, '')
                ->timeout(20)
                ->get($baseUrl.'/v2/'.$transaction->invoice_number.'/status');

            if (! $response->successful()) {
                report(new \RuntimeException('Midtrans status check failed: '.$response->body()));
                return back()->with('error', 'Midtrans gagal memberikan status pembayaran. Coba lagi beberapa saat.');
            }

            $midtrans = $response->json();
            $statusCode = (string) ($midtrans['status_code'] ?? '');
            $grossAmount = (string) ($midtrans['gross_amount'] ?? '');
            $orderId = (string) ($midtrans['order_id'] ?? '');

            if ($orderId !== $transaction->invoice_number || $statusCode === '' || $grossAmount === ''
                || ! isset($midtrans['transaction_status'])) {
                return back()->with('error', 'Respons status dari Midtrans tidak cocok dengan invoice transaksi ini.');
            }

            $callbackData = [
                'order_id' => $orderId,
                'status_code' => $statusCode,
                'gross_amount' => $grossAmount,
                'signature_key' => hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey),
                'transaction_id' => $midtrans['transaction_id'] ?? $transaction->midtrans_transaction_id,
                'transaction_status' => $midtrans['transaction_status'],
            ];

            $callbackRequest = new Request($callbackData);
            $callbackRequest->attributes->set('skip_mqtt_publish', true);

            $callbackResponse = app(PublicWalkInController::class)
                ->midtransNotification($callbackRequest);

            if (! $callbackResponse->isSuccessful()) {
                return back()->with('error', 'Status Midtrans ditemukan, tetapi pembaruan transaksi gagal diproses.');
            }

            $transaction->refresh();
            if ($transaction->payment_status === 'fully_paid') {
                $mqttSent = $this->publishWalkInMqttIfAvailable($transaction);

                return back()->with('success', $mqttSent
                    ? 'Pembayaran QRIS terkonfirmasi lunas dan perintah MQTT berhasil dikirim ke device.'
                    : 'Pembayaran QRIS terkonfirmasi lunas. MQTT tidak dikirim karena sesi belum dimulai, sudah berakhir, atau device tidak tersedia.');
            }

            if (in_array($transaction->midtrans_transaction_status, ['expire', 'cancel', 'deny'], true)) {
                return back()->with('error', 'Pembayaran QRIS berstatus '.strtoupper($transaction->midtrans_transaction_status).' di Midtrans.');
            }

            return back()->with('success', 'Status Midtrans: '.strtoupper((string) $transaction->midtrans_transaction_status).'. Pembayaran masih menunggu.');
        } catch (\Throwable $exception) {
            report($exception);
            return back()->with('error', 'Tidak dapat menghubungi Midtrans untuk memeriksa status pembayaran.');
        }
    }

    private function publishWalkInMqttIfAvailable(Transaction $transaction): bool
    {
        if ($transaction->transactionable_type !== 'walk_in' || $transaction->payment_status !== 'fully_paid') {
            return false;
        }

        $state = $this->mqttRetryState($transaction);
        if (! $state['available'] || (int) $state['minutes'] <= 0) {
            return false;
        }

        $device = Device::query()->find($state['device_id']);
        if (! $device) {
            return false;
        }

        try {
            app(MqttDevicePublisher::class)->publish($device, [
                'action' => 'access',
                'type' => $transaction->transactionable_type === 'booking' ? 'booking' : 'walkin',
                'remaining_minutes' => (int) $state['minutes'],
                'end_time' => $state['ends_at'],
                'transaction_id' => $transaction->id,
                'invoice_number' => $transaction->invoice_number,
                'source' => 'payment-status-check',
            ]);

            return true;
        } catch (\Throwable $exception) {
            report($exception);

            return false;
        }
    }

    public function retryMqtt(Transaction $transaction): RedirectResponse
    {
        $state = $this->mqttRetryState($transaction);

        if (! $state['available']) {
            return back()->with('error', $state['reason']);
        }

        $device = Device::query()->find($state['device_id']);

        if (! $device) {
            return back()->with('error', 'Device tidak ditemukan. Perintah MQTT tidak dikirim.');
        }

        try {
            app(MqttDevicePublisher::class)->publish($device, [
                'action' => 'access',
                'remaining_minutes' => (int) $state['minutes'],
                'end_time' => $state['ends_at'],
                'transaction_id' => $transaction->id,
                'invoice_number' => $transaction->invoice_number,
                'source' => 'manual-retry',
            ]);
        } catch (\Throwable $exception) {
            report($exception);

            return back()->with('error', 'Perintah MQTT gagal dikirim. Periksa koneksi broker dan konfigurasi MQTT.');
        }

        return back()->with('success', 'Perintah MQTT berhasil dikirim ke broker.');
    }

    /**
     * Determine whether a paid booking or walk-in session is currently within
     * its access window and has an active MQTT device assigned.
     *
     * @return array{available: bool, reason: ?string, device_id: ?int, device_name: ?string, starts_at: ?string, ends_at: ?string}
     */
    private function mqttRetryState(Transaction $transaction): array
    {
        $unavailable = fn (string $reason, array $extra = []): array => array_merge([
            'available' => false,
            'reason' => $reason,
            'device_id' => null,
            'device_name' => null,
            'device_code' => null,
            'starts_at' => null,
            'ends_at' => null,
            'minutes' => 0,
        ], $extra);

        if ($transaction->payment_status !== 'fully_paid') {
            return $unavailable('Tombol tersedia setelah pembayaran berstatus lunas.');
        }

        $deviceId = null;
        $startsAt = null;
        $endsAt = null;
        $sessionStatus = null;

        if ($transaction->transactionable_type === 'booking') {
            $bookingId = preg_match('/^BK-(\\d+)$/', (string) $transaction->invoice_number, $matches)
                ? (int) $matches[1]
                : null;
            $booking = $bookingId ? Booking::query()->find($bookingId) : null;

            if (! $booking) {
                return $unavailable('Data booking tidak ditemukan.');
            }

            if ($booking->status === 'cancelled') {
                return $unavailable('Booking sudah dibatalkan.');
            }

            $deviceId = $booking->device_id ? (int) $booking->device_id : null;
            $date = $booking->date?->toDateString();

            if ($date && $booking->start_time && $booking->end_time) {
                $startsAt = Carbon::parse($date.' '.substr((string) $booking->start_time, 0, 8));
                $endsAt = Carbon::parse($date.' '.substr((string) $booking->end_time, 0, 8));
            }
        } elseif ($transaction->transactionable_type === 'walk_in') {
            $session = FacilityUsageSession::query()
                ->where('transaction_id', $transaction->id)
                ->first();

            if (! $session) {
                return $unavailable('Data sesi walk-in tidak ditemukan.');
            }

            $sessionStatus = $session->status;
            $deviceId = $session->device_id ? (int) $session->device_id : null;
            $startsAt = $session->start_time;
            $endsAt = $session->end_time;
        } else {
            return $unavailable('Pengiriman ulang hanya tersedia untuk transaksi booking dan walk-in.');
        }

        if (! $deviceId) {
            return $unavailable('Transaksi ini belum memiliki device yang ditentukan.');
        }

        if (! $startsAt || ! $endsAt) {
            return $unavailable('Jadwal penggunaan belum lengkap.');
        }

        $now = now();
        $remainingSeconds = max(0, $now->diffInSeconds($endsAt, false));
        $remainingMinutes = (int) ceil($remainingSeconds / 60);
        $timing = [
            'device_id' => $deviceId,
            'device_name' => Device::query()->whereKey($deviceId)->value('name'),
            'device_code' => Device::query()->whereKey($deviceId)->value('device_code'),
            'starts_at' => $startsAt->toIso8601String(),
            'ends_at' => $endsAt->toIso8601String(),
            'minutes' => $remainingMinutes,
        ];

        if ($sessionStatus && in_array($sessionStatus, ['cancelled', 'finished', 'completed'], true)) {
            return $unavailable('Sesi walk-in sudah berakhir atau dibatalkan.', $timing);
        }

        if ($now->lt($startsAt)) {
            return $unavailable('Perintah baru bisa dikirim saat waktu penggunaan dimulai.', $timing);
        }

        if ($now->greaterThanOrEqualTo($endsAt)) {
            return $unavailable('Waktu penggunaan sudah berakhir. Perintah MQTT tidak dapat dikirim ulang.', $timing);
        }

        $device = Device::query()->find($deviceId);

        if (! $device) {
            return $unavailable('Device transaksi tidak ditemukan.', $timing);
        }

        if ($device->connection_type !== 'mqtt') {
            return $unavailable('Device transaksi menggunakan koneksi API, bukan MQTT.', $timing);
        }

        if ($device->status !== 'active') {
            return $unavailable('Device MQTT sedang tidak aktif.', $timing);
        }

        return array_merge([
            'available' => true,
            'reason' => null,
        ], $timing);
    }

    public function store(Request $request): RedirectResponse
    {
        $isCashierBooking = $request->filled('sport_id')
            && ! $request->filled('package_id')
            && ! $request->filled('trainer_package_id')
            && ! $request->filled('class_schedule_id');

        $data = $request->validate([
            'package_id' => ['nullable', 'required_without_all:class_schedule_id,sport_id', 'integer', 'exists:packages,id'],
            'trainer_package_id' => ['nullable', 'integer', 'exists:trainer_packages,id'],
            'trainer_id' => ['nullable', 'required_with:trainer_package_id', 'integer', 'exists:trainers,id'],
            'sport_id' => ['nullable', 'required_without_all:package_id,class_schedule_id', 'integer', 'exists:sports,id'],
            'end_time' => ['nullable', 'date_format:H:i'],
            // Slot hanya diwajibkan untuk transaksi booking. Form kasir
            // mengirim array kosong pada transaksi kelas dan membership.
            'selected_slots' => $isCashierBooking
                ? ['required', 'array', 'min:1']
                : ['nullable', 'array'],
            'selected_slots.*.start_time' => ['required_with:selected_slots', 'date_format:H:i'],
            'selected_slots.*.end_time' => ['required_with:selected_slots', 'date_format:H:i'],
            'class_schedule_id' => ['nullable', 'required_without_all:package_id,sport_id', 'integer', 'exists:class_schedules,id'],
            'participants' => ['nullable', 'array'],
            'participants.*' => ['required', 'string', 'max:255'],
            'pricing_rule_id' => ['nullable', 'integer', 'exists:package_pricing_rules,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:500'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'guest_email' => ['nullable', 'email', 'max:255'],
            'guest_phone' => ['nullable', 'string', 'max:50'],
            'payment_method' => ['required', Rule::in(['cash', 'bank_transfer', 'qris'])],
            'payment_status' => ['required', Rule::in(['paid', 'pending'])],
            'amount' => ['required', 'numeric', 'min:0'],
            'is_free' => ['nullable', 'boolean'],
            'free_reason' => ['required_if:is_free,1', 'nullable', 'string', 'max:1000'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'date' => ['nullable', 'date', 'after_or_equal:today'],
            'membership_start_date' => ['nullable', 'date'],
            'membership_member_type' => ['nullable', Rule::in(['existing', 'new'])],
            'new_member_name' => ['required_if:membership_member_type,new', 'nullable', 'string', 'max:255'],
            'new_member_email' => ['required_if:membership_member_type,new', 'nullable', 'email', 'max:255', Rule::unique('users', 'email')],
            'new_member_phone' => ['required_if:membership_member_type,new', 'nullable', 'string', 'max:25'],
            'new_member_password' => ['required_if:membership_member_type,new', 'nullable', 'string', 'min:8'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        if (! empty($data['class_schedule_id'])) {
            $this->storeClassSession($data);
            return redirect()->route('transactions.index')->with('success', 'Pendaftaran kelas berhasil disimpan.');
        }

        if (! empty($data['sport_id']) && empty($data['package_id']) && empty($data['trainer_package_id'])) {
            $sport = Sport::query()->with('units')->findOrFail($data['sport_id']);

            Log::info('Kasir booking: submit diterima.', [
                'sport_id' => $sport->id,
                'date' => $data['date'] ?? null,
                'unit_id' => $data['unit_id'] ?? null,
                'start_time' => $data['start_time'] ?? null,
                'end_time' => $data['end_time'] ?? null,
                'selected_slots' => $data['selected_slots'] ?? [],
                'amount_from_client' => $data['amount'] ?? null,
            ]);

            try {
                $this->storeCashierBooking($sport, $data);
            } catch (ValidationException $exception) {
                throw $exception;
            } catch (\Throwable $exception) {
                Log::error('Kasir booking: submit gagal.', [
                    'sport_id' => $sport->id,
                    'payload' => $data,
                    'exception' => $exception::class,
                    'message' => $exception->getMessage(),
                    'file' => $exception->getFile(),
                    'line' => $exception->getLine(),
                ]);

                return back()->with('error', 'Booking gagal disimpan karena gangguan sistem. Silakan coba lagi. Jika berulang, hubungi administrator.');
            }

            Log::info('Kasir booking: submit berhasil.', ['sport_id' => $sport->id]);

            return redirect()->route('transactions.index')->with('success', 'Booking dan transaksi pembayaran berhasil disimpan.');
        }

        if (! empty($data['trainer_package_id']) && empty($data['package_id'])) {
            $trainerPackage = TrainerPackage::query()
                ->where('is_active', true)
                ->whereHas('sport', fn ($query) => $query->where('has_membership', true)->where('status', 'active'))
                ->findOrFail($data['trainer_package_id']);

            abort_unless(
                ! empty($data['user_id']) && ! empty($data['trainer_id']),
                422,
                'Pilih member dan pelatih untuk paket trainer.'
            );

            abort_unless(
                (int) $trainerPackage->sport_id === (int) ($data['sport_id'] ?? 0),
                422,
                'Olahraga tidak sesuai dengan paket trainer.'
            );

            Trainer::query()
                ->whereHas('sports', fn ($query) => $query->where('sports.id', $trainerPackage->sport_id))
                ->findOrFail($data['trainer_id']);

            DB::transaction(function () use ($data, $trainerPackage) {
                $member = User::query()->whereHas('memberProfile')->lockForUpdate()->findOrFail($data['user_id']);
                $paid = $data['payment_status'] === 'paid';

                $latestPackage = MemberTrainerPackage::query()
                    ->where('user_id', $member->id)
                    ->where('sport_id', $trainerPackage->sport_id)
                    ->where('status', 'active')
                    ->whereColumn('used_sessions', '<', 'total_sessions')
                    ->whereDate('expires_at', '>=', today())
                    ->orderByDesc('expires_at')
                    ->lockForUpdate()
                    ->first();

                $start = $latestPackage ? $latestPackage->expires_at->copy()->addDay() : today();
                $expires = $start->copy()->addDays(max(1, (int) $trainerPackage->duration_days) - 1);

                $transaction = Transaction::create([
                    'booking_source' => 'cashier',
                'guest_email' => ($data['guest_email'] ?? '') ?: null,
                'guest_phone' => ($data['guest_phone'] ?? '') ?: null,
                    'input_by' => auth()->id(),
                    'input_by_automatic' => false,
                    'handled_by_automatic' => true,
                    'user_id' => $member->id,
                    'transactionable_type' => 'trainer_package',
                    'customer_name' => $member->name,
                    'amount' => $trainerPackage->price,
                    'payment_method' => $data['payment_method'],
                    'payment_status' => $paid ? 'fully_paid' : 'unpaid',
                ]);

                MemberTrainerPackage::create([
                    'user_id' => $member->id,
                    'transaction_id' => $transaction->id,
                    'trainer_package_id' => $trainerPackage->id,
                    'trainer_id' => $data['trainer_id'],
                    'sport_id' => $trainerPackage->sport_id,
                    'start_date' => $start->toDateString(),
                    'expires_at' => $expires->toDateString(),
                    'total_sessions' => $trainerPackage->total_sessions,
                    'used_sessions' => 0,
                    'trainer_share_percentage' => $trainerPackage->trainer_share_percentage,
                    'status' => $paid ? 'active' : 'pending',
                ]);
            });

            return redirect()->route('transactions.index')->with('success', 'Pembelian paket trainer berhasil disimpan.');
        }

        $package = Package::with('sport')->findOrFail($data['package_id']);
        $trainerPackage = null;
        $trainer = null;
        if ($package->type === 'membership' && ! empty($data['trainer_package_id'])) {
            $trainerPackage = TrainerPackage::query()
                ->where('is_active', true)
                ->where('sport_id', $package->sport_id)
                ->findOrFail($data['trainer_package_id']);
            abort_unless($package->sport?->has_membership, 422, 'Membership untuk olahraga ini sedang dinonaktifkan.');
            $trainer = Trainer::query()
                ->whereHas('sports', fn ($query) => $query->where('sports.id', $package->sport_id))
                ->findOrFail($data['trainer_id']);
        }
        if (! empty($data['is_free']) && $package->type !== 'entry') {
            throw ValidationException::withMessages([
                'is_free' => 'Pilihan FREE hanya tersedia untuk booking, kelas, dan tiket masuk harian.',
            ]);
        }
        if ($package->type === 'session') {
            abort_unless($package->sport?->has_booking, 422, 'Booking untuk olahraga ini sedang dinonaktifkan.');
            $this->storeBooking($package, $data);
            return redirect()->route('transactions.index')->with('success', 'Booking dan transaksi pembayaran berhasil disimpan.');
        }

        if ($package->type === 'membership') {
            abort_unless($package->sport?->has_membership, 422, 'Membership untuk olahraga ini sedang dinonaktifkan.');
            $data['amount'] = (float) $package->price;
            $this->storeMembership($package, $data, $trainerPackage, $trainer);
        } else {
            abort_unless($package->sport?->has_session, 422, 'Tiket masuk untuk olahraga ini sedang dinonaktifkan.');
            $rule = ! empty($data['pricing_rule_id'])
                ? PackagePricingRule::query()->where('package_id', $package->id)->find($data['pricing_rule_id'])
                : null;
            if (! $rule) {
                throw ValidationException::withMessages(['pricing_rule_id' => 'Pilih aturan harga yang sesuai dengan paket.']);
            }
            // Satu transaksi kasir untuk tiket masuk selalu satu item.
            $isFree = (bool) ($data['is_free'] ?? false);
            $amount = $isFree ? 0 : (float) $rule->price;
            Transaction::create([
                'booking_source' => 'cashier',
                'guest_email' => ($data['guest_email'] ?? '') ?: null,
                'guest_phone' => ($data['guest_phone'] ?? '') ?: null,
                'input_by' => auth()->id(),
                'input_by_automatic' => false,
                'handled_by' => $isFree ? auth()->id() : null,
                'handled_by_automatic' => ! $isFree,
                'user_id' => null,
                'transactionable_type' => 'entry',
                'customer_name' => $data['customer_name'] ?: 'Umum',
                'amount' => $amount,
                'is_free' => $isFree,
                'free_reason' => $isFree ? trim((string) $data['free_reason']) : null,
                'payment_method' => $isFree ? 'cash' : $data['payment_method'],
                'payment_status' => $isFree || $data['payment_status'] === 'paid' ? 'fully_paid' : 'unpaid',
                'payment_review_status' => $isFree ? 'accepted' : null,
                'paid_amount' => $isFree ? 0 : null,
            ]);
        }

        return redirect()->route('transactions.index')->with('success', 'Transaksi berhasil disimpan.');
    }

    /** @param array<string, mixed> $data */
    private function storeClassSession(array $data): void
    {
        $names = collect($data['participants'] ?? [])->map(fn ($name) => trim((string) $name))->filter()->values();
        if ($names->isEmpty()) {
            throw ValidationException::withMessages(['participants' => 'Isi minimal satu peserta.']);
        }

        DB::transaction(function () use ($data, $names) {
            $schedule = ClassSchedule::query()->with(['sportClass.sport'])->lockForUpdate()->findOrFail($data['class_schedule_id']);
            abort_unless($schedule->is_active && $schedule->sportClass?->is_active && $schedule->sportClass?->sport?->status === 'active' && $schedule->sportClass?->sport?->has_session, 422, 'Jadwal kelas tidak tersedia.');
            if (empty($data['date'])) {
                throw ValidationException::withMessages(['date' => 'Tanggal kelas wajib dipilih.']);
            }
            $date = Carbon::parse($data['date'])->startOfDay();
            abort_unless($date->gte(today()) && strtolower($date->englishDayOfWeek) === $schedule->day, 422, 'Tanggal tidak sesuai hari jadwal kelas.');
            abort_if($date->isToday() && $schedule->start_time <= now()->format('H:i:s'), 422, 'Jadwal kelas sudah dimulai atau terlewat.');
            $capacity = (int) ($schedule->capacity ?? $schedule->sportClass->default_capacity ?? 1);
            $registered = SessionParticipant::query()->where('class_schedule_id', $schedule->id)->whereDate('session_date', $date->toDateString())->whereIn('status', ['pending', 'confirmed'])->lockForUpdate()->count();
            if ($registered + $names->count() > $capacity) {
                throw ValidationException::withMessages(['participants' => 'Jumlah peserta melebihi sisa kuota kelas.']);
            }
            $price = (float) $schedule->price;
            $isFree = (bool) ($data['is_free'] ?? false);
            $paid = $isFree || ($data['payment_status'] ?? 'paid') === 'paid';
            $transaction = Transaction::create([
                'booking_source' => 'cashier',
                'guest_email' => ($data['guest_email'] ?? '') ?: null,
                'guest_phone' => ($data['guest_phone'] ?? '') ?: null,
                'input_by' => auth()->id(),
                'input_by_automatic' => false,
                'handled_by' => $isFree ? auth()->id() : null,
                'handled_by_automatic' => ! $isFree,
                'transactionable_type' => 'class',
                'customer_name' => $data['customer_name'] ?? $names->first(),
                'amount' => $isFree ? 0 : $price * $names->count(),
                'is_free' => $isFree,
                'free_reason' => $isFree ? trim((string) $data['free_reason']) : null,
                'payment_method' => $isFree ? 'cash' : $data['payment_method'],
                'payment_status' => $paid ? 'fully_paid' : 'unpaid',
                'payment_review_status' => $isFree ? 'accepted' : null,
                'paid_amount' => $isFree ? 0 : null,
            ]);
            foreach ($names as $name) {
                SessionParticipant::create([
                    'class_schedule_id' => $schedule->id,
                    'session_date' => $date->toDateString(),
                    'guest_name' => $name === 'Umum' ? null : $name,
                    'transaction_id' => $transaction->id,
                    'price' => $isFree ? 0 : $price,
                    'status' => $paid ? 'confirmed' : 'pending',
                ]);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function storeMembership(Package $package, array $data, ?TrainerPackage $trainerPackage = null, ?Trainer $trainer = null): void
    {
        DB::transaction(function () use ($package, $data, $trainerPackage, $trainer) {
            if (($data['membership_member_type'] ?? 'existing') === 'new') {
                $memberRole = Role::firstOrCreate(['name' => 'Member']);
                $member = new User([
                    'name' => $data['new_member_name'],
                    'email' => $data['new_member_email'],
                    'password' => $data['new_member_password'],
                ]);
                $member->role()->associate($memberRole);
                $member->save();
                MemberProfile::create([
                    'user_id' => $member->id,
                    'phone' => $data['new_member_phone'],
                ]);
            } else {
                if (empty($data['user_id'])) {
                    throw ValidationException::withMessages([
                        'user_id' => 'Pilih member yang sudah terdaftar.',
                    ]);
                }
                $member = User::query()
                    ->whereHas('memberProfile')
                    ->lockForUpdate()
                    ->findOrFail($data['user_id']);
            }

            // Lock member row to prevent two simultaneous purchases from receiving
            // the same start date.
            User::query()->lockForUpdate()->findOrFail($member->id);
            $paid = $data['payment_status'] === 'paid';

            $transaction = Transaction::create([
                'booking_source' => 'cashier',
                'guest_email' => ($data['guest_email'] ?? '') ?: null,
                'guest_phone' => ($data['guest_phone'] ?? '') ?: null,
                'input_by' => auth()->id(),
                'input_by_automatic' => false,
                'handled_by_automatic' => true,
                'user_id' => $member->id,
                'transactionable_type' => 'membership',
                'customer_name' => $data['customer_name'] ?? null,
                'amount' => (float) $package->price + (float) ($trainerPackage?->price ?? 0),
                'payment_method' => $data['payment_method'],
                'payment_status' => $paid ? 'fully_paid' : 'unpaid',
            ]);

            // Kasir boleh menentukan tanggal mulai sendiri; jika kosong, gunakan antrean global member.
            $start = ! empty($data['membership_start_date'])
                ? Carbon::parse($data['membership_start_date'])->startOfDay()
                : $this->nextPurchaseStartDate($member->id);

            $end = $start->copy()->addDays(max(1, (int) ($package->duration_days ?? 30)) - 1);

            UserMembership::create([
                'user_id' => $member->id,
                'transaction_id' => $transaction->id,
                'package_id' => $package->id,
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'status' => $paid ? 'active' : 'pending',
            ]);

            if ($trainerPackage && $trainer) {
                $trainerEnd = $start->copy()->addDays(max(1, (int) $trainerPackage->duration_days) - 1);
                MemberTrainerPackage::create([
                    'user_id' => $member->id,
                    'transaction_id' => $transaction->id,
                    'trainer_package_id' => $trainerPackage->id,
                    'trainer_id' => $trainer->id,
                    'sport_id' => $package->sport_id,
                    'start_date' => $start->toDateString(),
                    'expires_at' => $trainerEnd->toDateString(),
                    'total_sessions' => $trainerPackage->total_sessions,
                    'used_sessions' => 0,
                    'trainer_share_percentage' => $trainerPackage->trainer_share_percentage,
                    'status' => $paid ? 'active' : 'pending',
                ]);
            }
        });
    }

    /**
     * Ambil tanggal mulai berikutnya dari antrean global membership + trainer.
     * Semua paket aktif milik member diperhitungkan, lintas fasilitas.
     */
    private function nextPurchaseStartDate(int $userId, ?int $excludeMembershipId = null, ?int $excludeTrainerPurchaseId = null): \Carbon\CarbonInterface
    {
        $membershipEnd = UserMembership::query()
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->whereDate('end_date', '>=', today())
            ->when($excludeMembershipId, fn ($query) => $query->where('id', '!=', $excludeMembershipId))
            ->lockForUpdate()
            ->max('end_date');

        $trainerEnd = MemberTrainerPackage::query()
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->whereDate('expires_at', '>=', today())
            ->when($excludeTrainerPurchaseId, fn ($query) => $query->where('id', '!=', $excludeTrainerPurchaseId))
            ->lockForUpdate()
            ->max('expires_at');

        $latestEnd = collect([$membershipEnd, $trainerEnd])
            ->filter()
            ->map(fn ($date) => Carbon::parse($date))
            ->sort()
            ->last();

        return $latestEnd ? $latestEnd->copy()->addDay() : today();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function storeBooking(Package $package, array $data): void
    {
        if (empty($data['unit_id']) || empty($data['date']) || empty($data['start_time'])) {
            throw ValidationException::withMessages([
                'unit_id' => 'Unit, tanggal, dan jam wajib dipilih untuk paket sesi.',
            ]);
        }

        $package->loadMissing('sport');
        abort_unless($package->sport?->has_booking, 422, 'Booking untuk olahraga ini sedang dinonaktifkan.');
        $turnaround = max(0, (int) $package->sport->turnaround_minutes);
        $date = Carbon::parse($data['date']);
        $startMinutes = $this->toMinutes($data['start_time']);
        $durationMinutes = max(1, (int) $package->duration_minutes);
        $endMinutes = $startMinutes + $durationMinutes;
        $startTime = $this->toTime($startMinutes);
        $endTime = $this->toTime($endMinutes);

        $windows = BookingTimeSlot::query()
            ->where('sport_id', $package->sport_id)
            ->where('day', strtolower($date->englishDayOfWeek))
            ->where('is_active', true)
            ->get(['start_time', 'end_time', 'price']);
        $step = $durationMinutes + $turnaround;
        $validSlot = $windows->contains(function (BookingTimeSlot $window) use ($startMinutes, $endMinutes, $step) {
            $windowStart = $this->toMinutes((string) $window->start_time);
            $windowEnd = $this->toMinutes((string) $window->end_time);

            return $startMinutes >= $windowStart
                && ($startMinutes - $windowStart) % $step === 0
                && $endMinutes <= $windowEnd;
        });

        if (! $validSlot) {
            throw ValidationException::withMessages([
                'start_time' => 'Jam yang dipilih tidak sesuai Master Jam Booking. Silakan pilih slot yang tersedia.',
            ]);
        }

        if ($date->isToday() && $endMinutes <= (now()->hour * 60 + now()->minute)) {
            throw ValidationException::withMessages([
                'start_time' => 'Jam yang dipilih sudah lewat.',
            ]);
        }

        $dispatch = DB::transaction(function () use ($package, $data, $date, $startTime, $endTime, $startMinutes, $endMinutes, $turnaround, $durationMinutes): array {
            $court = \App\Models\Unit::query()
                ->lockForUpdate()
                ->whereKey($data['unit_id'])
                ->where('sport_id', $package->sport_id)
                ->where('status', 'available')
                ->firstOrFail();

            $conflict = $package->sport->booking_mode !== 'shared' && Booking::query()
                ->where('unit_id', $court->id)
                ->whereDate('date', $date->toDateString())
                ->whereNotIn('status', ['cancelled'])
                ->lockForUpdate()
                ->get(['start_time', 'end_time'])
                ->contains(fn (Booking $booking) => $this->windowsOverlap(
                    $startMinutes,
                    $endMinutes,
                    $this->toMinutes((string) $booking->start_time),
                    $this->toMinutes((string) $booking->end_time),
                    $turnaround,
                ));

            if ($conflict) {
                throw ValidationException::withMessages(['start_time' => 'Unit sudah terisi pada jam tersebut. Pilih jam atau unit lain.']);
            }

            $window = BookingTimeSlot::query()
                ->where('sport_id', $package->sport_id)
                ->where('day', strtolower($date->englishDayOfWeek))
                ->where('is_active', true)
                ->whereTime('start_time', '<=', $startTime)
                ->whereTime('end_time', '>=', $endTime)
                ->first();

            if (! $window) {
                throw ValidationException::withMessages(['start_time' => 'Jam booking tidak sesuai master jam operasional.']);
            }

            $amount = ((float) $window->price * ($durationMinutes / 60)) + (float) $court->price_adjustment;
            $paid = ($data['payment_status'] ?? 'paid') === 'paid';
            $booking = Booking::create([
                'guest_name' => $data['customer_name'] ?? 'Umum',
                'unit_id' => $court->id,
                'device_id' => Device::forUnit($court->id)?->id,
                'date' => $date->toDateString(),
                'start_time' => $startTime,
                'end_time' => $endTime,
                'status' => $paid ? 'confirmed' : 'pending',
            ]);

            $transaction = Transaction::create([
                'transactionable_type' => 'booking',
                'booking_source' => 'cashier',
                'guest_email' => ($data['guest_email'] ?? '') ?: null,
                'guest_phone' => ($data['guest_phone'] ?? '') ?: null,
                'input_by' => auth()->id(),
                'input_by_automatic' => false,
                'handled_by_automatic' => true,
                'guest_name' => $data['customer_name'] ?: 'Umum',
                'amount' => $amount,
                'invoice_number' => 'BK-'.str_pad((string) $booking->id, 6, '0', STR_PAD_LEFT),
                'booking_status' => $paid ? 'approved' : 'pending',
                'payment_method' => $data['payment_method'],
                'payment_status' => $paid ? 'fully_paid' : 'unpaid',
            ]);
            return [
                'booking_id' => (int) $booking->id,
                'device_id' => $booking->device_id ? (int) $booking->device_id : null,
                'transaction_id' => (int) $transaction->id,
                'invoice_number' => $transaction->invoice_number,
                'start_at' => $date->copy()->setTimeFromTimeString($startTime),
                'end_at' => $date->copy()->setTimeFromTimeString($endTime),
                'paid' => $paid,
            ];
        });

        if ($dispatch['paid'] && $dispatch['device_id']
            && $dispatch['start_at']->lessThanOrEqualTo(now())
            && $dispatch['end_at']->greaterThan(now())) {
            $device = Device::query()->find($dispatch['device_id']);

            if ($device && $device->connection_type === 'mqtt' && $device->status === 'active') {
                try {
                    app(MqttDevicePublisher::class)->publish($device, [
                        'action' => 'access',
                        'type' => 'booking',
                        'transaction_id' => $dispatch['transaction_id'],
                        'invoice_number' => $dispatch['invoice_number'],
                        'remaining_minutes' => (int) ceil(max(0, now()->diffInSeconds($dispatch['end_at'], false)) / 60),
                        'end_time' => $dispatch['end_at']->toIso8601String(),
                        'source' => 'cashier-booking',
                    ]);
                    Booking::query()->whereKey($dispatch['booking_id'])->whereNull('device_dispatched_at')
                        ->update(['device_dispatched_at' => now()]);
                } catch (\Throwable $exception) {
                    report($exception);
                }
            }
        }
    }

    /**
     * Store a walk-in booking directly from sport, court, date, time and duration.
     * No package record is involved; pricing comes from BookingTimeSlot.
     *
     * @param  array<string, mixed>  $data
     */
    private function storeCashierBooking(Sport $sport, array $data): void
    {
        abort_unless($sport->status === 'active' && $sport->has_booking, 422, 'Booking untuk olahraga ini sedang dinonaktifkan.');

        $selectedSlots = collect($data['selected_slots'] ?? []);
        if (empty($data['unit_id']) || empty($data['date']) || $selectedSlots->isEmpty()) {
            throw ValidationException::withMessages(['unit_id' => 'Pilih minimal satu slot jam dan tipe unit.']);
        }

        $selectedSlots = $selectedSlots
            ->sortBy('start_time')
            ->values();

        $date = Carbon::parse($data['date']);
        $turnaround = max(1, (int) $sport->turnaround_minutes);
        $slotDuration = 60;
        $step = $slotDuration + $turnaround;
        $startMinutes = $this->toMinutes($selectedSlots->first()['start_time']);
        $endMinutes = $this->toMinutes($selectedSlots->last()['end_time']);

        if ($date->isToday() && $endMinutes <= (now()->hour * 60 + now()->minute)) {
            throw ValidationException::withMessages(['start_time' => 'Jam yang dipilih sudah lewat.']);
        }

        $windows = BookingTimeSlot::query()
            ->where('sport_id', $sport->id)
            ->where('day', strtolower($date->englishDayOfWeek))
            ->where('is_active', true)
            ->get();

        $slotPrices = [];
        $validSlotStarts = [];

        // Build the real sequence of one-hour slots from the active master schedule.
        foreach ($windows as $window) {
            $windowStart = $this->toMinutes((string) $window->start_time);
            $windowEnd = $this->toMinutes((string) $window->end_time);

            for ($cursor = $windowStart; $cursor + $slotDuration <= $windowEnd; $cursor += $step) {
                $validSlotStarts[] = $cursor;
            }
        }

        $validSlotStarts = array_values(array_unique($validSlotStarts));
        sort($validSlotStarts);

        $selectedIndexes = [];
        foreach ($selectedSlots as $slot) {
            $slotStart = $this->toMinutes((string) $slot['start_time']);
            $slotEnd = $this->toMinutes((string) $slot['end_time']);

            if ($slotEnd - $slotStart !== $slotDuration) {
                throw ValidationException::withMessages([
                    'selected_slots' => 'Setiap slot booking harus berdurasi 1 jam.',
                ]);
            }

            $slotIndex = array_search($slotStart, $validSlotStarts, true);
            if ($slotIndex === false) {
                throw ValidationException::withMessages([
                    'selected_slots' => 'Ada slot yang tidak sesuai Master Jam Booking.',
                ]);
            }

            $window = $windows->first(function (BookingTimeSlot $window) use ($slotStart, $slotEnd) {
                $windowStart = $this->toMinutes((string) $window->start_time);
                $windowEnd = $this->toMinutes((string) $window->end_time);

                return $slotStart >= $windowStart && $slotEnd <= $windowEnd;
            });

            if (! $window) {
                throw ValidationException::withMessages([
                    'selected_slots' => 'Ada slot yang tidak sesuai Master Jam Booking.',
                ]);
            }

            $selectedIndexes[] = $slotIndex;
            $slotPrices[] = (float) $window->price;
        }

        // Slots must be adjacent in the actual master-slot sequence.
        for ($index = 1; $index < count($selectedIndexes); $index++) {
            if ($selectedIndexes[$index] !== $selectedIndexes[$index - 1] + 1) {
                throw ValidationException::withMessages([
                    'selected_slots' => 'Pilih slot yang berurutan tanpa melewati jeda antar-slot.',
                ]);
            }
        }

        $dispatch = DB::transaction(function () use ($sport, $data, $date, $startMinutes, $endMinutes, $turnaround, $slotPrices): array {
            $court = \App\Models\Unit::query()
                ->lockForUpdate()
                ->whereKey($data['unit_id'])
                ->where('sport_id', $sport->id)
                ->where('status', 'available')
                ->firstOrFail();

            $conflict = $sport->booking_mode !== 'shared' && Booking::query()
                ->where('unit_id', $court->id)
                ->whereDate('date', $date->toDateString())
                ->whereNotIn('status', ['cancelled'])
                ->lockForUpdate()
                ->get(['start_time', 'end_time'])
                ->contains(fn (Booking $booking) => $this->windowsOverlap(
                    $startMinutes,
                    $endMinutes,
                    $this->toMinutes((string) $booking->start_time),
                    $this->toMinutes((string) $booking->end_time),
                    $turnaround,
                ));

            if ($conflict) {
                throw ValidationException::withMessages(['start_time' => 'Unit sudah terisi pada rentang jam tersebut. Pilih slot atau unit lain.']);
            }

            $isFree = (bool) ($data['is_free'] ?? false);
            $paid = $isFree || ($data['payment_status'] ?? 'paid') === 'paid';
            $booking = Booking::create([
                'guest_name' => $data['customer_name'] ?: 'Umum',
                'unit_id' => $court->id,
                'device_id' => Device::forUnit($court->id)?->id,
                'date' => $date->toDateString(),
                'start_time' => $this->toTime($startMinutes),
                'end_time' => $this->toTime($endMinutes),
                'status' => $paid ? 'confirmed' : 'pending',
            ]);

            $amount = $isFree ? 0 : array_sum($slotPrices) + (float) $court->price_adjustment;
            $transaction = Transaction::create([
                'transactionable_type' => 'booking',
                'booking_source' => 'cashier',
                'guest_email' => ($data['guest_email'] ?? '') ?: null,
                'guest_phone' => ($data['guest_phone'] ?? '') ?: null,
                'input_by' => auth()->id(),
                'input_by_automatic' => false,
                'handled_by' => $isFree ? auth()->id() : null,
                'handled_by_automatic' => ! $isFree,
                'guest_name' => $data['customer_name'] ?: 'Umum',
                'amount' => $amount,
                'is_free' => $isFree,
                'free_reason' => $isFree ? trim((string) $data['free_reason']) : null,
                'invoice_number' => 'BK-'.str_pad((string) $booking->id, 6, '0', STR_PAD_LEFT),
                'booking_status' => $paid ? 'approved' : 'pending',
                'payment_method' => $isFree ? 'cash' : $data['payment_method'],
                'payment_status' => $paid ? 'fully_paid' : 'unpaid',
                'payment_review_status' => $isFree ? 'accepted' : null,
                'paid_amount' => $isFree ? 0 : null,
            ]);
            return [
                'booking_id' => (int) $booking->id,
                'device_id' => $booking->device_id ? (int) $booking->device_id : null,
                'transaction_id' => (int) $transaction->id,
                'invoice_number' => $transaction->invoice_number,
                'start_at' => $date->copy()->setTimeFromTimeString($this->toTime($startMinutes)),
                'end_at' => $date->copy()->setTimeFromTimeString($this->toTime($endMinutes)),
                'paid' => $paid && ! $isFree,
            ];
        });

        if ($dispatch['paid'] && $dispatch['device_id']
            && $dispatch['start_at']->lessThanOrEqualTo(now())
            && $dispatch['end_at']->greaterThan(now())) {
            $device = Device::query()->find($dispatch['device_id']);

            if ($device && $device->connection_type === 'mqtt' && $device->status === 'active') {
                try {
                    app(MqttDevicePublisher::class)->publish($device, [
                        'action' => 'access',
                        'transaction_id' => $dispatch['transaction_id'],
                        'invoice_number' => $dispatch['invoice_number'],
                        'remaining_minutes' => (int) ceil(max(0, now()->diffInSeconds($dispatch['end_at'], false)) / 60),
                        'end_time' => $dispatch['end_at']->toIso8601String(),
                        'source' => 'cashier-booking',
                    ]);
                    Booking::query()->whereKey($dispatch['booking_id'])->whereNull('device_dispatched_at')
                        ->update(['device_dispatched_at' => now()]);
                } catch (\Throwable $exception) {
                    report($exception);
                }
            }
        }
    }

    private function windowsOverlap(int $start, int $end, int $otherStart, int $otherEnd, int $turnaround): bool
    {
        return $start < ($otherEnd + $turnaround) && ($end + $turnaround) > $otherStart;
    }

    private function toMinutes(string $time): int
    {
        [$hours, $minutes] = array_pad(explode(':', $time), 2, '0');

        return ((int) $hours) * 60 + (int) $minutes;
    }

    private function toTime(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60) % 24, $minutes % 60);
    }

    private function ruleLabel($rule): string
    {
        $day = match ($rule->day_type) {
            'weekday' => 'Weekday',
            'weekend' => 'Weekend',
            default => 'Semua hari',
        };

        $time = $rule->start_time && $rule->end_time
            ? substr((string) $rule->start_time, 0, 5).'–'.substr((string) $rule->end_time, 0, 5)
            : 'Seharian';

        return $day.' · '.$time;
    }
}
