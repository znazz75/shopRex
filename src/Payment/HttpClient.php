<?php

namespace ShopRex\Payment;

/** Sends requests to a payment provider. Failures are logged (without keys or tokens) and answered with null, so checkout can go on. */
final class HttpClient
{
    /**
     * Asks a payment provider and returns the answer as an array, or null if anything went wrong.
     * For callers who don't need to know what it was.
     *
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
     * Sends a request to a payment provider with cURL and returns the HTTP status and the decoded
     * answer. With a $body it is a POST, without one a GET.
     *
     * Status 0 means that there was no usable answer. That matters for payments: nobody knows then
     * whether the provider has carried out the request.
     *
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
        // Return the answer instead of printing it, and don't let the customer wait forever: 5
        // seconds to connect, 15 altogether.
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

        // No answer at all, e.g. no connection. Only the log gets the reason, not the customer.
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
