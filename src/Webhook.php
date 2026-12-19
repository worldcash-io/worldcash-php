<?php

declare(strict_types=1);

namespace WorldCash;

use WorldCash\Exception\SignatureVerificationException;

/**
 * Verifies the WorldCash-Signature header of webhook requests.
 *
 * The header looks like `t=1767225600,v1=5257a869...`. `v1` is the hex HMAC-SHA256 of
 * `"<t>.<raw body>"` keyed with the endpoint's signing secret (`whsec_...`). During a secret
 * rotation the header may carry several `v1` entries; any one of them may match.
 */
final class Webhook
{
    public const SIGNATURE_HEADER = 'WorldCash-Signature';
    public const DEFAULT_TOLERANCE = 300;

    /**
     * HMAC-SHA256 of "<timestamp>.<payload>" with the endpoint secret, hex encoded.
     */
    public static function computeSignature(string $payload, string $secret, int|float|string $timestamp): string
    {
        return hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
    }

    /**
     * Parses `t=1700000000,v1=abc,v1=def`.
     *
     * @return array{timestamp: int|float|null, signatures: list<string>}
     */
    public static function parseSignatureHeader(?string $header): array
    {
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', (string) $header) as $part) {
            $index = strpos($part, '=');
            if ($index === false || $index === 0) {
                continue;
            }
            $key = trim(substr($part, 0, $index));
            $value = trim(substr($part, $index + 1));
            if ($key === 't') {
                $timestamp = is_numeric($value) ? $value + 0 : null;
                if (is_float($timestamp) && !is_finite($timestamp)) {
                    $timestamp = null;
                }
            } elseif ($key === 'v1' && $value !== '') {
                $signatures[] = $value;
            }
        }

        return ['timestamp' => $timestamp, 'signatures' => $signatures];
    }

    /**
     * Checks the signature against the raw request body and returns true.
     *
     * @param string $payload The raw, unparsed request body.
     * @param string|null $sigHeader The WorldCash-Signature header.
     * @param int $tolerance Maximum age of the signature in seconds; 0 disables the check.
     * @param int|null $now Current Unix time, for tests.
     *
     * @throws SignatureVerificationException On a missing or malformed header, a timestamp
     *     outside the tolerance or a signature mismatch.
     */
    public static function verifySignature(
        string $payload,
        ?string $sigHeader,
        string $secret,
        int $tolerance = self::DEFAULT_TOLERANCE,
        ?int $now = null,
    ): bool {
        if ($secret === '') {
            throw new SignatureVerificationException('The webhook signing secret is empty');
        }
        if ($sigHeader === null || $sigHeader === '') {
            throw new SignatureVerificationException('Missing ' . self::SIGNATURE_HEADER . ' header');
        }
        $parsed = self::parseSignatureHeader($sigHeader);
        $timestamp = $parsed['timestamp'];
        if ($timestamp === null || $parsed['signatures'] === []) {
            throw new SignatureVerificationException('Malformed ' . self::SIGNATURE_HEADER . ' header');
        }
        $now ??= time();
        if ($tolerance > 0 && abs($now - $timestamp) > $tolerance) {
            throw new SignatureVerificationException('The signature timestamp is outside the tolerance window');
        }
        $expected = self::computeSignature($payload, $secret, $timestamp);
        $matched = false;
        foreach ($parsed['signatures'] as $signature) {
            if (hash_equals($expected, $signature)) {
                $matched = true;
            }
        }
        if (!$matched) {
            throw new SignatureVerificationException('No signature matches the expected signature for the payload');
        }

        return true;
    }

    /**
     * Verifies the signature and returns the decoded event. Pass the raw, unparsed request body.
     *
     * @return array<string, mixed>
     *
     * @throws SignatureVerificationException
     */
    public static function constructEvent(
        string $payload,
        ?string $sigHeader,
        string $secret,
        int $tolerance = self::DEFAULT_TOLERANCE,
        ?int $now = null,
    ): array {
        self::verifySignature($payload, $sigHeader, $secret, $tolerance, $now);
        try {
            $event = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new SignatureVerificationException('The webhook payload is not valid JSON', $e);
        }
        if (!is_array($event)) {
            throw new SignatureVerificationException('The webhook payload is not valid JSON');
        }

        return $event;
    }

    /**
     * Builds a valid signature header for a payload, e.g. to test your webhook handler.
     */
    public static function generateTestHeader(string $payload, string $secret, ?int $timestamp = null): string
    {
        $timestamp ??= time();

        return 't=' . $timestamp . ',v1=' . self::computeSignature($payload, $secret, $timestamp);
    }
}
