<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Services\InvoiceNumberService;

class Transaction extends Model
{
    protected $fillable = [
        'user_id',
        'guest_name',
        'guest_email',
        'guest_phone',
        'customer_name',
        'amount',
        'total_amount',
        'invoice_number',
        'booking_id',
        'booking_code',
        'payment_method',
        'payment_status',
        'payment_review_status',
        'paid_amount',
        'booking_status',
        'transactionable_type',
        'booking_source',
        'input_by',
        'input_by_automatic',
        'handled_by',
        'handled_by_automatic',
        'is_free',
        'free_reason',
        'cancelled_at',
        'qris_url',
        'qris_expiry_at',
        'midtrans_transaction_id',
        'midtrans_transaction_status',
        'midtrans_environment',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'cancelled_at' => 'datetime',
            'qris_expiry_at' => 'datetime',
            'input_by_automatic' => 'boolean',
            'handled_by_automatic' => 'boolean',
            'is_free' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Transaction $transaction) {
            $transaction->invoice_number ??= app(InvoiceNumberService::class)->generate((string) ($transaction->transactionable_type ?? 'booking'));

            if ($transaction->payment_status === 'paid') {
                $transaction->payment_status = 'fully_paid';
            } elseif ($transaction->payment_status === 'pending') {
                $transaction->payment_status = 'unpaid';
            }

            if ($transaction->payment_review_status === null) {
                $transaction->payment_review_status = in_array($transaction->payment_status, ['fully_paid', 'paid'], true)
                    ? 'accepted'
                    : 'pending';
            }

            if ($transaction->paid_amount === null) {
                $transaction->paid_amount = in_array($transaction->payment_status, ['fully_paid', 'paid'], true)
                    ? ($transaction->total_amount ?? $transaction->amount ?? 0)
                    : 0;
            }
        });
    }

    public function setAmountAttribute(mixed $value): void
    {
        $this->attributes['total_amount'] = $value;
    }

    public function getAmountAttribute(): mixed
    {
        return $this->attributes['total_amount'] ?? null;
    }

    public function setCustomerNameAttribute(?string $value): void
    {
        $this->attributes['guest_name'] = $value;
    }

    public function getCustomerNameAttribute(): ?string
    {
        return $this->attributes['guest_name'] ?? null;
    }

    public function setBookingCodeAttribute(?string $value): void
    {
        $this->attributes['invoice_number'] = $value;
    }

    public function getBookingCodeAttribute(): ?string
    {
        return $this->attributes['invoice_number'] ?? null;
    }

    public function midtransOrderId(): string
    {
        return app(\App\Services\MidtransOrderIdService::class)->fromInvoice((string) $this->invoice_number);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function inputBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'input_by');
    }

    public function handledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function sessionParticipants(): HasMany
    {
        return $this->hasMany(SessionParticipant::class, 'transaction_id');
    }
}
