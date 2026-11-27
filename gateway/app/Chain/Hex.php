<?php

namespace App\Chain;

use InvalidArgumentException;
use kornrunner\Keccak;

/** Conversions between Ethereum's hex encodings and PHP strings. */
final class Hex
{
    public static function keccak(string $binaryOrText): string
    {
        return '0x'.Keccak::hash($binaryOrText, 256);
    }

    /** First four bytes of keccak256 of a function signature. */
    public static function selector(string $signature): string
    {
        return substr(self::keccak($signature), 0, 10);
    }

    public static function strip(string $hex): string
    {
        return str_starts_with($hex, '0x') ? substr($hex, 2) : $hex;
    }

    public static function isAddress(string $value): bool
    {
        return (bool) preg_match('/^0x[0-9a-fA-F]{40}$/', $value);
    }

    public static function address(string $value): string
    {
        if (! self::isAddress($value)) {
            throw new InvalidArgumentException("not an address: {$value}");
        }

        return strtolower($value);
    }

    /** Address from the last 20 bytes of a 32-byte word (as in indexed event topics). */
    public static function addressFromWord(string $word): string
    {
        return '0x'.substr(self::strip($word), -40);
    }

    /** Hex quantity to a decimal string, exact for any uint256. */
    public static function toDecimal(string $hex): string
    {
        $digits = ltrim(self::strip($hex), '0');

        return $digits === '' ? '0' : gmp_strval(gmp_init($digits, 16), 10);
    }

    public static function toInt(string $hex): int
    {
        return (int) self::toDecimal($hex);
    }

    public static function fromInt(int|string $value): string
    {
        return '0x'.gmp_strval(gmp_init((string) $value, 10), 16);
    }

    /** ABI encoding of one static argument as a 32-byte word. */
    public static function word(string $value, string $type): string
    {
        return match ($type) {
            'address' => str_pad(self::strip(self::address($value)), 64, '0', STR_PAD_LEFT),
            'bytes32' => str_pad(self::strip($value), 64, '0', STR_PAD_RIGHT),
            'uint256' => str_pad(gmp_strval(gmp_init($value, 10), 16), 64, '0', STR_PAD_LEFT),
            default => throw new InvalidArgumentException("unsupported ABI type {$type}"),
        };
    }

    /** Calldata for a function with static arguments, e.g. encode('sweep(address,bytes32,address)', [...]). */
    public static function encodeCall(string $signature, array $args): string
    {
        preg_match('/\((.*)\)/', $signature, $match);
        $types = $match[1] === '' ? [] : explode(',', $match[1]);
        $data = self::selector($signature);
        foreach ($types as $i => $type) {
            $data .= self::word((string) $args[$i], $type);
        }

        return $data;
    }
}
