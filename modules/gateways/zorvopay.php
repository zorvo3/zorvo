<?php

declare(strict_types=1);

/**
 * WHMCS Zorvopay Payment Gateway Module
 *
 * @copyright Copyright (c) Zorvo
 * @license https://www.gnu.org/licenses/gpl-2.0.html GPL-2.0-or-later
 */

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

require_once __DIR__ . '/zorvopay/ZorvopayClient.php';

use Zorvopay\Whmcs\ZorvopayClient;

/**
 * Define module related meta data.
 *
 * @return array<string, mixed>
 */
function zorvopay_MetaData(): array
{
    return [
        'DisplayName' => 'Zorvopay',
        'APIVersion' => '1.1',
        'DisableLocalCreditCardInput' => true,
        'TokenisedStorage' => false,
    ];
}

/**
 * Define gateway configuration options.
 *
 * @return array<string, array<string, mixed>>
 */
function zorvopay_config(): array
{
    return [
        'FriendlyName' => [
            'Type' => 'System',
            'Value' => 'Zorvopay',
        ],
        'baseUrl' => [
            'FriendlyName' => 'Base URL',
            'Type' => 'text',
            'Size' => '60',
            'Default' => '',
            'Description' => 'Your Zorvopay gateway Base URL (e.g. https://pay.yourdomain.com).',
        ],
        'checkoutUrl' => [
            'FriendlyName' => 'Checkout URL',
            'Type' => 'text',
            'Size' => '60',
            'Default' => '',
            'Description' => 'Full Checkout API URL (e.g. https://pay.yourdomain.com/api/checkout). Leave blank to auto-use Base URL + /api/checkout.',
        ],
        'apiKey' => [
            'FriendlyName' => 'API Key',
            'Type' => 'password',
            'Size' => '60',
            'Default' => '',
            'Description' => 'Your Zorvopay Merchant API Key (sent via X-API-KEY header).',
        ],
    ];
}

/**
 * Generate payment submission form / redirect button for WHMCS invoice page.
 *
 * @param array<string, mixed> $params
 */
function zorvopay_link(array $params): string
{
    $baseUrl = (string) ($params['baseUrl'] ?? '');
    $checkoutUrl = (string) ($params['checkoutUrl'] ?? '');
    $apiKey = (string) ($params['apiKey'] ?? '');

    $client = new ZorvopayClient($baseUrl, $checkoutUrl, $apiKey, true);
    if ($client->resolveCheckoutEndpoint() === '' || trim($apiKey) === '') {
        return '<div class="alert alert-danger">Zorvopay is not configured properly. Please contact support.</div>';
    }

    $invoiceId = (int) ($params['invoiceid'] ?? 0);
    $amount = (float) ($params['amount'] ?? 0);
    $currencyCode = (string) ($params['currency'] ?? '');
    $systemUrl = rtrim((string) ($params['systemurl'] ?? ''), '/');
    $langPayNow = (string) ($params['langpaynow'] ?? 'Pay Now');

    $clientDetails = is_array($params['clientdetails'] ?? null) ? $params['clientdetails'] : [];
    $firstName = trim((string) ($clientDetails['firstname'] ?? ''));
    $lastName = trim((string) ($clientDetails['lastname'] ?? ''));
    $fullName = trim($firstName . ' ' . $lastName);
    if ($fullName === '') {
        $fullName = 'Customer';
    }

    $email = trim((string) ($clientDetails['email'] ?? ''));
    if ($email === '') {
        $email = 'customer@example.com';
    }

    $phone = trim((string) ($clientDetails['phonenumber'] ?? ''));
    if ($phone === '') {
        $phone = '01700000000';
    }

    $address = trim(((string) ($clientDetails['address1'] ?? '')) . ' ' . ((string) ($clientDetails['city'] ?? '')));
    if ($address === '') {
        $address = 'N/A';
    }

    $callbackUrl = $systemUrl . '/modules/gateways/callback/zorvopay.php';
    $returnUrl = $callbackUrl . '?invoiceid=' . $invoiceId;
    $cancelUrl = $systemUrl . '/viewinvoice.php?id=' . $invoiceId . '&paymentfailed=true';

    $payload = [
        'full_name' => $fullName,
        'email' => $email,
        'phone' => $phone,
        'customer_address' => $address,
        'amount' => $amount,
        'invoice_id' => (string) $invoiceId,
        'redirect_url' => $returnUrl,
        'cancel_url' => $cancelUrl,
        'webhook_url' => $callbackUrl,
        'return_type' => 'GET',
        'client_base_url' => $systemUrl,
        'metadata' => [
            'invoice_id' => (string) $invoiceId,
            'currency' => $currencyCode,
            'system_url' => $systemUrl,
        ],
    ];

    $response = $client->createCheckoutSession($payload);
    $body = is_array($response['data'] ?? null) ? $response['data'] : [];
    $paymentUrl = trim((string) ($body['payment_url'] ?? ''));

    if (function_exists('logModuleCall')) {
        logModuleCall(
            'zorvopay',
            'checkout',
            $payload,
            $body,
            $paymentUrl !== '' ? 'Checkout URL generated' : ($response['message'] ?? 'Failed'),
            [$apiKey]
        );
    }

    if ($paymentUrl === '' || !filter_var($paymentUrl, FILTER_VALIDATE_URL)) {
        $errMsg = trim((string) ($response['message'] ?? ''));
        if ($errMsg === '') {
            $errMsg = 'Unable to initiate payment with Zorvopay. Please try again later.';
        }
        return '<div class="alert alert-danger">' . htmlspecialchars($errMsg, ENT_QUOTES, 'UTF-8') . '</div>';
    }

    $parsed = parse_url($paymentUrl);
    $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
    if (!in_array($scheme, ['https', 'http'], true)) {
        return '<div class="alert alert-danger">Invalid payment redirect URL received.</div>';
    }

    $actionBase = $scheme . '://' . ($parsed['host'] ?? '');
    if (!empty($parsed['port'])) {
        $actionBase .= ':' . (int) $parsed['port'];
    }
    $actionBase .= (string) ($parsed['path'] ?? '');

    $hiddenInputs = '';
    if (!empty($parsed['query'])) {
        parse_str($parsed['query'], $queryParams);
        foreach ($queryParams as $qKey => $qVal) {
            if (is_array($qVal)) {
                continue;
            }
            $hiddenInputs .= '<input type="hidden" name="'
                . htmlspecialchars((string) $qKey, ENT_QUOTES, 'UTF-8')
                . '" value="'
                . htmlspecialchars((string) $qVal, ENT_QUOTES, 'UTF-8')
                . '" />';
        }
    }

    return '<form method="GET" action="' . htmlspecialchars($actionBase, ENT_QUOTES, 'UTF-8') . '">'
        . $hiddenInputs
        . '<input type="submit" value="' . htmlspecialchars($langPayNow, ENT_QUOTES, 'UTF-8') . '" class="btn btn-primary" />'
        . '</form>';
}
