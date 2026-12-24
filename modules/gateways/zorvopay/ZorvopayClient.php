<?php

declare(strict_types=1);

namespace Zorvopay\Whmcs;

/**
 * Zorvopay API Client for WHMCS.
 *
 * Handles checkout session creation and server-side payment verification
 * using native PHP cURL with configurable SSL verification.
 */
class ZorvopayClient
{
    private string $baseUrl;
    private string $checkoutUrl;
    private string $apiKey;
    private bool $verifySsl;

    public function __construct(string $baseUrl, string $checkoutUrl, string $apiKey, bool $verifySsl = true)
    {
        $this->baseUrl = rtrim(trim($baseUrl), '/');
        $this->checkoutUrl = trim($checkoutUrl);
        $this->apiKey = trim($apiKey);
        $this->verifySsl = $verifySsl;
    }

    public function resolveCheckoutEndpoint(): string
    {
        if ($this->checkoutUrl !== '') {
            return $this->checkoutUrl;
        }

        if ($this->baseUrl !== '') {
            return $this->baseUrl . '/api/checkout';
        }

        return '';
    }

    public function resolveVerifyEndpoint(): string
    {
        if ($this->baseUrl !== '') {
            $root = preg_replace('#/api(?:/.*)?$#i', '', $this->baseUrl);
            return rtrim((string) $root, '/') . '/api/verify-payment';
        }

        if ($this->checkoutUrl !== '') {
            $root = preg_replace('#/api(?:/.*)?$#i', '', $this->checkoutUrl);
            return rtrim((string) $root, '/') . '/api/verify-payment';
        }

        return '';
    }

    /**
     * Create a Zorvopay checkout session.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function createCheckoutSession(array $payload): array
    {
        $endpoint = $this->resolveCheckoutEndpoint();
        if ($endpoint === '' || $this->apiKey === '') {
            return [
                'success' => false,
                'message' => 'Zorvopay gateway is not configured properly.',
                'data' => [],
            ];
        }

        return $this->postJson($endpoint, $payload, 30);
    }

    /**
     * Verify payment status via Zorvopay /api/verify-payment endpoint.
     *
     * @return array{paid: bool, status: string, transaction_id: string, amount: float|null, raw: array<string, mixed>}
     */
    public function verifyPayment(string $uniqueId): array
    {
        $verifyUrl = $this->resolveVerifyEndpoint();
        $uniqueId = trim($uniqueId);

        if ($verifyUrl === '' || $this->apiKey === '' || $uniqueId === '') {
            return [
                'paid' => false,
                'status' => 'invalid',
                'transaction_id' => '',
                'amount' => null,
                'raw' => [],
            ];
        }

        $res = $this->postJson($verifyUrl, ['invoice_id' => $uniqueId], 25);
        $body = is_array($res['data'] ?? null) ? $res['data'] : [];

        if (empty($res['success']) && empty($body)) {
            return [
                'paid' => false,
                'status' => 'error',
                'transaction_id' => '',
                'amount' => null,
                'raw' => $res,
            ];
        }

        $status = strtolower(trim((string) ($body['status'] ?? '')));
        $paid = ($status === 'completed') || (!empty($body['success']) && $status !== 'pending');
        $trxId = trim((string) ($body['transaction_id'] ?? ($body['trx_id'] ?? '')));
        $amount = isset($body['amount']) && is_numeric($body['amount']) ? (float) $body['amount'] : null;

        return [
            'paid' => $paid,
            'status' => $status !== '' ? $status : ($paid ? 'completed' : 'pending'),
            'transaction_id' => $trxId,
            'amount' => $amount,
            'raw' => $body,
        ];
    }

    public function extractUniqueIdFromUrl(string $paymentUrl, string $fallback = ''): string
    {
        if (trim($fallback) !== '') {
            return trim($fallback);
        }

        $parts = parse_url($paymentUrl);
        if (!empty($parts['query'])) {
            parse_str($parts['query'], $query);
            if (!empty($query['trx_id'])) {
                return trim((string) $query['trx_id']);
            }
        }

        if (!empty($parts['path'])) {
            $segments = explode('/', trim($parts['path'], '/'));
            $last = end($segments);
            if ($last !== false && $last !== '') {
                return trim((string) $last);
            }
        }

        return '';
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function postJson(string $url, array $payload, int $timeout = 30): array
    {
        if (!function_exists('curl_init')) {
            return [
                'success' => false,
                'message' => 'PHP cURL extension is required.',
                'data' => [],
            ];
        }

        $jsonPayload = json_encode($payload);
        if ($jsonPayload === false) {
            return [
                'success' => false,
                'message' => 'Failed to encode JSON payload.',
                'data' => [],
            ];
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $jsonPayload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'X-API-KEY: ' . $this->apiKey,
            ],
            CURLOPT_SSL_VERIFYPEER => $this->verifySsl,
            CURLOPT_SSL_VERIFYHOST => $this->verifySsl ? 2 : 0,
        ]);

        $rawBody = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($rawBody === false) {
            return [
                'success' => false,
                'http_code' => $httpCode,
                'message' => $curlErr !== '' ? $curlErr : 'Gateway connection failed.',
                'data' => [],
            ];
        }

        $decoded = json_decode((string) $rawBody, true);
        if (!is_array($decoded)) {
            return [
                'success' => false,
                'http_code' => $httpCode,
                'message' => 'Invalid JSON response from gateway.',
                'data' => [],
                'raw_body' => (string) $rawBody,
            ];
        }

        $isOk = ($httpCode >= 200 && $httpCode < 300);

        return [
            'success' => $isOk,
            'http_code' => $httpCode,
            'message' => (string) ($decoded['message'] ?? ''),
            'data' => $decoded,
        ];
    }
}
