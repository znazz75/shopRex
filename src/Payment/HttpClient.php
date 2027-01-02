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
            \ShopRex\Support\ErrorLog::write("Payment request to $url failed: " . curl_error($ch));
            return [0, null];
        }
        $data = json_decode((string)$response, true);
        if ($status >= 400 || !is_array($data)) {
            \ShopRex\Support\ErrorLog::write("Payment request to $url was refused: HTTP $status " . self::reason($data), hide: self::personal((string)$body));
        }
        return [is_array($data) ? $status : 0, is_array($data) ? $data : null];
    }

    /**
     * Why a provider refused a request, with the codes that its documentation explains.
     *
     * @param mixed $data The decoded answer
     * @return string
     */
    private static function reason(mixed $data): string
    {
        if (!is_array($data)) {
            return 'no JSON';
        }
        // Stripe puts everything below "error", PayPal has a list of details.
        $error = is_array($data['error'] ?? null) ? $data['error'] : $data;
        $parts = [];
        foreach (['type', 'code', 'decline_code', 'param', 'name', 'message', 'error', 'error_description'] as $key) {
            if (is_scalar($error[$key] ?? null)) {
                $parts[] = "$key=$error[$key]";
            }
        }
        foreach (is_array($data['details'] ?? null) ? $data['details'] : [] as $detail) {
            $parts[] = 'issue=' . json_encode(array_intersect_key((array)$detail, ['field' => 1, 'issue' => 1, 'description' => 1]), JSON_UNESCAPED_SLASHES);
        }
        return implode(', ', $parts);
    }

    /**
     * What a request says about the customer. The provider may repeat it in an error message, and
     * it must not get into the log.
     *
     * @param string $body Form data or JSON
     * @return string[]
     */
    private static function personal(string $body): array
    {
        $data = json_decode($body, true);
        if (!is_array($data)) {
            parse_str($body, $data);
        }
        $found = [];
        $collect = function (array $values, bool $isPersonal) use (&$collect, &$found): void {
            foreach ($values as $key => $value) {
                $is = $isPersonal || preg_match('/name|mail|phone|address|street|line\d|city|postal|zip|payer|customer|shipping|description|reference|invoice|metadata/i', (string)$key);
                if (is_array($value)) {
                    $collect($value, (bool)$is);
                } elseif ($is) {
                    $found[] = (string)$value;
                }
            }
        };
        $collect($data, false);
        return $found;
    }
}
