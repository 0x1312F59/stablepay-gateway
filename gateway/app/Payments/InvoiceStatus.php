<?php

namespace App\Payments;

enum InvoiceStatus: string
{
    case Pending = 'pending';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case Overpaid = 'overpaid';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    /** Still waiting for (the rest of) the payment. */
    public function isOpen(): bool
    {
        return $this === self::Pending || $this === self::PartiallyPaid;
    }

    public function isSettled(): bool
    {
        return $this === self::Paid || $this === self::Overpaid;
    }
}
