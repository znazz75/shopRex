<?php

namespace ShopRex\Payment;

/** Answer of a provider to a refund. Without a clear answer $status is "pending": the money may have moved. */
final class RefundResult
{
    private function __construct(public readonly string $status, public readonly ?string $providerId = null, public readonly string $message = '')
    {
    }

    /** The provider has sent the money back. $providerId is its number for the refund. */
    public static function completed(string $providerId): self
    {
        return new self('completed', $providerId);
    }

    /** The provider refused, or couldn't be reached. $message explains why, for the staff. */
    public static function failed(string $message): self
    {
        return new self('failed', null, mb_substr($message, 0, 250));
    }

    /** Decides by the HTTP status: only a clear "no" counts as failed. */
    public static function refused(int $httpStatus, string $message): self
    {
        $clear = $httpStatus >= 400 && $httpStatus < 500 && !in_array($httpStatus, [408, 409, 425, 429], true);
        return $clear ? self::failed($message ?: "HTTP $httpStatus") : new self('pending');
    }
}
