<?php

declare(strict_types=1);

namespace WorldCash\Resource;

/**
 * @phpstan-type KycStatus 'not_started'|'pending'|'approved'|'rejected'
 * @phpstan-type KycDocument array{
 *     id: string,
 *     type: 'id_card'|'passport'|'driver_license'|'selfie'|'proof_of_address'|'tax_document',
 *     status: KycStatus,
 *     submitted: string,
 *     reviewed: ?string
 * }
 * @phpstan-type KycCheck array{
 *     id: string,
 *     object: 'kyc_check',
 *     livemode: bool,
 *     account_id: string,
 *     account_type: 'personal'|'business',
 *     status: KycStatus,
 *     can_move_money: bool,
 *     documents: list<KycDocument>,
 *     decided: ?string
 * }
 */
final class Kyc extends AbstractResource
{
    /**
     * Identity verification status of the account behind the API key. "can_move_money" is true
     * once the account is approved and can send live payments.
     *
     * @param array<string, mixed> $opts
     *
     * @return KycCheck
     */
    public function retrieve(array $opts = []): array
    {
        return $this->sendGet('/kyc', null, $opts);
    }
}
