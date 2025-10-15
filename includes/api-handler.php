<?php
if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Handles all communication with the Safaricom M-Pesa Daraja API for PamojaPay.
 */
class PamojaPay_API_Handler {
    
    private $settings;
    private $api_base_url;

    /**
     * Constructor
     */
    public function __construct($settings) {
        $this->settings = $settings;
        $this->api_base_url = 'live' === $this->settings['environment'] 
            ? 'https://api.safaricom.co.ke' 
            : 'https://sandbox.safaricom.co.ke';
    }

    /**
     * Get the API access token.
     * It caches the token to avoid requesting a new one on every transaction.
     */
    private function get_access_token() {
        $token = get_transient('pamojapay_access_token');

        if ($token) {
            return $token;
        }

        $url = $this->api_base_url . '/oauth/v1/generate?grant_type=client_credentials';
        $credentials = base64_encode($this->settings['consumer_key'] . ':' . $this->settings['consumer_secret']);

        $response = wp_remote_get($url, [
            'headers' => [
                'Authorization' => 'Basic ' . $credentials,
            ],
        ]);
        
        if (is_wp_error($response)) {
            return new WP_Error('api_error', 'Could not connect to the payment API to get token.');
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (isset($body['access_token'])) {
            set_transient('pamojapay_access_token', $body['access_token'], $body['expires_in'] - 100); // Cache for slightly less than expiry
            return $body['access_token'];
        }

        return new WP_Error('token_error', 'Failed to retrieve API access token.');
    }

    /**
     * Formats the phone number to the required `254...` format.
     */
    private function format_phone_number($phone) {
        $phone = preg_replace('/\s+/', '', $phone); // Remove spaces
        if (substr($phone, 0, 1) === '0') {
            return '254' . substr($phone, 1);
        }
        if (substr($phone, 0, 4) === '+254') {
            return '254' . substr($phone, 4);
        }
        return $phone; // Assume it's already correct if it doesn't match
    }

    /**
     * Initiates the STK Push request to the customer.
     */
    public function initiate_stk_push($order) {
        $access_token = $this->get_access_token();

        if (is_wp_error($access_token)) {
            return $access_token;
        }

        $url = $this->api_base_url . '/mpesa/stkpush/v1/processrequest';
        
        $timestamp = gmdate('YmdHis');
        $password = base64_encode($this->settings['shortcode'] . $this->settings['passkey'] . $timestamp);
        $phone_number = $this->format_phone_number($order->get_billing_phone());
        $amount = round($order->get_total()); // M-Pesa API requires an integer.
        
        // The callback URL where Safaricom will post the transaction result.
        $callback_url = get_rest_url(null, 'pamojapay-for-woocommerce/v1/callback');

        $payload = [
            'BusinessShortCode' => $this->settings['shortcode'],
            'Password'          => $password,
            'Timestamp'         => $timestamp,
            'TransactionType'   => 'CustomerPayBillOnline', // Or 'CustomerBuyGoodsOnline'
            'Amount'            => $amount,
            'PartyA'            => $phone_number,
            'PartyB'            => $this->settings['shortcode'],
            'PhoneNumber'       => $phone_number,
            'CallBackURL'       => $callback_url,
            'AccountReference'  => $order->get_order_key(),
            'TransactionDesc'   => 'Payment for order #' . $order->get_id(),
        ];

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . $access_token,
                'Content-Type'  => 'application/json',
            ],
            'body' => json_encode($payload),
        ]);
        
        if (is_wp_error($response)) {
             return new WP_Error('api_error', 'STK Push request failed: ' . $response->get_error_message());
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        
        if (isset($body['ResponseCode']) && $body['ResponseCode'] == '0') {
            return $body;
        }
        
        $error_message = isset($body['errorMessage']) ? $body['errorMessage'] : 'An unknown error occurred.';
        return new WP_Error('stk_push_error', 'PamojaPay API Error: ' . $error_message);
    }
}