<?php

declare(strict_types=1);

namespace WorldCash\Resource;

final class WebhookDeliveries extends AbstractResource
{
    /**
     * Sends the event of a past delivery again, now.
     *
     * @param array<string, mixed> $opts
     *
     * @return array<string, mixed>
     */
    public function redeliver(string $id, array $opts = []): array
    {
        return $this->sendPost('/webhook_deliveries/' . self::id($id) . '/redeliver', [], $opts);
    }
}
