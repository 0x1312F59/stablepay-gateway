<?php

use App\Chain\Hex;
use App\Chain\Signer;
use Tests\Support\FakeChain;

it('encodes transfer calls with the standard selector and padding', function () {
    $data = Hex::encodeCall('transfer(address,uint256)', ['0x976EA74026E726554dB657fA54763abd0C3a0aa9', '25500000']);
    expect(substr($data, 0, 10))->toBe('0xa9059cbb')
        ->and(strlen($data))->toBe(10 + 128)
        ->and(substr($data, 10, 64))->toBe(str_pad('976ea74026e726554db657fa54763abd0c3a0aa9', 64, '0', STR_PAD_LEFT))
        ->and(Hex::toDecimal('0x'.substr($data, 74)))->toBe('25500000');
});

it('decodes quantities and topics exactly', function () {
    expect(Hex::toDecimal('0xffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffff'))
        ->toBe('115792089237316195423570985008687907853269984665640564039457584007913129639935')
        ->and(Hex::toDecimal('0x0'))->toBe('0')
        ->and(Hex::addressFromWord('0x000000000000000000000000976ea74026e726554db657fa54763abd0c3a0aa9'))
        ->toBe('0x976ea74026e726554db657fa54763abd0c3a0aa9');
});

it('derives the address of a private key', function () {
    // Anvil development account 0, a public test key.
    $signer = new Signer(new FakeChain, '0xac0974bec39a17e36ba4a6b4d238ff944bacb478cbed5efcae784d7bf4f2ff80');
    expect($signer->address())->toBe('0xf39fd6e51aad88f6f4ce6ab8827279cfffb92266');
});
