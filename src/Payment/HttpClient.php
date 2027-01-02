<?php

namespace ShopRex\Payment;

/** Sends requests to a payment provider. Failures are logged (without keys or tokens) and answered with null, so checkout can go on. */
final class HttpClient
{
    /**
     * @param string      $url       Address to open
     * @param string[]    $headers   Lines of the HTTP header
     * @param string|null $basicAuth "user:password"
     * @param string|null $body      null sends a GET request, anything else a POST
     * @return array<string, mixed>|null
     */
    public static function json(string $url, array $headers = [], ?string $basicAuth = null, ?string $body = null): ?array
    {
        [$status, $data] = self::request($url, $headers, $basicAuth, $body);
        return $status >= 200 && $status < 400 ? $data : null;
    }

    /**
     * @param string      $url       Address to open
     * @param string[]    $headers   Lines of the HTTP header
     * @param string|null $basicAuth "user:password", null for none
     * @param string|null $body      Data to send, null for a GET request
     * @return array{0: int, 1: array<string, mixed>|null} HTTP status (0 = no answer) and the decoded answer, also
     *     of a refused request.
     */
    public static function request(string $url, array $headers = [], ?string $basicAuth = null, ?string $body = null): array
    {
        $ch = curl_init($url);
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Accept: application/json', ...$headers],
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 15,
        ];
        if ($basicAuth !== null) {
            $options[CURLOPT_USERPWD] = $basicAuth;
        }
        if ($body !== null) {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($ch, $options);
        $response = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

        if ($response === false) {
            error_log("Payment request to $url failed: " . curl_error($ch));
            return [0, null];
        }
        $data = json_decode((string)$response, true);
        if ($status >= 400 || !is_array($data)) {
            // PayPal: name/message, Stripe: error.message
            $reason = is_array($data) ? ($data['error']['message'] ?? $data['message'] ?? $data['error_description'] ?? '') : 'no JSON';
            error_log("Payment request to $url was refused: HTTP $status " . (is_string($reason) ? $reason : ''));
        }
        return [is_array($data) ? $status : 0, is_array($data) ? $data : null];
    }
}
