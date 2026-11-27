<?php

use App\Webhooks\Signature;

$body = '{"id":"evt_1","type":"invoice.paid"}';

it('verifies a signature it produced', function () use ($body) {
    $header = Signature::header('whsec_secret', 1_800_000_000, $body);
    expect(Signature::verify('whsec_secret', $header, $body, 1_800_000_010))->toBeTrue();
});

it('rejects tampering, the wrong secret, replays and garbage', function () use ($body) {
    $header = Signature::header('whsec_secret', 1_800_000_000, $body);
    expect(Signature::verify('whsec_secret', $header, $body.' ', 1_800_000_000))->toBeFalse()
        ->and(Signature::verify('whsec_other', $header, $body, 1_800_000_000))->toBeFalse()
        ->and(Signature::verify('whsec_secret', $header, $body, 1_800_000_000 + 301))->toBeFalse()
        ->and(Signature::verify('whsec_secret', 'v1=abc', $body, 1_800_000_000))->toBeFalse()
        ->and(Signature::verify('whsec_secret', '', $body, 1_800_000_000))->toBeFalse();
});
