<?php
/**
 * Plugin Name: Discord Order Notifications
 * Description: Sends WooCommerce order details, including custom form data, to a specified Discord server.
 * Version: 1.2
 * Author: Bilal Ahmed
 */

if (!defined('ABSPATH')) exit;

class WC_Discord_Order_Notifier {
    /**
     * @var self
     */
    private static $instance = null;
    private $webhook_url;

    /**
     * @since 1.0
     * @return self
     */
    public static function instance() {
        if (is_null(self::$instance) || !(self::$instance instanceof self)) {
            self::$instance = new self();
            self::$instance->hooks();
        }
        return self::$instance;
    }

    private function hooks() {
        $this->webhook_url = get_option('wc_discord_webhook_url', '');
        
        add_action('admin_menu', [$this, 'add_settings_page']);
        add_action('woocommerce_thankyou', [$this, 'send_order_to_discord'], 10, 1);
        add_action('woocommerce_order_details_after_order_table', [$this, 'add_custom_form_details'], 10);
    }

    public function add_settings_page() {
        add_options_page(
            'Discord Order Notifier',
            'Discord Order Notifier',
            'manage_options',
            'wc-discord-notifier',
            [$this, 'render_settings_page']
        );
    }

    public function render_settings_page() {
        if (!current_user_can('manage_options')) return;

        if (isset($_POST['wc_discord_webhook_url'])) {
            update_option('wc_discord_webhook_url', sanitize_text_field($_POST['wc_discord_webhook_url']));
            echo '<div class="updated"><p>Webhook URL updated.</p></div>';
        }

        $webhook_url = get_option('wc_discord_webhook_url', '');
        ?>
        <div class="wrap">
            <h1>Discord Order Notifier Settings</h1>
            <form method="POST">
                <label for="wc_discord_webhook_url">Discord Webhook URL:</label>
                <input type="text" name="wc_discord_webhook_url" id="wc_discord_webhook_url" value="<?php echo esc_attr($webhook_url); ?>" style="width: 100%; max-width: 600px;">
                <br><br>
                <button type="submit" class="button button-primary">Save Webhook URL</button>
            </form>
        </div>
        <?php
    }

    public function send_order_to_discord($order_id) {
        if (!$this->webhook_url) return;

        $order = wc_get_order($order_id);
        $order_data = [
            'Order ID' => $order->get_id(),
            'Items' => [],
        ];

        // Retrieve custom form data from order metadata
        $custom_form_data = $order->get_meta('_calculated_form_fields', true);

        if ($custom_form_data) {
            $cleaned_form_data = wp_strip_all_tags($custom_form_data);
            $cleaned_form_data = preg_replace('/(<br>|<br\/??>|\r\n|\r|\n)/', "\n", $cleaned_form_data);
            
            $order_data['Order Details'] = $cleaned_form_data;
        } else {
            $order_data['Order Details'] = 'No custom order details available';
        }

        foreach ($order->get_items() as $item) {
            $order_data['Items'][] = $item->get_name();
        }

        $message = "----------------------------\n";
        $message .= " **New Order Received**\n ";
        $message .= "----------------------------\n\n";

        foreach ($order_data as $key => $value) {
            $message .= is_array($value) ? "**$key:**\n" . implode("\n", $value) . "\n\n" : "**$key:** $value\n";
        }

        $payload = json_encode(['content' => $message]);

        wp_remote_post($this->webhook_url, [
            'method'    => 'POST',
            'headers'   => ['Content-Type' => 'application/json'],
            'body'      => $payload,
        ]);
    }

    public function add_custom_form_details($order) {
        $order_id = $order->get_id();
        $custom_form_data = $order->get_meta('_calculated_form_fields', true);

        echo $custom_form_data ? nl2br(esc_html($custom_form_data)) : '<p>No custom form details available.</p>';
    }
}

WC_Discord_Order_Notifier::instance();