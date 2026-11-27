<?php

use App\Payments\InvoiceEvaluator;
use App\Payments\InvoiceStatus as S;
use Carbon\CarbonImmutable;

$expires = CarbonImmutable::parse('2026-11-28 12:00:00');
$before = $expires->subMinute();
$after = $expires->addMinute();

it('moves invoices through their lifecycle', function (S $status, string $prevConfirmed, string $prevSeen, string $confirmed, string $pending, CarbonImmutable $now, S $expected, array $events) use ($expires) {
    $result = (new InvoiceEvaluator)->evaluate($status, '100', $prevConfirmed, $prevSeen, $confirmed, $pending, $expires, $now);
    expect($result->status)->toBe($expected)->and($result->events)->toBe($events);
})->with([
    'nothing yet' => [S::Pending, '0', '0', '0', '0', $before, S::Pending, []],
    'payment seen, unconfirmed' => [S::Pending, '0', '0', '0', '100', $before, S::Pending, ['invoice.payment_detected']],
    'confirmed in full' => [S::Pending, '0', '100', '100', '0', $before, S::Paid, ['invoice.paid']],
    'detected and confirmed at once' => [S::Pending, '0', '0', '100', '0', $before, S::Paid, ['invoice.payment_detected', 'invoice.paid']],
    'confirmed partly' => [S::Pending, '0', '40', '40', '0', $before, S::PartiallyPaid, ['invoice.partially_paid']],
    'rest arrives' => [S::PartiallyPaid, '40', '40', '100', '0', $before, S::Paid, ['invoice.paid']],
    'too much' => [S::Pending, '0', '0', '130', '0', $before, S::Overpaid, ['invoice.payment_detected', 'invoice.overpaid']],
    'expires unpaid' => [S::Pending, '0', '0', '0', '0', $after, S::Expired, ['invoice.expired']],
    'expires partly paid' => [S::PartiallyPaid, '40', '40', '40', '0', $after, S::Expired, ['invoice.expired']],
    'confirming payment holds expiry' => [S::Pending, '0', '100', '0', '100', $after, S::Pending, []],
    'paid late, still confirms' => [S::Pending, '0', '100', '100', '0', $after, S::Paid, ['invoice.paid']],
    'extra payment after paid' => [S::Paid, '100', '100', '120', '0', $before, S::Overpaid, ['invoice.overpaid']],
    'payment after expiry' => [S::Expired, '0', '0', '100', '0', $after, S::Expired, ['invoice.payment_detected', 'invoice.late_payment']],
    'payment after cancel' => [S::Cancelled, '0', '50', '50', '0', $before, S::Cancelled, ['invoice.late_payment']],
    'reorg removed unconfirmed payment' => [S::Pending, '0', '100', '0', '0', $before, S::Pending, []],
]);
