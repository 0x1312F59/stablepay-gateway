<?php

namespace App\Payments;

use DateTimeInterface;

/**
 * Decides an invoice's status and the webhook events to send, from what has been received.
 *
 * Only confirmed amounts can settle an invoice. Unconfirmed ("pending") amounts are shown to
 * the customer and hold off expiry, because the customer paid in time and is waiting for
 * blocks; but they never mark an invoice paid, so a reorganisation can at most undo a
 * "payment detected" notice, never a "paid" one.
 */
final class InvoiceEvaluator
{
    public function evaluate(
        InvoiceStatus $status,
        string $amount,
        string $previouslyConfirmed,
        string $previouslySeen,
        string $confirmed,
        string $pending,
        DateTimeInterface $expiresAt,
        DateTimeInterface $now,
    ): Evaluation {
        $seen = Amount::add($confirmed, $pending);
        $events = [];
        if (! Amount::isPositive($previouslySeen) && Amount::isPositive($seen)) {
            $events[] = 'invoice.payment_detected';
        }

        $confirmedMore = Amount::compare($confirmed, $previouslyConfirmed) > 0;

        if ($status->isOpen()) {
            if (Amount::compare($confirmed, $amount) >= 0) {
                $settled = Amount::compare($confirmed, $amount) === 0 ? InvoiceStatus::Paid : InvoiceStatus::Overpaid;

                return new Evaluation($settled, [...$events, 'invoice.'.$settled->value]);
            }
            if ($now > $expiresAt && ! Amount::isPositive($pending)) {
                return new Evaluation(InvoiceStatus::Expired, [...$events, 'invoice.expired']);
            }
            if ($confirmedMore) {
                return new Evaluation(InvoiceStatus::PartiallyPaid, [...$events, 'invoice.partially_paid']);
            }

            return new Evaluation($status, $events);
        }

        if ($status === InvoiceStatus::Paid && Amount::compare($confirmed, $amount) > 0) {
            return new Evaluation(InvoiceStatus::Overpaid, [...$events, 'invoice.overpaid']);
        }
        if (($status === InvoiceStatus::Expired || $status === InvoiceStatus::Cancelled) && $confirmedMore) {
            // Money arrived after the merchant stopped expecting it: report it, settle nothing.
            return new Evaluation($status, [...$events, 'invoice.late_payment']);
        }

        return new Evaluation($status, $events);
    }
}
