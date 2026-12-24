<?php

declare(strict_types=1);

/**
 * WHMCS Zorvopay Payment Gateway Callback & Webhook Handler
 *
 * Handles both server-to-server JSON webhook notifications and
 * customer browser return redirects with server-side API verification.
 *
 * @copyright Copyright (c) Zorvo
 * @license https://www.gnu.org/licenses/gpl-2.0.html GPL-2.0-or-later
 */

require_once __DIR__ . '/../../../init.php';
require_once __DIR__ . '/../zorvopay/ZorvopayClient.php';

App::load_function('gateway');
App::load_function('invoice');

use Illuminate\Database\Capsule\Manager as Capsule;
use Zorvopay\Whmcs\ZorvopayClient;

$gatewayModuleName = basename(__FILE__, '.php');
$gatewayParams = getGatewayVariables($gatewayModuleName);

if (empty($gatewayParams['type'])) {
    die('Module Not Activated');
}

$rawInput = (string) file_get_contents('php://input');
$jsonBody = json_decode($rawInput, true);
$isWebhook = is_array($jsonBody) && !empty($jsonBody);

$systemUrl = rtrim((string) ($gatewayParams['systemurl'] ?? ''), '/');

if ($isWebhook) {
    $invoiceId = (int) ($jsonBody['invoice_id'] ?? ($jsonBody['order_id'] ?? ($jsonBody['metadata']['invoice_id'] ?? 0)));
    $uniqueId = trim((string) ($jsonBody['unique_id'] ?? ''));
    $trxId = trim((string) ($jsonBody['transaction_id'] ?? ($jsonBody['trx_id'] ?? $uniqueId)));
} else {
    $invoiceId = (int) ($_GET['invoiceid'] ?? ($_GET['order_id'] ?? 0));
    $reqInvoiceParam = trim((string) ($_GET['invoice_id'] ?? ''));
    $reqTrxId = trim((string) ($_GET['trx_id'] ?? ''));
    $uniqueId = $reqInvoiceParam !== '' ? $reqInvoiceParam : $reqTrxId;
    $trxId = $reqTrxId !== '' ? $reqTrxId : $uniqueId;
}

if ($invoiceId <= 0) {
    if ($isWebhook) {
        header('Content-Type: application/json');
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid invoice ID']);
        exit;
    }
    header('Location: ' . $systemUrl . '/clientarea.php');
    exit;
}

// Validate invoice ID exists in WHMCS
$invoiceId = checkCbInvoiceID($invoiceId, $gatewayParams['name']);

// Check if invoice is already paid
$invoiceRow = Capsule::table('tblinvoices')->where('id', $invoiceId)->first(['id', 'status', 'total']);
if ($invoiceRow && strtolower((string) $invoiceRow->status) === 'paid') {
    if ($isWebhook) {
        header('Content-Type: application/json');
        http_response_code(200);
        echo json_encode(['status' => 'ok', 'message' => 'Invoice already paid']);
        exit;
    }
    header('Location: ' . $systemUrl . '/viewinvoice.php?id=' . $invoiceId . '&paymentsuccess=true');
    exit;
}

$baseUrl = (string) ($gatewayParams['baseUrl'] ?? '');
$checkoutUrl = (string) ($gatewayParams['checkoutUrl'] ?? '');
$apiKey = (string) ($gatewayParams['apiKey'] ?? '');

$client = new ZorvopayClient($baseUrl, $checkoutUrl, $apiKey, true);

$lookupId = $uniqueId !== '' ? $uniqueId : $trxId;
$verifyResult = $client->verifyPayment($lookupId);

if (empty($verifyResult['paid'])) {
    logTransaction($gatewayParams['name'], $verifyResult['raw'], 'Pending / Verification Failed');

    if ($isWebhook) {
        header('Content-Type: application/json');
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Payment verification failed']);
        exit;
    }

    header('Location: ' . $systemUrl . '/viewinvoice.php?id=' . $invoiceId . '&paymentfailed=true');
    exit;
}

$finalTrxId = $verifyResult['transaction_id'] !== '' ? $verifyResult['transaction_id'] : ($trxId !== '' ? $trxId : ('ZP-' . $invoiceId . '-' . time()));

// Ensure transaction ID has not already been processed
checkCbTransID($finalTrxId);

$paymentAmount = $verifyResult['amount'];
if ($paymentAmount === null || $paymentAmount <= 0) {
    $paidSoFar = (float) Capsule::table('tblaccounts')->where('invoiceid', $invoiceId)->sum('amountin');
    $invoiceTotal = $invoiceRow ? (float) $invoiceRow->total : 0.0;
    $paymentAmount = max(0.0, round($invoiceTotal - $paidSoFar, 2));
}

logTransaction($gatewayParams['name'], $verifyResult['raw'], 'Successful');

addInvoicePayment(
    $invoiceId,
    $finalTrxId,
    $paymentAmount,
    0.00,
    $gatewayModuleName
);

if ($isWebhook) {
    header('Content-Type: application/json');
    http_response_code(200);
    echo json_encode(['status' => 'ok', 'message' => 'Invoice marked as paid']);
    exit;
}

header('Location: ' . $systemUrl . '/viewinvoice.php?id=' . $invoiceId . '&paymentsuccess=true');
exit;
