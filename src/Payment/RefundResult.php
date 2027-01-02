<?php

namespace ShopRex\Payment;

/** Answer of a provider to a refund. Without a clear answer $status is "pending": the money may have moved. */
final class RefundResult
{
    /**
     * Private, so that an answer can only be made with the functions below. Their names say what it
     * means.
     *
     * @param string      $status     "completed", "pending" or "failed"
     * @param string|null $providerId The provider's id of the refund, null if there is none
     * @param string      $message    The provider's explanation
     */
    private function __construct(public readonly string $status, public readonly ?string $providerId = null, public readonly string $message = '')
    {
    }

    /**
     * The provider has sent the money back. $providerId is its number for the refund.
     *
     * @param string $providerId The provider's id of the refund
     * @return self
     */
    public static function completed(string $providerId): self
    {
        return new self('completed', $providerId);
    }

    /**
     * The provider refused, or couldn't be reached. $message explains why, for the staff.
     *
     * @param string $message The provider's explanation
     * @return self
     */
    public static function failed(string $message): self
    {
        return new self('failed', null, mb_substr($message, 0, 250));
    }

    /**
     * Decides by the HTTP status: only a clear "no" counts as failed.
     *
     * @param int    $httpStatus Status of the answer, 0 for none
     * @param string $message    The provider's explanation
     * @return self
     */
    public static function refused(int $httpStatus, string $message): self
    {
        $clear = $httpStatus >= 400 && $httpStatus < 500 && !in_array($httpStatus, [408, 409, 425, 429], true);
        return $clear ? self::failed($message ?: "HTTP $httpStatus") : new self('pending');
    }
}
