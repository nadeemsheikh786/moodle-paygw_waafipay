<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace paygw_waafipay\api;

/**
 * Minimal WaafiPay API client for the calls this gateway needs.
 *
 * Every WaafiPay call is a POST to /asm with the same envelope:
 * schemaVersion, requestId, timestamp, channelName, serviceName, serviceParams.
 *
 * @package    paygw_waafipay
 * @copyright  2026 Nadeem Sheikh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class client {
    /** @var string Live endpoint. */
    const LIVE_URL = 'https://api.waafipay.net/asm';
    /** @var string Sandbox endpoint. */
    const SANDBOX_URL = 'https://sandbox.waafipay.com/asm';

    /** @var string responseCode for a processed request. It does NOT mean the payment was approved. */
    const RESPONSE_SUCCESS = '2001';

    /** @var array Gateway configuration from the payment account. */
    private array $config;
    /** @var transport HTTP transport. */
    private transport $transport;

    /**
     * Constructor.
     *
     * @param array $config Keys: environment, merchantuid, apiuserid, apikey, storeid, hppkey.
     * @param transport|null $transport Optional transport (tests inject a fake one).
     */
    public function __construct(array $config, ?transport $transport = null) {
        $this->config = $config;
        $this->transport = $transport ?? new curl_transport();
    }

    /** @var transport|null Transport used by make() in PHPUnit tests only. */
    public static ?transport $testtransport = null;

    /**
     * Create a client for a payment account configuration.
     *
     * In PHPUnit tests a fake transport can be set in self::$testtransport.
     *
     * @param array $config Gateway configuration.
     * @return self
     */
    public static function make(array $config): self {
        if (defined('PHPUNIT_TEST') && PHPUNIT_TEST && self::$testtransport !== null) {
            return new self($config, self::$testtransport);
        }
        return new self($config);
    }

    /**
     * Endpoint for the configured environment.
     *
     * @return string
     */
    public function get_endpoint(): string {
        return (($this->config['environment'] ?? 'sandbox') === 'live') ? self::LIVE_URL : self::SANDBOX_URL;
    }

    /**
     * Start a Hosted Payment Page purchase.
     *
     * @param string $referenceid Our unique order reference.
     * @param float $amount Amount to charge.
     * @param string $currency ISO 4217 currency code.
     * @param string $phone Payer wallet number in international format.
     * @param string $description Order description.
     * @param string $successurl HTTPS URL WaafiPay redirects to after success.
     * @param string $failureurl HTTPS URL WaafiPay redirects to after failure.
     * @return array Response params (hppUrl, orderId, referenceId).
     */
    public function hpp_purchase(string $referenceid, float $amount, string $currency, string $phone,
            string $description, string $successurl, string $failureurl): array {
        $params = $this->hpp_credentials() + [
            'paymentMethod' => 'MWALLET_ACCOUNT',
            'payerInfo' => ['subscriptionId' => $phone],
            'hppSuccessCallbackUrl' => $successurl,
            'hppFailureCallbackUrl' => $failureurl,
            // 2 = GET. A cross-site POST back to Moodle would arrive without the
            // session cookie (SameSite=Lax), so we always use GET here.
            'hppRespDataFormat' => 2,
            'transactionInfo' => [
                'referenceId' => $referenceid,
                'amount' => self::format_amount($amount),
                'currency' => $currency,
                'description' => self::trim_description($description),
            ],
        ];
        $response = $this->call('HPP_PURCHASE', $params);
        if (empty($response['params']['hppUrl'])) {
            throw new api_exception('HPP_PURCHASE response has no hppUrl');
        }
        return $response['params'];
    }

    /**
     * Direct mobile wallet purchase. WaafiPay sends a prompt to the phone
     * and the call returns after the payer approves or declines.
     *
     * @param string $referenceid Our unique order reference.
     * @param float $amount Amount to charge.
     * @param string $currency ISO 4217 currency code.
     * @param string $phone Payer wallet number in international format.
     * @param string $description Order description.
     * @return array Response params (state, transactionId, txAmount, ...).
     */
    public function api_purchase(string $referenceid, float $amount, string $currency, string $phone,
            string $description): array {
        $params = $this->api_credentials() + [
            'paymentMethod' => 'MWALLET_ACCOUNT',
            'payerInfo' => ['accountNo' => $phone],
            'transactionInfo' => [
                'referenceId' => $referenceid,
                'invoiceId' => $referenceid,
                'amount' => self::format_amount($amount),
                'currency' => $currency,
                'description' => self::trim_description($description),
            ],
        ];
        return $this->call('API_PURCHASE', $params)['params'] ?? [];
    }

    /**
     * Look up the final status of a hosted page transaction.
     *
     * @param string $referenceid Our order reference.
     * @return array Response params (status, tranStatusDesc, amount, currency, transactionId, ...).
     */
    public function get_transaction_info(string $referenceid): array {
        $params = $this->hpp_credentials() + ['referenceId' => $referenceid];
        return $this->call('HPP_GETTRANINFO', $params)['params'] ?? [];
    }

    /**
     * Send one request and return the decoded response.
     *
     * @param string $servicename WaafiPay serviceName.
     * @param array $serviceparams serviceParams body.
     * @return array Decoded response.
     * @throws api_exception On transport error, invalid JSON or a non-success responseCode.
     */
    public function call(string $servicename, array $serviceparams): array {
        $body = [
            'schemaVersion' => '1.0',
            'requestId' => self::uuid_v4(),
            'timestamp' => gmdate('Y-m-d H:i:s'),
            'channelName' => 'WEB',
            'serviceName' => $servicename,
            'serviceParams' => $serviceparams,
        ];
        $raw = $this->transport->post_json($this->get_endpoint(), json_encode($body, JSON_UNESCAPED_SLASHES));
        $response = json_decode($raw, true);
        if (!is_array($response)) {
            throw new api_exception($servicename . ': response is not valid JSON');
        }
        $code = (string)($response['responseCode'] ?? '');
        if ($code !== self::RESPONSE_SUCCESS) {
            $msg = (string)($response['responseMsg'] ?? 'unknown error');
            throw new api_exception($servicename . ' failed: ' . $code . ' ' . $msg, $code);
        }
        return $response;
    }

    /**
     * True when a state or status value from WaafiPay means "approved".
     *
     * The API is not consistent about case: API_PURCHASE returns "APPROVED",
     * HPP_GETTRANINFO returns "Approved". Compare without case.
     *
     * @param string|null $state Value from the response.
     * @return bool
     */
    public static function is_approved(?string $state): bool {
        return $state !== null && strcasecmp(trim($state), 'approved') === 0;
    }

    /**
     * Format an amount with exactly 2 decimals. WaafiPay truncates extra decimals.
     *
     * @param float $amount
     * @return string
     */
    public static function format_amount(float $amount): string {
        return number_format($amount, 2, '.', '');
    }

    /**
     * Normalise a phone number to WaafiPay format: digits only, no "+" and no leading "00".
     *
     * @param string $phone Number as typed by the user.
     * @return string Normalised number, or empty string when not valid.
     */
    public static function normalise_phone(string $phone): string {
        $digits = preg_replace('/\D+/', '', $phone);
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) < 10 || strlen($digits) > 15 || $digits[0] === '0') {
            return '';
        }
        return $digits;
    }

    /**
     * Credentials for API_* services.
     *
     * @return array
     */
    private function api_credentials(): array {
        return [
            'merchantUid' => (string)($this->config['merchantuid'] ?? ''),
            'apiUserId' => (string)($this->config['apiuserid'] ?? ''),
            'apiKey' => (string)($this->config['apikey'] ?? ''),
        ];
    }

    /**
     * Credentials for HPP_* services.
     *
     * @return array
     */
    private function hpp_credentials(): array {
        return [
            'merchantUid' => (string)($this->config['merchantuid'] ?? ''),
            // The docs define storeId as a number, not a string.
            'storeId' => (int)($this->config['storeid'] ?? 0),
            'hppKey' => (string)($this->config['hppkey'] ?? ''),
        ];
    }

    /**
     * Description limited to 255 characters, without HTML.
     *
     * @param string $description
     * @return string
     */
    private static function trim_description(string $description): string {
        return \core_text::substr(trim(strip_tags($description)), 0, 255);
    }

    /**
     * Random RFC 4122 version 4 UUID.
     *
     * @return string
     */
    private static function uuid_v4(): string {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
