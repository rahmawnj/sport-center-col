<?php

namespace App\Services;

use InvalidArgumentException;

class MidtransOrderIdService
{
    public function fromInvoice(string $invoiceNumber): string
    {
        $orderId = str_replace('/', '-', $invoiceNumber);

        if (strlen($orderId) > 50 || ! preg_match('/^[A-Za-z0-9._~-]+$/', $orderId)) {
            throw new InvalidArgumentException('Invoice number cannot be used as a valid Midtrans order_id.');
        }

        return $orderId;
    }

    public function toInvoice(string $orderId): string
    {
        return preg_replace('/^INV-/', 'INV/', $orderId, 1) ?? $orderId;
    }
}
