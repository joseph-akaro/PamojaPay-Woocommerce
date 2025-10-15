<?php
if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Handles the callback from Safaricom API after a PamojaPay transaction.
 */
class PamojaPay_Callback_Handler {

    /**
     * Constructor. Hooks into WordPress REST API.
     */
    public function __construct() {
        add_action('rest_api_init', [$this, 'register_routes']);
    }

    /**
     * Register the callback route.
     */
    public function register_routes() {
        register_rest_route('pamojapay-for-woocommerce/v1', '/callback', [
            'methods'  => 'POST',
            'callback' => [$this, 'handle_callback'],
            'permission_callback' => '__return_true', // Public endpoint
        ]);
    }

    /**
     * Handle the incoming callback data from M-Pesa.
     */
    public function handle_callback(WP_REST_Request $request) {
        $callback_data = json_decode($request->get_body());
        
        // Check if the body and the main callback structure exist
        if (!isset($callback_data->Body) || !isset($callback_data->Body->stkCallback)) {
            return new WP_REST_Response(['ResultCode' => 1, 'ResultDesc' => 'Invalid callback data structure'], 400);
        }

        $stk_callback = $callback_data->Body->stkCallback;
        $checkout_request_id = $stk_callback->CheckoutRequestID;
        
        // Find the order using the CheckoutRequestID we stored earlier
        $orders = wc_get_orders([
            'meta_key'   => '_pamojapay_checkout_request_id',
            'meta_value' => $checkout_request_id,
        ]);

        if (empty($orders)) {
             // If we can't find an order, it might be a malicious request or an error
            return new WP_REST_Response(['ResultCode' => 1, 'ResultDesc' => 'Order not found'], 404);
        }

        $order = $orders[0];
        
        // If order is already paid, do nothing.
        if ($order->is_paid()) {
            return new WP_REST_Response(['ResultCode' => 0, 'ResultDesc' => 'Accepted'], 200);
        }

        if ($stk_callback->ResultCode == 0) {
            // Payment was successful
            $mpesa_receipt = '';
            $items = $stk_callback->CallbackMetadata->Item;
            foreach ($items as $item) {
                if ($item->Name == 'MpesaReceiptNumber') {
                    $mpesa_receipt = $item->Value;
                    break;
                }
            }

            $order->add_order_note(sprintf(__('PamojaPay (M-Pesa) payment successful. Transaction ID: %s', 'pamojapay-for-woocommerce'), $mpesa_receipt));
            $order->payment_complete($mpesa_receipt);
        } else {
            // Payment failed or was cancelled
            $result_desc = isset($stk_callback->ResultDesc) ? $stk_callback->ResultDesc : 'The transaction failed or was cancelled by the user.';
            $order->update_status('failed', sprintf(__('PamojaPay (M-Pesa) payment failed. Reason: %s', 'pamojapay-for-woocommerce'), $result_desc));
        }

        return new WP_REST_Response(['ResultCode' => 0, 'ResultDesc' => 'Accepted'], 200);
    }
}