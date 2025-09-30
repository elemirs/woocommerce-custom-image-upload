<?php
/**
 * Plugin Name: WooCommerce: Emir Edition-1
 * Plugin URI: https://example.com
 * Description: Sepete ekleme sırasında özel görsel yükleme özelliği ekler
 * Version: 1.0.7
 * Author: Your Name
 * Author URI: https://example.com
 * Text Domain: wc-custom-image-upload
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 5.0
 * WC tested up to: 8.0
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

// Plugin version
define('WC_CUSTOM_IMAGE_UPLOAD_VERSION', '1.0.7');
define('WC_CUSTOM_IMAGE_UPLOAD_PATH', plugin_dir_path(__FILE__));
define('WC_CUSTOM_IMAGE_UPLOAD_URL', plugin_dir_url(__FILE__));

class WC_Custom_Image_Upload {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (self::$instance == null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        // Check if WooCommerce is active
        if (!function_exists('WC')) {
            add_action('admin_notices', array($this, 'woocommerce_missing_notice'));
            return;
        }
        
        $this->init();
    }
    
    private function init() {
        // Declare HPOS compatibility
        add_action('before_woocommerce_init', array($this, 'declare_hpos_compatibility'));
        
        // Add admin menu
        add_action('admin_menu', array($this, 'add_admin_menu'));
        
        // Enqueue admin scripts
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
        
        // Enqueue scripts and styles
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
        
        // Add custom field to cart item
        add_filter('woocommerce_add_cart_item_data', array($this, 'add_cart_item_data'), 10, 3);
        
        // Display custom field in cart
        add_filter('woocommerce_get_item_data', array($this, 'display_cart_item_data'), 10, 2);
        
        // Save custom field to order
        add_action('woocommerce_checkout_create_order_line_item', array($this, 'add_order_item_meta'), 10, 4);
        
        // Display in order details
        add_action('woocommerce_order_item_meta_end', array($this, 'display_order_item_meta'), 10, 3);
        
        // Handle image upload
        add_action('wp_ajax_upload_product_image', array($this, 'handle_image_upload'));
        add_action('wp_ajax_nopriv_upload_product_image', array($this, 'handle_image_upload'));
        
        // Handle add to cart with custom image
        add_action('wp_ajax_wc_custom_add_to_cart', array($this, 'handle_add_to_cart'));
        add_action('wp_ajax_nopriv_wc_custom_add_to_cart', array($this, 'handle_add_to_cart'));
        
        // Add modal HTML to footer
        add_action('wp_footer', array($this, 'add_modal_html'));
    }
    
    public function woocommerce_missing_notice() {
        echo '<div class="error"><p>' . __('WooCommerce Custom Image Upload eklentisi çalışmak için WooCommerce\'in aktif olması gerekir.', 'wc-custom-image-upload') . '</p></div>';
    }
    
    /**
     * Declare HPOS compatibility
     */
    public function declare_hpos_compatibility() {
        if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        }
    }
    
    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        add_menu_page(
            __('Sipariş Görselleri', 'wc-custom-image-upload'),
            __('Sipariş Görselleri', 'wc-custom-image-upload'),
            'manage_woocommerce',
            'wc-custom-images',
            array($this, 'admin_page'),
            'dashicons-format-gallery',
            56
        );
    }
    
    /**
     * Enqueue admin scripts
     */
    public function enqueue_admin_scripts($hook) {
        if ($hook !== 'toplevel_page_wc-custom-images') {
            return;
        }
        
        wp_enqueue_style(
            'wc-custom-image-upload-admin-css',
            WC_CUSTOM_IMAGE_UPLOAD_URL . 'assets/css/admin-style.css',
            array(),
            WC_CUSTOM_IMAGE_UPLOAD_VERSION
        );
        
        wp_enqueue_script('jquery');
    }
    
    /**
     * Admin page content
     */
    public function admin_page() {
        ?>
        <div class="wrap wc-custom-images-admin">
            <h1><?php _e('Sipariş Görselleri - Son 100 Sipariş', 'wc-custom-image-upload'); ?></h1>
            
            <div class="wc-custom-images-stats">
                <?php
                $total_images = $this->get_total_images_count();
                $orders_with_images = $this->get_orders_with_images_count();
                ?>
                <div class="stat-box">
                    <div class="stat-number"><?php echo esc_html($total_images); ?></div>
                    <div class="stat-label"><?php _e('Toplam Görsel', 'wc-custom-image-upload'); ?></div>
                </div>
                <div class="stat-box">
                    <div class="stat-number"><?php echo esc_html($orders_with_images); ?></div>
                    <div class="stat-label"><?php _e('Görselli Sipariş', 'wc-custom-image-upload'); ?></div>
                </div>
            </div>
            
            <div class="wc-custom-images-filters">
                <form method="get" action="">
                    <input type="hidden" name="page" value="wc-custom-images">
                    <input type="search" name="search_order" placeholder="<?php _e('Sipariş numarasına göre ara...', 'wc-custom-image-upload'); ?>" value="<?php echo isset($_GET['search_order']) ? esc_attr($_GET['search_order']) : ''; ?>">
                    <button type="submit" class="button"><?php _e('Ara', 'wc-custom-image-upload'); ?></button>
                    <?php if (isset($_GET['search_order'])): ?>
                        <a href="?page=wc-custom-images" class="button"><?php _e('Temizle', 'wc-custom-image-upload'); ?></a>
                    <?php endif; ?>
                </form>
            </div>
            
            <div class="wc-custom-images-grid">
                <?php $this->display_order_images(); ?>
            </div>
        </div>
        <?php
    }
    
    /**
     * Get total images count
     */
    private function get_total_images_count() {
        global $wpdb;
        
        $count = $wpdb->get_var("
            SELECT COUNT(DISTINCT order_item_id)
            FROM {$wpdb->prefix}woocommerce_order_itemmeta
            WHERE meta_key = 'Örnek Görsel'
            AND meta_value != ''
        ");
        
        return $count ? intval($count) : 0;
    }
    
    /**
     * Get orders with images count
     */
    private function get_orders_with_images_count() {
        global $wpdb;
        
        $count = $wpdb->get_var("
            SELECT COUNT(DISTINCT oi.order_id)
            FROM {$wpdb->prefix}woocommerce_order_items oi
            INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim 
                ON oi.order_item_id = oim.order_item_id
            WHERE oim.meta_key = 'Örnek Görsel'
            AND oim.meta_value != ''
        ");
        
        return $count ? intval($count) : 0;
    }
    
    /**
     * Display order images
     */
    private function display_order_images() {
        global $wpdb;
        
        $search_order = isset($_GET['search_order']) ? sanitize_text_field($_GET['search_order']) : '';
        
        // Get orders with custom images
        $query = "
            SELECT 
                oi.order_id,
                oi.order_item_id,
                oi.order_item_name,
                oim.meta_value as image_url,
                o.ID as order_post_id
            FROM {$wpdb->prefix}woocommerce_order_items oi
            INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim 
                ON oi.order_item_id = oim.order_item_id
            LEFT JOIN {$wpdb->posts} o 
                ON oi.order_id = o.ID
            WHERE oim.meta_key = 'Örnek Görsel'
            AND oim.meta_value != ''
        ";
        
        if ($search_order) {
            $query .= $wpdb->prepare(" AND oi.order_id = %d", intval($search_order));
        }
        
        $query .= " ORDER BY oi.order_id DESC LIMIT 100";
        
        $results = $wpdb->get_results($query);
        
        if (empty($results)) {
            echo '<div class="no-images-found">';
            echo '<p>' . __('Henüz görsel yüklenmiş sipariş bulunamadı.', 'wc-custom-image-upload') . '</p>';
            echo '</div>';
            return;
        }
        
        foreach ($results as $item) {
            $order = wc_get_order($item->order_id);
            
            if (!$order) {
                continue;
            }
            
            $order_number = $order->get_order_number();
            $order_date = $order->get_date_created()->format('d.m.Y H:i');
            $order_status = wc_get_order_status_name($order->get_status());
            $customer_name = $order->get_formatted_billing_full_name();
            $order_url = $order->get_edit_order_url();
            
            ?>
            <div class="image-card">
                <div class="image-container">
                    <img src="<?php echo esc_url($item->image_url); ?>" alt="Order Image" loading="lazy">
                    <div class="image-overlay">
                        <a href="<?php echo esc_url($order_url); ?>" target="_blank" class="view-order" title="<?php _e('Sipariş Detayları', 'wc-custom-image-upload'); ?>">
                            <span class="dashicons dashicons-admin-page"></span>
                        </a>
                        <a href="<?php echo esc_url($item->image_url); ?>" target="_blank" class="view-full" title="<?php _e('Görseli Görüntüle', 'wc-custom-image-upload'); ?>">
                            <span class="dashicons dashicons-visibility"></span>
                        </a>
                        <a href="<?php echo esc_url($item->image_url); ?>" download class="download-image" title="<?php _e('Görseli İndir', 'wc-custom-image-upload'); ?>">
                            <span class="dashicons dashicons-download"></span>
                        </a>
                    </div>
                </div>
                <div class="image-details">
                    <div class="order-info">
                        <strong>
                            <a href="<?php echo esc_url($order_url); ?>" target="_blank">
                                <?php printf(__('Sipariş #%s', 'wc-custom-image-upload'), $order_number); ?>
                            </a>
                        </strong>
                        <span class="order-status status-<?php echo esc_attr($order->get_status()); ?>">
                            <?php echo esc_html($order_status); ?>
                        </span>
                    </div>
                    <div class="product-name"><?php echo esc_html($item->order_item_name); ?></div>
                    <div class="meta-info">
                        <span class="customer"><?php echo esc_html($customer_name); ?></span>
                        <span class="date"><?php echo esc_html($order_date); ?></span>
                    </div>
                </div>
            </div>
            <?php
        }
    }
    
    public function enqueue_scripts() {
        if (!is_product() && !is_shop() && !is_cart() && !is_checkout()) {
            return;
        }
        
        // Enqueue CSS
        wp_enqueue_style(
            'wc-custom-image-upload-css',
            WC_CUSTOM_IMAGE_UPLOAD_URL . 'assets/css/style.css',
            array(),
            WC_CUSTOM_IMAGE_UPLOAD_VERSION
        );
        
        // Enqueue JS
        wp_enqueue_script(
            'wc-custom-image-upload-js',
            WC_CUSTOM_IMAGE_UPLOAD_URL . 'assets/js/script.js',
            array('jquery'),
            WC_CUSTOM_IMAGE_UPLOAD_VERSION,
            true
        );
        
        // Localize script
        wp_localize_script('wc-custom-image-upload-js', 'wcCustomImageUpload', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('wc_custom_image_upload_nonce'),
            'cart_url' => wc_get_cart_url(),
            'messages' => array(
                'upload_required' => __('Lütfen bir görsel yükleyin.', 'wc-custom-image-upload'),
                'upload_error' => __('Görsel yüklenirken bir hata oluştu.', 'wc-custom-image-upload'),
                'invalid_file' => __('Geçersiz dosya tipi. Lütfen bir resim dosyası seçin.', 'wc-custom-image-upload'),
            )
        ));
    }
    
    public function add_modal_html() {
        if (!is_product() && !is_shop()) {
            return;
        }
        ?>
        <div id="custom-image-upload-modal" class="custom-modal" style="display: none;">
            <div class="modal-overlay"></div>
            <div class="modal-content">
                <span class="modal-close">&times;</span>
                <h2><?php _e('Örnek Görsel Yükleyin', 'wc-custom-image-upload'); ?></h2>
                <div class="modal-body">
                    <p><?php _e('Lütfen ürün için örnek bir görsel yükleyin:', 'wc-custom-image-upload'); ?></p>
                    
                    <div class="image-upload-area">
                        <div class="upload-box" id="upload-box">
                            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                                <polyline points="17 8 12 3 7 8"></polyline>
                                <line x1="12" y1="3" x2="12" y2="15"></line>
                            </svg>
                            <p><?php _e('Görsel seçmek için tıklayın veya sürükleyin', 'wc-custom-image-upload'); ?></p>
                            <span class="file-info"><?php _e('PNG, JPG, JPEG (Max 5MB)', 'wc-custom-image-upload'); ?></span>
                        </div>
                        <input type="file" id="custom-image-input" accept="image/*" style="display: none;">
                        <div id="image-preview" style="display: none;">
                            <img id="preview-img" src="" alt="Preview">
                            <button type="button" class="remove-image"><?php _e('Kaldır', 'wc-custom-image-upload'); ?></button>
                        </div>
                    </div>
                    
                    <div class="modal-loading" style="display: none;">
                        <div class="spinner"></div>
                        <p><?php _e('Yükleniyor...', 'wc-custom-image-upload'); ?></p>
                    </div>
                    
                    <div class="modal-buttons">
                        <button type="button" class="button cancel-btn"><?php _e('İptal', 'wc-custom-image-upload'); ?></button>
                        <button type="button" class="button button-primary add-to-cart-btn"><?php _e('Sepete Ekle', 'wc-custom-image-upload'); ?></button>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
    
    public function handle_image_upload() {
        check_ajax_referer('wc_custom_image_upload_nonce', 'nonce');
        
        if (!isset($_FILES['custom_image'])) {
            wp_send_json_error(array('message' => __('Dosya bulunamadı.', 'wc-custom-image-upload')));
        }
        
        $file = $_FILES['custom_image'];
        
        // Validate file type
        $allowed_types = array('image/jpeg', 'image/jpg', 'image/png', 'image/gif');
        if (!in_array($file['type'], $allowed_types)) {
            wp_send_json_error(array('message' => __('Geçersiz dosya tipi.', 'wc-custom-image-upload')));
        }
        
        // Validate file size (5MB max)
        if ($file['size'] > 5 * 1024 * 1024) {
            wp_send_json_error(array('message' => __('Dosya boyutu çok büyük. Max 5MB', 'wc-custom-image-upload')));
        }
        
        // Upload file
        require_once(ABSPATH . 'wp-admin/includes/file.php');
        
        $upload_overrides = array('test_form' => false);
        $movefile = wp_handle_upload($file, $upload_overrides);
        
        if ($movefile && !isset($movefile['error'])) {
            wp_send_json_success(array(
                'url' => $movefile['url'],
                'file' => $movefile['file']
            ));
        } else {
            wp_send_json_error(array('message' => $movefile['error']));
        }
    }
    
    public function handle_add_to_cart() {
        check_ajax_referer('wc_custom_image_upload_nonce', 'nonce');
        
        $product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
        $quantity = isset($_POST['quantity']) ? absint($_POST['quantity']) : 1;
        $variation_id = isset($_POST['variation_id']) ? absint($_POST['variation_id']) : 0;
        $custom_image_url = isset($_POST['custom_image_url']) ? esc_url_raw($_POST['custom_image_url']) : '';
        
        if (!$product_id) {
            wp_send_json_error(array('message' => __('Geçersiz ürün.', 'wc-custom-image-upload')));
        }
        
        if (!$custom_image_url) {
            wp_send_json_error(array('message' => __('Görsel yüklemeniz gerekmektedir.', 'wc-custom-image-upload')));
        }
        
        // Add custom image to cart item data
        $cart_item_data = array(
            'custom_image_url' => $custom_image_url,
            'unique_key' => md5(microtime() . rand())
        );
        
        // Add to cart
        $cart_item_key = WC()->cart->add_to_cart($product_id, $quantity, $variation_id, array(), $cart_item_data);
        
        if ($cart_item_key) {
            do_action('woocommerce_ajax_added_to_cart', $product_id);
            
            // Get cart fragments
            ob_start();
            woocommerce_mini_cart();
            $mini_cart = ob_get_clean();
            
            $data = array(
                'fragments' => apply_filters('woocommerce_add_to_cart_fragments', array(
                    'div.widget_shopping_cart_content' => '<div class="widget_shopping_cart_content">' . $mini_cart . '</div>'
                )),
                'cart_hash' => WC()->cart->get_cart_hash()
            );
            
            wp_send_json_success($data);
        } else {
            wp_send_json_error(array('message' => __('Ürün sepete eklenemedi.', 'wc-custom-image-upload')));
        }
    }
    
    public function add_cart_item_data($cart_item_data, $product_id, $variation_id) {
        if (isset($_POST['custom_image_url'])) {
            $cart_item_data['custom_image_url'] = sanitize_text_field($_POST['custom_image_url']);
            // Make each item unique
            $cart_item_data['unique_key'] = md5(microtime() . rand());
        }
        return $cart_item_data;
    }
    
    public function display_cart_item_data($item_data, $cart_item) {
        if (isset($cart_item['custom_image_url'])) {
            $item_data[] = array(
                'name' => __('Örnek Görsel', 'wc-custom-image-upload'),
                'value' => '<img src="' . esc_url($cart_item['custom_image_url']) . '" style="max-width: 100px; max-height: 100px; width: 100px; height: 100px; object-fit: cover; margin-top: 10px; border: 1px solid #ddd; border-radius: 4px; padding: 5px;" />'
            );
        }
        return $item_data;
    }
    
    public function add_order_item_meta($item, $cart_item_key, $values, $order) {
        if (isset($values['custom_image_url'])) {
            $item->add_meta_data(__('Örnek Görsel', 'wc-custom-image-upload'), $values['custom_image_url'], true);
        }
    }
    
    public function display_order_item_meta($item_id, $item, $order) {
        $custom_image = $item->get_meta('Örnek Görsel');
        if ($custom_image) {
            echo '<div class="custom-image-display" style="margin-top: 10px;">';
            echo '<img src="' . esc_url($custom_image) . '" style="max-width: 100px; max-height: 100px; width: 100px; height: 100px; object-fit: cover; border: 1px solid #ddd; border-radius: 4px; padding: 5px; display: block;" />';
            echo '</div>';
        }
    }
}

// Initialize the plugin
add_action('plugins_loaded', array('WC_Custom_Image_Upload', 'get_instance'));
