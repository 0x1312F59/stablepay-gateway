<?php

namespace App\Payments;

final readonly class Evaluation
{
    /** @param  list<string>  $events  webhook event types to emit, in order */
    public function __construct(public InvoiceStatus $status, public array $events) {}
}
