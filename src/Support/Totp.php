<?php

namespace ShopRex\Support;

/** Six-digit codes of authenticator apps (RFC 6238: SHA-1, 30 seconds). */
final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /**
     * A new random secret of 32 characters. random_int() can't be predicted, unlike rand().
     *
     * @return string
     */
    public static function newSecret(): string
    {
        return implode(array_map(fn () => self::ALPHABET[random_int(0, 31)], range(1, 32)));
    }

    /**
     * The six digits that are valid in this time step (a step lasts 30 seconds).
     * App and shop calculate them from the same secret (RFC 6238), so nothing has
     * to be sent.
     *
     * @param string $secret The secret shared with the authenticator app
     * @param int    $step   Number of the half minute since 1970
     * @return string
     */
    public static function code(string $secret, int $step): string
    {
        $bits = '';
        foreach (str_split($secret) as $char) {
            $bits .= str_pad(decbin((int)strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }
        $key = implode(array_map(fn ($byte) => chr((int)bindec($byte)), str_split(substr($bits, 0, intdiv(strlen($bits), 8) * 8), 8)));
        $hash = hash_hmac('sha1', pack('J', $step), $key, true);
        $number = unpack('N', $hash, ord($hash[19]) & 15)[1] & 0x7FFFFFFF;
        return str_pad((string)($number % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Accepts the codes half a minute before and after too. A code counts
     * once: the caller stores the returned step and passes it as $after.
     *
     * @param string $secret The secret shared with the authenticator app
     * @param string $code   The code as typed in
     * @param int    $after  Time step of the last code used; older ones no longer count
     * @return int|null
     */
    public static function verify(string $secret, string $code, int $after = 0): ?int
    {
        $now = intdiv(time(), 30);
        foreach ([$now, $now - 1, $now + 1] as $step) {
            if ($step > $after && hash_equals(self::code($secret, $step), $code)) {
                return $step;
            }
        }
        return null;
    }

    /**
     * What the QR code contains.
     *
     * @param string $secret  The secret shared with the authenticator app
     * @param string $shop    Name of the shop
     * @param string $account Name of the account
     * @return string
     */
    public static function uri(string $secret, string $shop, string $account): string
    {
        $shop = str_replace(':', '', mb_substr($shop, 0, 30));
        return 'otpauth://totp/' . rawurlencode($shop . ':' . mb_substr($account, 0, 30)) . '?secret=' . $secret . '&issuer=' . rawurlencode($shop);
    }
}
