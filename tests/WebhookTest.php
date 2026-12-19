<?php

declare(strict_types=1);

namespace WorldCash\Tests;

use PHPUnit\Framework\TestCase;
use WorldCash\Exception\SignatureVerificationException;
use WorldCash\Exception\WorldCashException;
use WorldCash\Webhook;

final class WebhookTest extends TestCase
{
    private const SECRET = 'whsec_0123456789abcdef';
    private const T = 1767225600;

    private static function payload(): string
    {
        return json_encode([
            'id' => 'evt_1',
            'object' => 'event',
            'type' => 'p2p.received',
            'api_version' => '2026-12-19',
            'created' => 1767225600,
            'livemode' => true,
            'data' => ['id' => 'tr_1'],
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * Same algorithm the World Cash servers use: HMAC-SHA256 over "<t>.<raw body>", hex.
     */
    private static function sign(int $t, ?string $body = null, string $key = self::SECRET): string
    {
        return hash_hmac('sha256', $t . '.' . ($body ?? self::payload()), $key);
    }

    private static function header(): string
    {
        return 't=' . self::T . ',v1=' . self::sign(self::T);
    }

    /**
     * @param callable(): mixed $fn
     */
    private function assertRejects(callable $fn, string $messagePart): void
    {
        try {
            $fn();
            $this->fail('Expected SignatureVerificationException');
        } catch (SignatureVerificationException $e) {
            $this->assertStringContainsString($messagePart, $e->getMessage());
            $this->assertSame('signature_verification_error', $e->getErrorType());
            $this->assertInstanceOf(WorldCashException::class, $e);
        }
    }

    public function testConstructEventVerifiesAndParsesAValidSignature(): void
    {
        $event = Webhook::constructEvent(self::payload(), self::header(), self::SECRET, 300, self::T + 10);
        $this->assertSame('p2p.received', $event['type']);
        $this->assertSame('tr_1', $event['data']['id']);
    }

    public function testAcceptsAnyMatchingV1Entry(): void
    {
        $header = 't=' . self::T . ',v1=' . str_repeat('0', 64) . ',v1=' . self::sign(self::T);
        $this->assertTrue(Webhook::verifySignature(self::payload(), $header, self::SECRET, 300, self::T));
    }

    public function testToleratesSpacesInTheHeader(): void
    {
        $header = 't=' . self::T . ', v1=' . self::sign(self::T);
        $this->assertTrue(Webhook::verifySignature(self::payload(), $header, self::SECRET, 300, self::T));
    }

    public function testRejectsATamperedBodyAWrongSecretAndAMalformedHeader(): void
    {
        $payload = self::payload();
        $header = self::header();
        $this->assertRejects(static fn () => Webhook::constructEvent($payload . ' ', $header, self::SECRET, 300, self::T), 'No signature matches');
        $this->assertRejects(static fn () => Webhook::constructEvent($payload, $header, 'whsec_other', 300, self::T), 'No signature matches');
        $this->assertRejects(static fn () => Webhook::constructEvent($payload, 'v1=abc', self::SECRET, 300, self::T), 'Malformed');
        $this->assertRejects(static fn () => Webhook::constructEvent($payload, 't=' . self::T, self::SECRET, 300, self::T), 'Malformed');
        $this->assertRejects(static fn () => Webhook::constructEvent($payload, 't=abc,v1=def', self::SECRET, 300, self::T), 'Malformed');
        $this->assertRejects(static fn () => Webhook::constructEvent($payload, null, self::SECRET, 300, self::T), 'Missing WorldCash-Signature header');
        $this->assertRejects(static fn () => Webhook::constructEvent($payload, '', self::SECRET, 300, self::T), 'Missing');
        $this->assertRejects(static fn () => Webhook::constructEvent($payload, $header, '', 300, self::T), 'secret is empty');
    }

    public function testEnforcesTheTimestampTolerance(): void
    {
        $payload = self::payload();
        $header = self::header();
        $this->assertRejects(static fn () => Webhook::constructEvent($payload, $header, self::SECRET, 300, self::T + 301), 'tolerance');
        $this->assertRejects(static fn () => Webhook::constructEvent($payload, $header, self::SECRET, 300, self::T - 301), 'tolerance');
        $this->assertRejects(static fn () => Webhook::constructEvent($payload, $header, self::SECRET, 60, self::T + 61), 'tolerance');
        $this->assertSame('evt_1', Webhook::constructEvent($payload, $header, self::SECRET, 300, self::T + 300)['id']);
        $this->assertSame('evt_1', Webhook::constructEvent($payload, $header, self::SECRET, 0, self::T + 10000)['id']);
    }

    public function testRejectsAPayloadThatIsNotJson(): void
    {
        $body = 'not json';
        $header = 't=' . self::T . ',v1=' . self::sign(self::T, $body);
        $this->assertRejects(static fn () => Webhook::constructEvent($body, $header, self::SECRET, 300, self::T), 'not valid JSON');
    }

    public function testGenerateTestHeaderProducesAHeaderTheVerifierAccepts(): void
    {
        $header = Webhook::generateTestHeader(self::payload(), self::SECRET, self::T);
        $this->assertSame(self::header(), $header);
        $this->assertTrue(Webhook::verifySignature(self::payload(), $header, self::SECRET, 300, self::T));
        $fresh = Webhook::generateTestHeader(self::payload(), self::SECRET);
        $this->assertTrue(Webhook::verifySignature(self::payload(), $fresh, self::SECRET));
    }

    public function testParsesTheSignatureHeader(): void
    {
        $parsed = Webhook::parseSignatureHeader('t=1767225600,v1=abc,v1=def,v0=old');
        $this->assertSame(1767225600, $parsed['timestamp']);
        $this->assertSame(['abc', 'def'], $parsed['signatures']);
    }
}
