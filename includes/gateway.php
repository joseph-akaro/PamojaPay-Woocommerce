<?php
if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * PamojaPay Payment Gateway.
 *
 * Provides a PamojaPay (M-Pesa) Payment Gateway for WooCommerce.
 *
 * @class       WC_Gateway_PamojaPay
 * @extends     WC_Payment_Gateway
 */
class WC_Gateway_PamojaPay extends WC_Payment_Gateway {

    /**
     * Constructor for the gateway.
     */
    public function __construct() {
        $this->id                 = 'pamojapay';
        $this->icon               = apply_filters('woocommerce_pamojapay_icon', PAMOJAPAY_WC_PLUGIN_URL . 'assets/pamojapay-logo.png');
        $this->has_fields         = false;
        $this->method_title       = __('PamojaPay (M-Pesa STK Push)', 'pamojapay-for-woocommerce');
        $this->method_description = __('Allow customers to pay directly via M-Pesa STK Push. The customer will receive a prompt on their phone to complete the payment.', 'pamojapay-for-woocommerce');

        // Load the settings.
        $this->init_form_fields();
        $this->init_settings();

        // Define user-facing variables.
        $this->title        = $this->get_option('title');
        $this->description  = $this->get_option('description');
        $this->instructions = $this->get_option('instructions', $this->description);
        
        // Actions
        add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
    }

    /**
     * Initialize Gateway Settings Form Fields.
     */
    public function init_form_fields() {
        $this->form_fields = array(
            'enabled' => array(
                'title'   => __('Enable/Disable', 'pamojapay-for-woocommerce'),
                'type'    => 'checkbox',
                'label'   => __('Enable PamojaPay', 'pamojapay-for-woocommerce'),
                'default' => 'no',
            ),
            'title' => array(
                'title'       => __('Title', 'pamojapay-for-woocommerce'),
                'type'        => 'text',
                'description' => __('This controls the title which the user sees during checkout.', 'pamojapay-for-woocommerce'),
                'default'     => __('PamojaPay (M-Pesa)', 'pamojapay-for-woocommerce'),
                'desc_tip'    => true,
            ),
            'description' => array(
                'title'       => __('Description', 'pamojapay-for-woocommerce'),
                'type'        => 'textarea',
                'description' => __('Payment method description that the customer will see on your checkout.', 'pamojapay-for-woocommerce'),
                'default'     => __('Pay via M-Pesa STK Push. You will receive a prompt on your phone.', 'pamojapay-for-woocommerce'),
            ),
            'api_details' => array(
                'title'       => __('API Credentials', 'pamojapay-for-woocommerce'),
                'type'        => 'title',
                'description' => __('Enter your M-Pesa Daraja API credentials below. You can get these from the Safaricom Developer Portal.', 'pamojapay-for-woocommerce'),
            ),
            'environment' => array(
				'title'       => __('Environment', 'pamojapay-for-woocommerce'),
				'type'        => 'select',
				'options'     => array(
					'sandbox' => __('Sandbox', 'pamojapay-for-woocommerce'),
					'live'    => __('Live', 'pamojapay-for-woocommerce'),
				),
				'default'     => 'sandbox',
				'description' => __('Select whether to use the Sandbox for testing or Live for production.', 'pamojapay-for-woocommerce'),
				'desc_tip'    => true,
			),
            'consumer_key' => array(
                'title' => __('Consumer Key', 'pamojapay-for-woocommerce'),
                'type'  => 'password',
            ),
            'consumer_secret' => array(
                'title' => __('Consumer Secret', 'pamojapay-for-woocommerce'),
                'type'  => 'password',
            ),
            'shortcode' => array(
                'title' => __('Business Shortcode', 'pamojapay-for-woocommerce'),
                'type'  => 'text',
                'description' => 'This is the Paybill or Till Number.',
            ),
            'passkey' => array(
                'title' => __('Lipa Na M-Pesa Passkey', 'pamojapay-for-woocommerce'),
                'type'  => 'password',
            ),
        );
    }

    /**
     * Process the payment and return the result.
     *
     * @param int $order_id
     * @return array
     */
    public function process_payment($order_id) {
        $order = wc_get_order($order_id);
        
        $api_handler = new PamojaPay_API_Handler($this->settings);
        $response = $api_handler->initiate_stk_push($order);

        if (is_wp_error($response)) {
             wc_add_notice($response->get_error_message(), 'error');
             return array(
                'result'   => 'failure',
             );
        }
        
        // Payment has been initiated, store the CheckoutRequestID for callback verification
        $order->update_meta_data('_pamojapay_checkout_request_id', $response['CheckoutRequestID']);
        $order->save();

        // Mark as on-hold (we're awaiting the payment)
        $order->update_status('on-hold', __('Awaiting PamojaPay (M-Pesa) payment confirmation. Customer has been prompted to enter their PIN.', 'pamojapay-for-woocommerce'));

        // Reduce stock levels
        wc_reduce_stock_levels($order_id);

        // Remove cart
        WC()->cart->empty_cart();

        // Return thankyou redirect
        return array(
            'result'   => 'success',
            'redirect' => $this->get_return_url($order),
        );
    }
}