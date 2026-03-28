<?php
/**
 * Plugin Name: Custom Product Validation
 * Plugin URI: https://iconsignings.com
 * Description: Product validation system with custom validation IDs for WooCommerce products. Requires WooCommerce to be installed and active.
 * Version: 1.0.5
 * Author: TAFSIN AHMED MOHIM
 * Author URI: https://tafsinahmed.info
 * License: GPL v2 or later
 * Text Domain: custom-product-validation
 * Requires at least: 5.0
 * Requires PHP: 7.2
 * Requires Plugins: woocommerce
 * WC requires at least: 3.0
 * WC tested up to: 8.5
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Check if WooCommerce is active
 */
function cpv_is_woocommerce_active()
{
    // Check if WooCommerce is in active plugins
    $active_plugins = (array)get_option('active_plugins', array());
    if (is_multisite()) {
        $active_plugins = array_merge($active_plugins, get_site_option('active_sitewide_plugins', array()));
    }

    return in_array('woocommerce/woocommerce.php', $active_plugins) || array_key_exists('woocommerce/woocommerce.php', $active_plugins) || class_exists('WooCommerce');
}

/**
 * Admin notice if WooCommerce is not active
 */
function cpv_woocommerce_missing_notice()
{
?>
    <div class="notice notice-error is-dismissible">
        <p><strong>Custom Product Validation</strong> requires <strong>WooCommerce</strong> to be installed and activated.</p>
        <p><a href="<?php echo admin_url('plugin-install.php?s=woocommerce&tab=search&type=term'); ?>" class="button button-primary">Install WooCommerce</a></p>
    </div>
    <?php
}

/**
 * Check WooCommerce dependency on admin init
 */
function cpv_check_woocommerce_dependency()
{
    if (!cpv_is_woocommerce_active()) {
        add_action('admin_notices', 'cpv_woocommerce_missing_notice');
        // Deactivate the plugin
        deactivate_plugins(plugin_basename(__FILE__));
        if (isset($_GET['activate'])) {
            unset($_GET['activate']);
        }
    }
}
add_action('admin_init', 'cpv_check_woocommerce_dependency');

// Define plugin constants
define('CPV_VERSION', '1.0.0');
define('CPV_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('CPV_PLUGIN_URL', plugin_dir_url(__FILE__));

class Custom_Product_Validation
{

    private static $instance = null;

    /**
     * Get singleton instance
     */
    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Initialize the plugin
     */
    public function __construct()
    {
        // Register custom post type
        add_action('init', array($this, 'register_validation_post_type'));

        // Admin notices
        add_action('admin_notices', array($this, 'validation_id_saved_notice'));

        // Add validation management page
        add_action('admin_menu', array($this, 'add_validation_page'));

        // Add quick button on "All Validations" list screen
        add_action('restrict_manage_posts', array($this, 'output_add_edit_validation_button'));
        add_action('admin_head', array($this, 'output_validation_list_button_css'));

        // Add field management page
        add_action('admin_menu', array($this, 'add_fields_page'));

        // Add settings page
        add_action('admin_menu', array($this, 'add_settings_page'));
        add_action('admin_init', array($this, 'register_settings'));

        // Add custom field to WooCommerce products - multiple locations for reliability
        add_action('woocommerce_product_options_general_product_data', array($this, 'add_validation_id_field'));
        add_action('woocommerce_product_options_sku', array($this, 'add_validation_id_field_sku'));

        // Add simple meta box as reliable backup (commented out - using General tab instead)
        // add_action('add_meta_boxes', array($this, 'add_simple_meta_box'));

        // Save custom field - MULTIPLE APPROACHES
        // Approach 1: WooCommerce hook
        add_action('woocommerce_process_product_meta', array($this, 'save_validation_fields_direct'), 10);

        // Approach 2: WordPress save_post hook  
        add_action('save_post_product', array($this, 'save_validation_fields_direct'), 10);

        // Approach 3: WooCommerce admin product object (most reliable for WC)
        add_action('woocommerce_admin_process_product_object', array($this, 'save_via_product_object'), 10);

        // AJAX handlers
        add_action('wp_ajax_validate_product_id', array($this, 'ajax_validate_product_id'));
        add_action('wp_ajax_nopriv_validate_product_id', array($this, 'ajax_validate_product_id'));

        // Enqueue scripts and styles
        add_action('wp_enqueue_scripts', array($this, 'enqueue_frontend_assets'));
        add_filter('the_content', array($this, 'detect_shortcodes_in_content'), 1); // Early priority
        add_filter('render_block', array($this, 'process_shortcodes_in_block'), 10, 2); // Process shortcodes in blocks
        add_action('wp_head', array($this, 'output_custom_colors_css'));
        add_action('admin_head', array($this, 'output_custom_colors_css'));
        add_action('admin_bar_menu', array($this, 'add_admin_bar_menu'), 100);
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));

        // When product is saved, create/update validation post (runs AFTER save functions)
        add_action('woocommerce_process_product_meta', array($this, 'sync_validation_post'), 20);
        add_action('save_post_product', array($this, 'sync_validation_post'), 20);

        // Custom admin columns for validation post type
        add_filter('manage_product_validation_posts_columns', array($this, 'set_custom_columns'));
        add_action('manage_product_validation_posts_custom_column', array($this, 'custom_column_content'), 10, 2);
        add_filter('manage_edit-product_validation_sortable_columns', array($this, 'sortable_columns'));

        // Display validation ID on order details pages
        add_action('woocommerce_order_item_meta_end', array($this, 'display_validation_id_in_order'), 10, 4);
        add_action('woocommerce_thankyou', array($this, 'display_validation_ids_after_order'), 10, 1);
        add_action('woocommerce_view_order', array($this, 'display_validation_ids_after_order'), 10, 1);

        // Add validation ID to order emails
        add_action('woocommerce_order_item_meta_end', array($this, 'add_validation_id_to_email'), 10, 4);

        // Elementor widget: ICON COA Verification
        add_action('elementor/widgets/register', array($this, 'register_elementor_widgets'));

        // Shared popup for all widgets
        add_action('wp_footer', array($this, 'render_shared_popup'));
    }

    /**
     * Render shared popup HTML in footer
     */
    public function render_shared_popup()
    {
        // Only on frontend
        if (is_admin()) {
            return;
        }

        $assets_url = CPV_PLUGIN_URL . 'assets/';
        $popup_logo_url = $assets_url . 'logo.png';
        $verify_another_url = get_option('cpv_verify_another_url', '');

        // Use standard IDs that we will standardize in JS
        ?>
        <div id="cpv-shared-popup" class="cpv-popup cpv-popup-verified" style="display: none;">
            <div class="cpv-popup-overlay"></div>
            <div class="cpv-popup-content cpv-popup-verified-content">
                <span class="cpv-popup-close">&times;</span>
                <div class="cpv-popup-header">
                    <div class="cpv-popup-header-left">
                        <div class="cpv-popup-shield">
                            <img src="<?php echo esc_url($assets_url . 'Icon2.png'); ?>" alt="<?php echo esc_attr__('Verified', 'custom-product-validation'); ?>" />
                        </div>
                        <div class="cpv-popup-header-text">
                            <div class="cpv-popup-banner">VERIFIED AUTHENTIC</div>
                            <div class="cpv-popup-header-divider"></div>
                            <div class="cpv-popup-verification-id"><?php echo esc_html__('VERIFICATION ID:', 'custom-product-validation'); ?> <span id="cpv-popup-validation-id"></span></div>
                        </div>
                    </div>
                    <div class="cpv-popup-logo">
                        <img src="<?php echo esc_url($popup_logo_url); ?>" alt="<?php echo esc_attr__('ICON WITNESSED', 'custom-product-validation'); ?>" />
                    </div>
                </div>
                <div class="cpv-popup-divider"></div>
                <div class="cpv-popup-product-section">
                    <div class="cpv-popup-left-column">
                        <img id="cpv-popup-product-image" class="cpv-popup-product-image" src="" alt="" style="display:none;">
                    </div>
                    <div class="cpv-popup-right-column">
                        <div id="cpv-popup-custom-fields" class="cpv-popup-custom-fields"></div>
                        <div class="cpv-popup-detail-item cpv-detail-autograph" id="cpv-detail-autograph-box" style="display:none;">
                            <span class="cpv-detail-label">AUTOGRAPH:</span>
                            <strong id="cpv-popup-autograph"></strong>
                        </div>
                        <div class="cpv-popup-product-box">
                            <span class="cpv-detail-label">PRODUCT:</span>
                            <strong id="cpv-popup-product-name"></strong>
                        </div>
                        <div class="cpv-popup-detail-item" id="cpv-detail-event-box" style="display:none;">
                            <span class="cpv-detail-label">EVENT:</span>
                            <strong id="cpv-popup-event"></strong>
                        </div>
                        <div class="cpv-popup-detail-item" id="cpv-detail-date-box" style="display:none;">
                            <span class="cpv-detail-label">DATE:</span>
                            <strong id="cpv-popup-date"></strong>
                        </div>
                    </div>
                </div>
                
                <div class="cpv-popup-footer-info">
                    <div class="cpv-footer-left">
                        <span id="cpv-current-date"><?php echo date('h:i A'); ?></span>
                    </div>
                    <div class="cpv-footer-center">
                        <span><?php echo esc_html__('ICON Signings', 'custom-product-validation'); ?></span>
                    </div>
                    <div class="cpv-footer-right">
                        <span class="cpv-print-site-url"><?php echo esc_html(untrailingslashit(home_url())); ?></span>
                    </div>
                </div>

                <div class="cpv-popup-actions">
                    <button type="button" class="cpv-popup-verify-another cpv-btn-print">PRINT</button>
                    <button type="button" class="cpv-popup-verify-another cpv-btn-verify-another">VERIFY ANOTHER ITEM</button>
                </div>
            </div>
        </div>

        <div id="cpv-shared-loading" class="cpv-loading" style="display: none;">
            <div class="cpv-loading-overlay"></div>
            <div class="cpv-loading-content">
                <div class="cpv-spinner"></div>
                <p class="cpv-loading-text"><?php esc_html_e('Verifying, please wait...', 'custom-product-validation'); ?></p>
            </div>
        </div>
        <script>
            jQuery(document).ready(function($) {
                // Update time dynamically based on user's location
                function updateDynamicTime() {
                    try {
                        const now = new Date();
                        const options = { 
                            hour: '2-digit', 
                            minute: '2-digit', 
                            hour12: true
                        };
                        
                        // Get user's locale-based time
                        const formatter = new Intl.DateTimeFormat('en-US', options);
                        const formattedTime = formatter.format(now);
                        
                        if (formattedTime) {
                            $('#cpv-current-date').text(formattedTime);
                        }
                    } catch (e) {
                        console.error('Error updating dynamic time:', e);
                    }
                }
                
                updateDynamicTime();
                setInterval(updateDynamicTime, 1000);

                $('.cpv-btn-verify-another').on('click', function() {
                    var verifyUrl = '<?php echo esc_js($verify_another_url); ?>';
                    if (verifyUrl) {
                        window.location.href = verifyUrl;
                    } else {
                        $('#cpv-shared-popup').fadeOut(300);
                        $('body').css('overflow', '');
                    }
                });
                $('.cpv-btn-print').on('click', function() {
                    window.print();
                });
            });
        </script>
        <?php
    }

    /**
     * Register Elementor widgets (ICON COA Verification)
     */
    public function register_elementor_widgets($widgets_manager)
    {
        if (!did_action('elementor/loaded')) {
            return;
        }
        require_once CPV_PLUGIN_DIR . 'elementor/widget-icon-coa-verification.php';
        require_once CPV_PLUGIN_DIR . 'elementor/widget-product-validation.php';
        $widgets_manager->register(new \CPV_Elementor_Widget_Icon_COA());
        $widgets_manager->register(new \CPV_Elementor_Widget_Product_Validation());
    }


    /**
     * Add validation management page
     */
    public function add_validation_page()
    {
        add_submenu_page(
            'edit.php?post_type=product_validation',
            'Add/Edit Validation ID',
            'Add/Edit Validation ID',
            'manage_options',
            'cpv-add-validation',
            array($this, 'render_validation_page')
        );
    }

    /**
     * Add a small "Add/Edit Validation ID" button on the list screen
     */
    public function output_add_edit_validation_button()
    {
        global $typenow;
        if ($typenow !== 'product_validation') {
            return;
        }
        if (!current_user_can('manage_options')) {
            return;
        }
        $url = admin_url('admin.php?page=cpv-add-validation');
        echo '<a href="' . esc_url($url) . '" class="button cpv-add-edit-validation-btn">' . esc_html__('Add/Edit Validation ID', 'custom-product-validation') . '</a>';
    }

    /**
     * Small button styling (only on "All Validations" screen)
     */
    public function output_validation_list_button_css()
    {
        if (!function_exists('get_current_screen')) {
            return;
        }
        $screen = get_current_screen();
        if (!$screen || $screen->id !== 'edit-product_validation') {
            return;
        }
?>
        <style>
            .cpv-add-edit-validation-btn.button{
                padding: 1px 8px;
                min-height: 0;
                height: auto;
                line-height: 1.6;
                font-size: 11px;
                border-color: #C68A25;
            }
            .cpv-add-edit-validation-btn.button:hover{
                border-color: #C68A25;
            }
            .cpv-add-edit-validation-btn.button:focus{
                border-color: #C68A25;
                box-shadow: 0 0 0 1px #C68A25, 0 0 0 3px rgba(198, 138, 37, 0.25);
            }
        </style>
        <?php
    }

    /**
     * Render validation management page
     */
    public function render_validation_page()
    {
        include CPV_PLUGIN_DIR . 'add-validation.php';
    }

    /**
     * Add fields management page
     */
    public function add_fields_page()
    {
        add_submenu_page(
            'edit.php?post_type=product_validation',
            'Manage Fields',
            'Manage Fields',
            'manage_options',
            'cpv-fields',
            array($this, 'render_fields_page')
        );
    }

    /**
     * Render fields management page
     */
    public function render_fields_page()
    {
        // Handle add new field
        if (isset($_POST['cpv_add_field']) && check_admin_referer('cpv_add_field_nonce', 'cpv_add_field_field')) {
            $new_key = sanitize_key($_POST['new_field_key']);
            $new_label = sanitize_text_field($_POST['new_field_label']);

            if (!empty($new_key) && !empty($new_label)) {
                $fields_settings = get_option('cpv_fields_settings', array());

                if (!isset($fields_settings[$new_key])) {
                    $fields_settings[$new_key] = array(
                        'enabled' => 1,
                        'label' => $new_label,
                        'placeholder' => '',
                        'required' => 0,
                        'custom' => 1, // Mark as custom field
                    );
                    update_option('cpv_fields_settings', $fields_settings);
                    echo '<div class="notice notice-success is-dismissible cpv-notice-fade-in"><p><strong>New field added successfully!</strong></p></div>';
                }
                else {
                    echo '<div class="notice notice-error is-dismissible"><p><strong>Error:</strong> Field key already exists!</p></div>';
                }
            }
        }

        // Handle delete field
        if (isset($_GET['delete_field']) && check_admin_referer('cpv_delete_field_' . $_GET['delete_field'], 'cpv_delete_nonce')) {
            $fields_settings = get_option('cpv_fields_settings', array());
            $field_to_delete = sanitize_key($_GET['delete_field']);

            if (isset($fields_settings[$field_to_delete]) && isset($fields_settings[$field_to_delete]['custom'])) {
                unset($fields_settings[$field_to_delete]);
                update_option('cpv_fields_settings', $fields_settings);
                echo '<div class="notice notice-success is-dismissible cpv-notice-fade-in"><p><strong>Field deleted successfully!</strong></p></div>';
            }
        }

        // Handle form submission
        if (isset($_POST['cpv_save_fields']) && check_admin_referer('cpv_fields_save', 'cpv_fields_nonce')) {
            $fields_settings = array();

            // Process existing fields
            if (isset($_POST['field'])) {
                foreach ($_POST['field'] as $field_key => $field_data) {
                    $fields_settings[$field_key] = array(
                        'enabled' => isset($field_data['enabled']) ? 1 : 0,
                        'label' => sanitize_text_field($field_data['label']),
                        'placeholder' => sanitize_text_field($field_data['placeholder']),
                        'required' => isset($field_data['required']) ? 1 : 0,
                    );

                    // Preserve custom field marker
                    $old_settings = get_option('cpv_fields_settings', array());
                    if (isset($old_settings[$field_key]['custom'])) {
                        $fields_settings[$field_key]['custom'] = 1;
                    }
                }
            }

            update_option('cpv_fields_settings', $fields_settings);
            echo '<div class="notice notice-success is-dismissible cpv-notice-fade-in"><p><strong>Fields settings saved successfully!</strong></p></div>';
        }

        // Get current settings
        $fields_settings = get_option('cpv_fields_settings', array(
            'validation_id' => array(
                'enabled' => 1,
                'label' => 'Product Validation ID',
                'placeholder' => 'e.g., A12345',
                'required' => 1,
            ),
            'autograph' => array(
                'enabled' => 1,
                'label' => 'Autograph',
                'placeholder' => 'e.g., Tony Bennett',
                'required' => 0,
            ),
            'date' => array(
                'enabled' => 1,
                'label' => 'Date',
                'placeholder' => 'e.g., 2024-01-20',
                'required' => 0,
            ),
        ));
?>
        <div class="wrap cpv-settings-wrap">
            <div class="cpv-settings-header">
                <span class="dashicons dashicons-admin-generic cpv-header-icon"></span>
                <h1>Manage Custom Fields</h1>
                <p class="cpv-subtitle">Configure which fields appear on the product edit page and verification popup</p>
            </div>
            
            <div class="cpv-info-banner">
                <span class="dashicons dashicons-info"></span>
                <div>
                    <strong>Default Fields:</strong> Cannot be deleted, only shown/hidden using the toggle.
                    <strong>Custom Fields:</strong> Can be renamed, edited, and permanently deleted.
                </div>
            </div>
            
            <!-- Add New Field Form -->
            <div class="cpv-add-field-card">
                <h2><span class="dashicons dashicons-plus-alt"></span> Add New Field</h2>
                <form method="post" action="" class="cpv-add-field-form">
                    <?php wp_nonce_field('cpv_add_field_nonce', 'cpv_add_field_field'); ?>
                    <div class="cpv-add-field-inputs">
                        <div class="cpv-add-field-col">
                            <label>Field Key (no spaces)</label>
                            <input type="text" name="new_field_key" placeholder="e.g., certificate_number" required pattern="[a-z0-9_]+" class="cpv-field-input">
                            <small>Only lowercase letters, numbers, and underscores</small>
                        </div>
                        <div class="cpv-add-field-col">
                            <label>Field Label</label>
                            <input type="text" name="new_field_label" placeholder="e.g., Certificate Number" required class="cpv-field-input">
                            <small>How the field appears on the product page</small>
                        </div>
                        <div class="cpv-add-field-col">
                            <button type="submit" name="cpv_add_field" class="cpv-btn-primary">
                                <span class="dashicons dashicons-plus"></span>
                                Add Field
                            </button>
                        </div>
                    </div>
                </form>
            </div>
            
            <form method="post" action="">
                <?php wp_nonce_field('cpv_fields_save', 'cpv_fields_nonce'); ?>
                
                <div class="cpv-fields-container">
                    <?php foreach ($fields_settings as $field_key => $field_data): ?>
                        <div class="cpv-field-item">
                            <div class="cpv-field-header">
                                <label class="cpv-field-toggle">
                                    <input type="checkbox" 
                                           name="field[<?php echo esc_attr($field_key); ?>][enabled]" 
                                           value="1" 
                                           <?php checked($field_data['enabled'], 1); ?>
                                           class="cpv-toggle-checkbox">
                                    <span class="cpv-toggle-slider"></span>
                                </label>
                                <h3 class="cpv-field-title"><?php echo esc_html($field_data['label']); ?></h3>
                                <span class="cpv-field-key">Key: <?php echo esc_html($field_key); ?></span>
                                <?php if (isset($field_data['custom']) && $field_data['custom']): ?>
                                    <span class="cpv-field-badge cpv-badge-custom">Custom</span>
                                    <a href="<?php echo wp_nonce_url(add_query_arg('delete_field', $field_key), 'cpv_delete_field_' . $field_key, 'cpv_delete_nonce'); ?>" 
                                       class="cpv-delete-field" 
                                       onclick="return confirm('Are you sure you want to delete this field? All data will be lost.');">
                                        <span class="dashicons dashicons-trash"></span>
                                    </a>
                                <?php
            else: ?>
                                    <span class="cpv-field-badge cpv-badge-default">Default</span>
                                    <span class="cpv-field-note" title="Default fields cannot be deleted, only hidden">
                                        <span class="dashicons dashicons-lock"></span>
                                    </span>
                                <?php
            endif; ?>
                            </div>
                            
                            <div class="cpv-field-body">
                                <div class="cpv-field-row">
                                    <div class="cpv-field-col">
                                        <label>Field Label</label>
                                        <input type="text" 
                                               name="field[<?php echo esc_attr($field_key); ?>][label]" 
                                               value="<?php echo esc_attr($field_data['label']); ?>" 
                                               class="cpv-field-input"
                                               placeholder="Enter field label">
                                    </div>
                                    <div class="cpv-field-col">
                                        <label>Placeholder Text</label>
                                        <input type="text" 
                                               name="field[<?php echo esc_attr($field_key); ?>][placeholder]" 
                                               value="<?php echo esc_attr($field_data['placeholder']); ?>" 
                                               class="cpv-field-input"
                                               placeholder="Enter placeholder">
                                    </div>
                                </div>
                                
                                <div class="cpv-field-row">
                                    <label class="cpv-checkbox-label">
                                        <input type="checkbox" 
                                               name="field[<?php echo esc_attr($field_key); ?>][required]" 
                                               value="1" 
                                               <?php checked($field_data['required'], 1); ?>>
                                        <span>Required Field</span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    <?php
        endforeach; ?>
                </div>
                
                <div class="cpv-form-actions">
                    <button type="submit" name="cpv_save_fields" class="cpv-btn-primary cpv-btn-save">
                        <span class="dashicons dashicons-saved"></span>
                        Save Field Settings
                    </button>
                </div>
            </form>
        </div>
        
        <style>
            .cpv-info-banner {
                display: flex;
                align-items: center;
                gap: 16px;
                padding: 18px 24px;
                background: linear-gradient(135deg, #e3f2fd 0%, #bbdefb 100%);
                border-left: 4px solid #2196F3;
                border-radius: 8px;
                margin: 20px 0;
                box-shadow: 0 2px 8px rgba(33, 150, 243, 0.15);
                animation: cpvInfoSlideIn 0.5s ease-out;
            }
            
            .cpv-info-banner .dashicons {
                font-size: 24px;
                width: 24px;
                height: 24px;
                color: #2196F3;
                flex-shrink: 0;
            }
            
            .cpv-info-banner div {
                color: #1565C0;
                font-size: 14px;
                line-height: 1.6;
            }
            
            .cpv-info-banner strong {
                color: #0d47a1;
                font-weight: 700;
                margin-right: 6px;
            }
            
            .cpv-info-banner strong:not(:first-of-type) {
                margin-left: 16px;
            }
            
            @keyframes cpvInfoSlideIn {
                from {
                    opacity: 0;
                    transform: translateY(-10px);
                }
                to {
                    opacity: 1;
                    transform: translateY(0);
                }
            }
            
            .cpv-add-field-card {
                background: linear-gradient(135deg, #ffffff 0%, #f8f9fa 100%);
                border: 2px solid transparent;
                background-image: 
                    linear-gradient(white, white),
                    linear-gradient(135deg, #FFD08E 0%, #FF9A3C 100%);
                background-origin: border-box;
                background-clip: padding-box, border-box;
                border-radius: 12px;
                padding: 20px 25px;
                margin-top: 20px;
                animation: cpvSlideUp 0.4s ease-out;
                box-shadow: 0 2px 12px rgba(255, 154, 60, 0.12);
                position: relative;
                overflow: hidden;
            }
            
            .cpv-add-field-card::before {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background: linear-gradient(135deg, rgba(255, 208, 142, 0.05) 0%, rgba(255, 154, 60, 0.05) 100%);
                pointer-events: none;
            }
            
            .cpv-add-field-card h2 {
                margin: 0 0 18px 0;
                color: #2c1810;
                font-size: 17px;
                font-weight: 700;
                display: flex;
                align-items: center;
                gap: 10px;
                position: relative;
                padding-bottom: 12px;
                border-bottom: 1px solid rgba(255, 208, 142, 0.3);
            }
            
            .cpv-add-field-card h2 .dashicons {
                background: linear-gradient(135deg, #FFD08E 0%, #FF9A3C 100%);
                color: #2c1810;
                font-size: 20px;
                width: 34px;
                height: 34px;
                display: flex;
                align-items: center;
                justify-content: center;
                border-radius: 8px;
                box-shadow: 0 2px 8px rgba(255, 154, 60, 0.3);
                animation: cpvPulse 2s ease-in-out infinite;
            }
            
            @keyframes cpvPulse {
                0%, 100% {
                    transform: scale(1);
                    box-shadow: 0 4px 12px rgba(255, 154, 60, 0.3);
                }
                50% {
                    transform: scale(1.05);
                    box-shadow: 0 6px 20px rgba(255, 154, 60, 0.5);
                }
            }
            
            .cpv-add-field-form {
                position: relative;
            }
            
            .cpv-add-field-inputs {
                display: grid;
                grid-template-columns: 1fr 1fr auto;
                gap: 15px;
                align-items: flex-end;
            }
            
            .cpv-add-field-col {
                position: relative;
                display: flex;
                flex-direction: column;
            }
            
            .cpv-add-field-col:last-child {
                padding-bottom: 0;
                justify-content: flex-end;
            }
            
            .cpv-add-field-col label {
                display: block;
                margin-bottom: 8px;
                font-weight: 600;
                color: #2c1810;
                font-size: 13px;
                display: flex;
                align-items: center;
                gap: 5px;
            }
            
            .cpv-add-field-col label::before {
                content: '';
                width: 3px;
                height: 14px;
                background: linear-gradient(135deg, #FFD08E 0%, #FF9A3C 100%);
                border-radius: 2px;
            }
            
            .cpv-add-field-col small {
                display: block;
                margin-top: 4px;
                color: #6c757d;
                font-size: 11px;
                font-style: italic;
            }
            
            .cpv-fields-container {
                display: grid;
                gap: 20px;
                margin-top: 20px;
            }
            
            .cpv-field-item {
                background: linear-gradient(135deg, #ffffff 0%, #fefefe 100%);
                border-radius: 16px;
                box-shadow: 0 4px 16px rgba(0,0,0,0.06);
                overflow: hidden;
                transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
                animation: cpvSlideUp 0.4s ease-out;
                border: 2px solid transparent;
                position: relative;
            }
            
            .cpv-field-item::before {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                width: 4px;
                height: 100%;
                background: linear-gradient(135deg, #FFD08E 0%, #FF9A3C 100%);
                opacity: 0;
                transition: opacity 0.3s ease;
            }
            
            .cpv-field-item:hover {
                box-shadow: 0 8px 32px rgba(255, 154, 60, 0.15);
                transform: translateY(-4px);
                border-color: rgba(255, 208, 142, 0.3);
            }
            
            .cpv-field-item:hover::before {
                opacity: 1;
            }
            
            .cpv-field-header {
                padding: 24px 30px;
                background: linear-gradient(135deg, #f8f9fa 0%, #ffffff 100%);
                border-bottom: 2px solid rgba(255, 208, 142, 0.2);
                display: flex;
                align-items: center;
                gap: 18px;
                position: relative;
                overflow: hidden;
            }
            
            .cpv-field-header::after {
                content: '';
                position: absolute;
                bottom: 0;
                left: 0;
                width: 100%;
                height: 2px;
                background: linear-gradient(90deg, #FFD08E 0%, #FF9A3C 50%, #FFD08E 100%);
                transform: scaleX(0);
                transition: transform 0.3s ease;
            }
            
            .cpv-field-item:hover .cpv-field-header::after {
                transform: scaleX(1);
            }
            
            .cpv-field-toggle {
                position: relative;
                display: inline-block;
                width: 56px;
                height: 30px;
                margin: 0;
            }
            
            .cpv-toggle-checkbox {
                opacity: 0;
                width: 0;
                height: 0;
            }
            
            .cpv-toggle-slider {
                position: absolute;
                cursor: pointer;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background-color: #d1d5db;
                transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
                border-radius: 30px;
                box-shadow: inset 0 2px 4px rgba(0, 0, 0, 0.1);
            }
            
            .cpv-toggle-slider:before {
                position: absolute;
                content: "";
                height: 24px;
                width: 24px;
                left: 3px;
                bottom: 3px;
                background-color: white;
                transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
                border-radius: 50%;
                box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
            }
            
            .cpv-toggle-slider:hover {
                background-color: #b0b5c1;
            }
            
            .cpv-toggle-checkbox:checked + .cpv-toggle-slider {
                background: linear-gradient(135deg, #FFD08E 0%, #FF9A3C 100%);
                box-shadow: inset 0 2px 4px rgba(0, 0, 0, 0.05), 0 0 12px rgba(255, 154, 60, 0.3);
            }
            
            .cpv-toggle-checkbox:checked + .cpv-toggle-slider:before {
                transform: translateX(26px);
                box-shadow: 0 2px 12px rgba(255, 154, 60, 0.4);
            }
            
            .cpv-toggle-checkbox:checked + .cpv-toggle-slider:hover {
                background: linear-gradient(135deg, #FFE0A8 0%, #FFB65C 100%);
            }
            
            .cpv-field-title {
                margin: 0;
                font-size: 19px;
                font-weight: 700;
                color: #2c1810;
                flex: 1;
                letter-spacing: -0.3px;
                transition: color 0.3s ease;
            }
            
            .cpv-field-item:hover .cpv-field-title {
                color: #FF9A3C;
            }
            
            .cpv-field-key {
                font-size: 12px;
                color: #6c757d;
                background: linear-gradient(135deg, rgba(255, 208, 142, 0.15) 0%, rgba(255, 208, 142, 0.25) 100%);
                padding: 6px 14px;
                border-radius: 8px;
                font-family: 'Courier New', monospace;
                font-weight: 600;
                border: 1px solid rgba(255, 208, 142, 0.3);
                transition: all 0.3s ease;
            }
            
            .cpv-field-item:hover .cpv-field-key {
                background: linear-gradient(135deg, rgba(255, 208, 142, 0.25) 0%, rgba(255, 208, 142, 0.35) 100%);
                border-color: rgba(255, 208, 142, 0.5);
            }
            
            .cpv-field-badge {
                font-size: 11px;
                padding: 6px 14px;
                border-radius: 16px;
                font-weight: 700;
                text-transform: uppercase;
                letter-spacing: 0.8px;
            }
            
            .cpv-badge-custom {
                color: #2c1810;
                background: linear-gradient(135deg, #FFD08E 0%, #FF9A3C 100%);
                box-shadow: 0 2px 8px rgba(255, 154, 60, 0.3);
                animation: cpvBadgePulse 3s ease-in-out infinite;
            }
            
            .cpv-badge-default {
                color: white;
                background: linear-gradient(135deg, #4CAF50 0%, #45a049 100%);
                box-shadow: 0 2px 8px rgba(76, 175, 80, 0.3);
                animation: cpvDefaultBadgePulse 3s ease-in-out infinite;
            }
            
            @keyframes cpvBadgePulse {
                0%, 100% {
                    box-shadow: 0 2px 8px rgba(255, 154, 60, 0.3);
                }
                50% {
                    box-shadow: 0 4px 16px rgba(255, 154, 60, 0.5);
                }
            }
            
            @keyframes cpvDefaultBadgePulse {
                0%, 100% {
                    box-shadow: 0 2px 8px rgba(76, 175, 80, 0.3);
                }
                50% {
                    box-shadow: 0 4px 16px rgba(76, 175, 80, 0.5);
                }
            }
            
            .cpv-field-note {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                width: 28px;
                height: 28px;
                background: linear-gradient(135deg, #6c757d 0%, #495057 100%);
                color: white;
                border-radius: 50%;
                margin-left: 8px;
                box-shadow: 0 2px 6px rgba(108, 117, 125, 0.3);
                cursor: help;
                transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            }
            
            .cpv-field-note:hover {
                transform: scale(1.15) rotate(5deg);
                box-shadow: 0 4px 12px rgba(108, 117, 125, 0.5);
                background: linear-gradient(135deg, #495057 0%, #343a40 100%);
            }
            
            .cpv-field-note .dashicons {
                font-size: 14px;
                width: 14px;
                height: 14px;
                line-height: 1;
            }
            
            .cpv-delete-field {
                color: #dc3545;
                text-decoration: none;
                padding: 8px 12px;
                border-radius: 10px;
                transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
                display: inline-flex;
                align-items: center;
                justify-content: center;
                margin-left: auto;
                background: rgba(220, 53, 69, 0.08);
                border: 2px solid transparent;
            }
            
            .cpv-delete-field:hover {
                background: rgba(220, 53, 69, 0.15);
                color: #c82333;
                transform: scale(1.1) rotate(5deg);
                border-color: rgba(220, 53, 69, 0.3);
                box-shadow: 0 4px 12px rgba(220, 53, 69, 0.2);
            }
            
            .cpv-delete-field:active {
                transform: scale(0.95);
            }
            
            .cpv-delete-field .dashicons {
                font-size: 20px;
                transition: transform 0.3s ease;
            }
            
            .cpv-delete-field:hover .dashicons {
                transform: rotate(-10deg);
            }
            
            .cpv-field-body {
                padding: 30px;
                background: linear-gradient(135deg, #fefefe 0%, #ffffff 100%);
                position: relative;
            }
            
            .cpv-field-body::before {
                content: '';
                position: absolute;
                top: 0;
                left: 30px;
                right: 30px;
                height: 1px;
                background: linear-gradient(90deg, transparent 0%, rgba(255, 208, 142, 0.3) 50%, transparent 100%);
            }
            
            .cpv-field-row {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
                gap: 24px;
                margin-bottom: 24px;
                padding: 16px;
                background: rgba(255, 208, 142, 0.02);
                border-radius: 10px;
                border: 1px solid rgba(255, 208, 142, 0.1);
                transition: all 0.3s ease;
            }
            
            .cpv-field-row:hover {
                background: rgba(255, 208, 142, 0.05);
                border-color: rgba(255, 208, 142, 0.2);
            }
            
            .cpv-field-row:last-child {
                margin-bottom: 0;
                padding: 16px;
                background: linear-gradient(135deg, rgba(255, 208, 142, 0.08) 0%, rgba(255, 154, 60, 0.05) 100%);
                border: 1px dashed rgba(255, 208, 142, 0.3);
            }
            
            .cpv-field-col {
                position: relative;
            }
            
            .cpv-field-col label {
                display: flex;
                align-items: center;
                gap: 8px;
                margin-bottom: 10px;
                font-weight: 700;
                color: #2c1810;
                font-size: 14px;
                position: relative;
                padding-left: 2px;
            }
            
            .cpv-field-col label::before {
                content: '';
                width: 4px;
                height: 16px;
                background: linear-gradient(135deg, #FFD08E 0%, #FF9A3C 100%);
                border-radius: 2px;
                box-shadow: 0 2px 4px rgba(255, 154, 60, 0.3);
            }
            
            .cpv-field-col label::after {
                content: '';
                position: absolute;
                bottom: -4px;
                left: 0;
                right: 0;
                height: 2px;
                background: linear-gradient(90deg, rgba(255, 208, 142, 0.4) 0%, transparent 100%);
                border-radius: 1px;
            }
            
            .cpv-field-input {
                width: 100%;
                padding: 12px 16px;
                border: 2px solid #e9ecef;
                border-radius: 10px;
                font-size: 14px;
                transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
                background: linear-gradient(135deg, #ffffff 0%, #fefefe 100%);
                font-weight: 500;
                box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
                position: relative;
            }
            
            .cpv-field-input:hover {
                border-color: #FFD08E;
                box-shadow: 0 4px 16px rgba(255, 208, 142, 0.2);
                transform: translateY(-1px);
            }
            
            .cpv-field-input:focus {
                outline: none;
                border-color: #FF9A3C;
                background: #fff;
                box-shadow: 0 0 0 4px rgba(255, 208, 142, 0.25), 0 6px 20px rgba(255, 154, 60, 0.25);
                transform: translateY(-2px);
            }
            
            .cpv-field-input::placeholder {
                color: #adb5bd;
                font-weight: 400;
                font-style: italic;
            }
            
            .cpv-add-field-col .cpv-field-input {
                background: linear-gradient(135deg, #ffffff 0%, #fefefe 100%);
                border-width: 2px;
                padding: 10px 14px;
                font-size: 13px;
                height: 40px;
                box-sizing: border-box;
            }
            
            .cpv-add-field-col .cpv-field-input:focus {
                background: #fff;
            }
            
            .cpv-checkbox-label {
                display: inline-flex;
                align-items: center;
                gap: 10px;
                cursor: pointer;
                font-weight: 600;
                color: #495057;
                padding: 8px 14px;
                border-radius: 8px;
                transition: all 0.3s ease;
                background: rgba(255, 208, 142, 0.05);
            }
            
            .cpv-checkbox-label:hover {
                background: rgba(255, 208, 142, 0.15);
                color: #2c1810;
            }
            
            .cpv-checkbox-label input[type="checkbox"] {
                width: 20px;
                height: 20px;
                cursor: pointer;
                accent-color: #FF9A3C;
                border-radius: 4px;
            }
            
            .cpv-add-field-col .cpv-btn-primary {
                padding: 0 10px;
                font-size: 13px;
                font-weight: 600;
                border-radius: 8px;
                box-shadow: 0 3px 12px rgba(255, 154, 60, 0.3);
                position: relative;
                overflow: hidden;
                min-width: 98px;
                height: 40px;
                box-sizing: border-box;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                line-height: 1;
                margin: 22px 0px;
                margin-top: 0;
                vertical-align: bottom;
            }
            
            .cpv-add-field-col .cpv-btn-primary::before {
                content: '';
                position: absolute;
                top: 0;
                left: -100%;
                width: 100%;
                height: 100%;
                background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.3), transparent);
                transition: left 0.5s;
            }
            
            .cpv-add-field-col .cpv-btn-primary:hover::before {
                left: 100%;
            }
            
            .cpv-add-field-col .cpv-btn-primary:hover {
                transform: translateY(-3px);
                box-shadow: 0 8px 28px rgba(255, 154, 60, 0.5);
            }
            
            .cpv-add-field-col .cpv-btn-primary:active {
                transform: translateY(-1px);
                box-shadow: 0 4px 16px rgba(255, 154, 60, 0.4);
            }
            
            .cpv-add-field-col .cpv-btn-primary .dashicons {
                font-size: 16px;
                animation: cpvRotateIcon 2s ease-in-out infinite;
            }
            
            @keyframes cpvRotateIcon {
                0%, 100% {
                    transform: rotate(0deg);
                }
                50% {
                    transform: rotate(90deg);
                }
            }
            
            .cpv-form-actions {
                margin-top: 30px;
                padding: 30px;
                background: linear-gradient(135deg, #ffffff 0%, #f8f9fa 100%);
                border-radius: 12px;
                box-shadow: 0 2px 12px rgba(0, 0, 0, 0.06);
                border: 2px solid rgba(255, 208, 142, 0.2);
                text-align: center;
                position: relative;
                overflow: hidden;
            }
            
            .cpv-form-actions::before {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                right: 0;
                height: 3px;
                background: linear-gradient(90deg, #FFD08E 0%, #FF9A3C 50%, #FFD08E 100%);
            }
            
            .cpv-btn-save {
                padding: 14px 36px !important;
                font-size: 15px !important;
                font-weight: 700 !important;
                border-radius: 10px !important;
                box-shadow: 0 6px 24px rgba(255, 154, 60, 0.4) !important;
                transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1) !important;
                position: relative;
                overflow: hidden;
                min-width: 200px;
            }
            
            .cpv-btn-save::before {
                content: '';
                position: absolute;
                top: 50%;
                left: 50%;
                width: 0;
                height: 0;
                border-radius: 50%;
                background: rgba(255, 255, 255, 0.4);
                transform: translate(-50%, -50%);
                transition: width 0.6s ease, height 0.6s ease;
            }
            
            .cpv-btn-save:hover::before {
                width: 300px;
                height: 300px;
            }
            
            .cpv-btn-save:hover {
                transform: translateY(-3px) scale(1.02) !important;
                box-shadow: 0 10px 36px rgba(255, 154, 60, 0.5) !important;
            }
            
            .cpv-btn-save:active {
                transform: translateY(-1px) scale(0.98) !important;
            }
            
            .cpv-btn-save .dashicons {
                font-size: 20px;
                animation: cpvSaveIconPulse 2s ease-in-out infinite;
            }
            
            @keyframes cpvSaveIconPulse {
                0%, 100% {
                    transform: scale(1);
                }
                50% {
                    transform: scale(1.1);
                }
            }
            
            @media (max-width: 768px) {
                .cpv-add-field-inputs {
                    grid-template-columns: 1fr;
                }
                
                .cpv-add-field-col .cpv-btn-primary {
                    width: 100%;
                    justify-content: center;
                }
                
                .cpv-btn-save {
                    width: 100%;
                    min-width: auto;
                }
            }
        </style>
        <?php
    }

    /**
     * Add settings page
     */
    public function add_settings_page()
    {
        add_submenu_page(
            'edit.php?post_type=product_validation',
            'Verification Settings',
            'Settings',
            'manage_options',
            'cpv-settings',
            array($this, 'render_settings_page')
        );
    }

    /**
     * Register settings
     */
    public function register_settings()
    {
        register_setting('cpv_settings_group', 'cpv_verify_another_url');
        register_setting('cpv_settings_group', 'cpv_primary_color');
        register_setting('cpv_settings_group', 'cpv_secondary_color');
        register_setting('cpv_settings_group', 'cpv_text_color');
        register_setting('cpv_settings_group', 'cpv_label_text_color');
        register_setting('cpv_settings_group', 'cpv_button_text_color');
        register_setting('cpv_settings_group', 'cpv_show_in_admin_bar');
    }

    /**
     * Render settings page
     */
    public function render_settings_page()
    {
        // Handle form submission
        if (isset($_POST['cpv_settings_submit']) && check_admin_referer('cpv_settings_save', 'cpv_settings_nonce')) {
            update_option('cpv_verify_another_url', sanitize_text_field($_POST['cpv_verify_another_url']));
            update_option('cpv_show_in_admin_bar', isset($_POST['cpv_show_in_admin_bar']) ? '1' : '0');
            update_option('cpv_primary_color', sanitize_hex_color($_POST['cpv_primary_color']));
            update_option('cpv_secondary_color', sanitize_hex_color($_POST['cpv_secondary_color']));
            update_option('cpv_text_color', sanitize_hex_color($_POST['cpv_text_color']));
            update_option('cpv_label_text_color', sanitize_hex_color($_POST['cpv_label_text_color']));
            update_option('cpv_button_text_color', sanitize_hex_color($_POST['cpv_button_text_color']));
            echo '<div class="notice notice-success is-dismissible cpv-notice-fade-in"><p><strong>Settings saved successfully!</strong></p></div>';
        }

        $verify_url = get_option('cpv_verify_another_url', '');
        $show_in_admin_bar = get_option('cpv_show_in_admin_bar', '1');
        $primary_color = get_option('cpv_primary_color', '#FFD08E');
        $secondary_color = get_option('cpv_secondary_color', '#FF9A3C');
        $text_color = get_option('cpv_text_color', '#2c1810');
        $label_text_color = get_option('cpv_label_text_color', '#6c757d');
        $button_text_color = get_option('cpv_button_text_color', '#ffffff');
?>
        <div class="wrap cpv-settings-wrap">
            <div class="cpv-settings-header">
                <span class="dashicons dashicons-admin-settings cpv-header-icon"></span>
                <h1>Product Verification Settings</h1>
                <p class="cpv-subtitle">Configure your product validation system</p>
            </div>
            
            <div class="cpv-settings-grid">
                <!-- Main Settings Card -->
                <div class="cpv-settings-card cpv-card-animate">
                    <div class="cpv-card-header">
                        <span class="dashicons dashicons-admin-links"></span>
                        <h2>Verification Redirect</h2>
                    </div>
                    <div class="cpv-card-body">
                        <form method="post" action="" class="cpv-settings-form">
                            <?php wp_nonce_field('cpv_settings_save', 'cpv_settings_nonce'); ?>
                            
                            <div class="cpv-form-group">
                                <label for="cpv_verify_another_url" class="cpv-label">
                                    <span class="cpv-label-text">Verify Another Item URL</span>
                                </label>
                                <div class="cpv-input-wrapper">
                                    <span class="cpv-input-icon dashicons dashicons-admin-links"></span>
                                    <input 
                                        type="url" 
                                        id="cpv_verify_another_url" 
                                        name="cpv_verify_another_url" 
                                        value="<?php echo esc_attr($verify_url); ?>" 
                                        class="cpv-input-modern"
                                        placeholder="https://yoursite.com/verify-icon-coa/"
                                    />
                                </div>
                                <p class="cpv-help-text">
                                    <span class="dashicons dashicons-info"></span>
                                    <span>Enter the URL where users should be redirected when they click "Verify Another Item". Leave empty to close the popup instead.</span>
                                </p>
                            </div>
                            
                            <div class="cpv-form-group">
                                <label class="cpv-toggle-label">
                                    <input 
                                        type="checkbox" 
                                        name="cpv_show_in_admin_bar" 
                                        value="1" 
                                        <?php checked($show_in_admin_bar, '1'); ?>
                                        class="cpv-toggle-input"
                                    />
                                    <span class="cpv-toggle-switch"></span>
                                    <span class="cpv-toggle-text">
                                        <strong>Show in Top Admin Bar</strong>
                                        <span class="cpv-toggle-desc">Display "Validations" menu in the WordPress admin bar for quick access</span>
                                    </span>
                                </label>
                            </div>
                            
                            <div class="cpv-form-actions">
                                <button type="submit" name="cpv_settings_submit" class="cpv-btn-primary">
                                    <span class="dashicons dashicons-saved"></span>
                                    Save Settings
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Popup Colors Card -->
                <div class="cpv-settings-card cpv-card-animate">
                    <div class="cpv-card-header">
                        <span class="dashicons dashicons-art"></span>
                        <h2>Popup Colors</h2>
                    </div>
                    <div class="cpv-card-body">
                        <form method="post" action="" class="cpv-settings-form">
                            <?php wp_nonce_field('cpv_settings_save', 'cpv_settings_nonce'); ?>
                            
                            <div class="cpv-color-grid">
                                <div class="cpv-form-group">
                                    <label for="cpv_primary_color" class="cpv-label">
                                        <span class="cpv-label-text">Primary Color</span>
                                    </label>
                                    <div class="cpv-color-picker-wrapper">
                                        <input 
                                            type="color" 
                                            id="cpv_primary_color" 
                                            name="cpv_primary_color" 
                                            value="<?php echo esc_attr($primary_color); ?>" 
                                            class="cpv-color-picker"
                                        />
                                        <input 
                                            type="text" 
                                            value="<?php echo esc_attr($primary_color); ?>" 
                                            class="cpv-color-value"
                                            readonly
                                        />
                                    </div>
                                    <p class="cpv-help-text">
                                        <span class="dashicons dashicons-info"></span>
                                        <span>Main gradient color (badges, buttons)</span>
                                    </p>
                                </div>
                                
                                <div class="cpv-form-group">
                                    <label for="cpv_secondary_color" class="cpv-label">
                                        <span class="cpv-label-text">Secondary Color</span>
                                    </label>
                                    <div class="cpv-color-picker-wrapper">
                                        <input 
                                            type="color" 
                                            id="cpv_secondary_color" 
                                            name="cpv_secondary_color" 
                                            value="<?php echo esc_attr($secondary_color); ?>" 
                                            class="cpv-color-picker"
                                        />
                                        <input 
                                            type="text" 
                                            value="<?php echo esc_attr($secondary_color); ?>" 
                                            class="cpv-color-value"
                                            readonly
                                        />
                                    </div>
                                    <p class="cpv-help-text">
                                        <span class="dashicons dashicons-info"></span>
                                        <span>Gradient end color, borders, hover states</span>
                                    </p>
                                </div>
                                
                                <div class="cpv-form-group">
                                    <label for="cpv_text_color" class="cpv-label">
                                        <span class="cpv-label-text">Text Color</span>
                                    </label>
                                    <div class="cpv-color-picker-wrapper">
                                        <input 
                                            type="color" 
                                            id="cpv_text_color" 
                                            name="cpv_text_color" 
                                            value="<?php echo esc_attr($text_color); ?>" 
                                            class="cpv-color-picker"
                                        />
                                        <input 
                                            type="text" 
                                            value="<?php echo esc_attr($text_color); ?>" 
                                            class="cpv-color-value"
                                            readonly
                                        />
                                    </div>
                                    <p class="cpv-help-text">
                                        <span class="dashicons dashicons-info"></span>
                                        <span>Main text color in popup</span>
                                    </p>
                                </div>
                                
                                <div class="cpv-form-group">
                                    <label for="cpv_label_text_color" class="cpv-label">
                                        <span class="cpv-label-text">Label Text Color</span>
                                    </label>
                                    <div class="cpv-color-picker-wrapper">
                                        <input 
                                            type="color" 
                                            id="cpv_label_text_color" 
                                            name="cpv_label_text_color" 
                                            value="<?php echo esc_attr($label_text_color); ?>" 
                                            class="cpv-color-picker"
                                        />
                                        <input 
                                            type="text" 
                                            value="<?php echo esc_attr($label_text_color); ?>" 
                                            class="cpv-color-value"
                                            readonly
                                        />
                                    </div>
                                    <p class="cpv-help-text">
                                        <span class="dashicons dashicons-info"></span>
                                        <span>Color for field labels (Autograph, Date, etc.)</span>
                                    </p>
                                </div>
                                
                                <div class="cpv-form-group">
                                    <label for="cpv_button_text_color" class="cpv-label">
                                        <span class="cpv-label-text">Button Text Color</span>
                                    </label>
                                    <div class="cpv-color-picker-wrapper">
                                        <input 
                                            type="color" 
                                            id="cpv_button_text_color" 
                                            name="cpv_button_text_color" 
                                            value="<?php echo esc_attr($button_text_color); ?>" 
                                            class="cpv-color-picker"
                                        />
                                        <input 
                                            type="text" 
                                            value="<?php echo esc_attr($button_text_color); ?>" 
                                            class="cpv-color-value"
                                            readonly
                                        />
                                    </div>
                                    <p class="cpv-help-text">
                                        <span class="dashicons dashicons-info"></span>
                                        <span>Text color on buttons and badges</span>
                                    </p>
                                </div>
                            </div>
                            
                            <div class="cpv-form-actions">
                                <button type="submit" name="cpv_settings_submit" class="cpv-btn-primary">
                                    <span class="dashicons dashicons-saved"></span>
                                    Save Colors
                                </button>
                                <button type="button" class="cpv-btn-secondary" onclick="cpvResetColors()">
                                    <span class="dashicons dashicons-image-rotate"></span>
                                    Reset to Default
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Elementor Widgets Card -->
                <div class="cpv-settings-card cpv-card-animate cpv-card-info">
                    <div class="cpv-card-header">
                        <span class="dashicons dashicons-editor-code"></span>
                        <h2>Elementor Widgets</h2>
                    </div>
                    <div class="cpv-card-body">
                        <p class="cpv-info-text">Add validation forms using Elementor:</p>
                        <ul style="margin: 12px 0; padding-left: 22px;">
                            <li><strong>Product Validation</strong> — Standard form (label, input, GO button)</li>
                            <li><strong>ICON COA Verification</strong> — Card layout with logo and instruction</li>
                        </ul>
                        <p class="cpv-help-text" style="margin-top: 10px;">Edit any page with Elementor → search for "Product Validation" or "ICON COA" in the widget panel (General category).</p>
                    </div>
                </div>
                
                <!-- Quick Links Card -->
                <div class="cpv-settings-card cpv-card-animate cpv-card-links">
                    <div class="cpv-card-header">
                        <span class="dashicons dashicons-admin-tools"></span>
                        <h2>Quick Links</h2>
                    </div>
                    <div class="cpv-card-body">
                        <a href="<?php echo admin_url('edit.php?post_type=product_validation'); ?>" class="cpv-quick-link">
                            <span class="dashicons dashicons-list-view"></span>
                            <span>View All Validations</span>
                            <span class="dashicons dashicons-arrow-right-alt2"></span>
                        </a>
                        <a href="<?php echo admin_url('admin.php?page=cpv-add-validation'); ?>" class="cpv-quick-link">
                            <span class="dashicons dashicons-plus-alt"></span>
                            <span>Add New Validation</span>
                            <span class="dashicons dashicons-arrow-right-alt2"></span>
                        </a>
                        <a href="<?php echo admin_url('edit.php?post_type=product&page=wc-admin'); ?>" class="cpv-quick-link">
                            <span class="dashicons dashicons-products"></span>
                            <span>View Products</span>
                            <span class="dashicons dashicons-arrow-right-alt2"></span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
        
        <style>
            .cpv-settings-wrap {
                margin: 20px 20px 0 0;
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, sans-serif;
            }
            
            .cpv-settings-wrap * {
                box-sizing: border-box;
            }
            
            .cpv-settings-header {
                background: linear-gradient(135deg, #FFD08E 0%, #FFC770 100%);
                padding: 40px;
                border-radius: 12px;
                margin-bottom: 30px;
                box-shadow: 0 4px 20px rgba(255, 208, 142, 0.3);
                position: relative;
                overflow: hidden;
                animation: cpvFadeInDown 0.6s ease-out;
            }
            
            .cpv-settings-header::before {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background: linear-gradient(45deg, rgba(255,255,255,0.1) 25%, transparent 25%, transparent 75%, rgba(255,255,255,0.1) 75%, rgba(255,255,255,0.1)),
                            linear-gradient(45deg, rgba(255,255,255,0.1) 25%, transparent 25%, transparent 75%, rgba(255,255,255,0.1) 75%, rgba(255,255,255,0.1));
                background-size: 60px 60px;
                background-position: 0 0, 30px 30px;
                opacity: 0.3;
            }
            
            .cpv-header-icon {
                font-size: 48px;
                color: #2c1810;
                margin-bottom: 10px;
                display: inline-block;
                animation: cpvRotate 3s ease-in-out infinite;
            }
            
            .cpv-settings-header h1 {
                color: #2c1810;
                font-size: 32px;
                font-weight: 700;
                margin: 10px 0;
                position: relative;
            }
            
            .cpv-subtitle {
                color: rgba(44, 24, 16, 0.8);
                font-size: 16px;
                margin: 0;
                position: relative;
            }
            
            .cpv-settings-grid {
                display: grid;
                grid-template-columns: repeat(2, 1fr);
                gap: 20px;
                animation: cpvFadeIn 0.8s ease-out;
            }
            
            .cpv-settings-card {
                background: #fff;
                border-radius: 12px;
                box-shadow: 0 2px 12px rgba(0,0,0,0.08);
                transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
                position: relative;
            }
            
            .cpv-settings-card:hover {
                box-shadow: 0 8px 24px rgba(0,0,0,0.12);
                transform: translateY(-2px);
            }
            
            .cpv-card-animate {
                animation: cpvSlideUp 0.6s ease-out;
            }
            
            .cpv-card-animate:nth-child(2) {
                animation-delay: 0.1s;
                animation-fill-mode: both;
            }
            
            .cpv-card-animate:nth-child(3) {
                animation-delay: 0.2s;
                animation-fill-mode: both;
            }
            
            .cpv-card-header {
                background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
                padding: 20px 25px;
                border-bottom: 3px solid #FFD08E;
                display: flex;
                align-items: center;
                gap: 12px;
            }
            
            .cpv-card-header .dashicons {
                font-size: 24px;
                color: #FF9A3C;
            }
            
            .cpv-card-header h2 {
                margin: 0;
                font-size: 18px;
                font-weight: 600;
                color: #2c1810;
            }
            
            .cpv-card-body {
                padding: 30px 25px;
                width: 100%;
                box-sizing: border-box;
                overflow: visible;
            }
            
            .cpv-form-group {
                margin-bottom: 0;
                width: 100%;
            }
            
            .cpv-settings-form {
                width: 100%;
            }
            
            .cpv-label {
                display: flex;
                align-items: center;
                justify-content: space-between;
                margin-bottom: 12px;
            }
            
            .cpv-label-text {
                font-size: 14px;
                font-weight: 600;
                color: #2c1810;
            }
            
            .cpv-label-badge {
                background: linear-gradient(135deg, #FFD08E 0%, #FFC770 100%);
                color: #2c1810;
                padding: 2px 10px;
                border-radius: 12px;
                font-size: 11px;
                font-weight: 600;
                text-transform: uppercase;
                letter-spacing: 0.5px;
            }
            
            .cpv-input-wrapper {
                position: relative;
                display: block;
                width: 100%;
            }
            
            .cpv-input-icon {
                position: absolute;
                left: 15px;
                top: 50%;
                transform: translateY(-50%);
                color: #FF9A3C;
                font-size: 20px;
                pointer-events: none;
                z-index: 1;
            }
            
            .cpv-input-modern,
            .cpv-settings-form input[type="url"],
            .cpv-settings-form input[type="text"] {
                width: 100% !important;
                max-width: 100% !important;
                padding: 14px 14px 14px 45px !important;
                border: 2px solid #e9ecef !important;
                border-radius: 8px !important;
                font-size: 14px !important;
                transition: all 0.3s ease !important;
                background: #f8f9fa !important;
                box-shadow: none !important;
                height: auto !important;
                line-height: 1.5 !important;
            }
            
            .cpv-input-modern:focus,
            .cpv-settings-form input[type="url"]:focus,
            .cpv-settings-form input[type="text"]:focus {
                outline: none !important;
                border-color: #FFD08E !important;
                background: #fff !important;
                box-shadow: 0 0 0 4px rgba(255, 208, 142, 0.1) !important;
            }
            
            .cpv-input-modern::placeholder,
            .cpv-settings-form input[type="url"]::placeholder,
            .cpv-settings-form input[type="text"]::placeholder {
                color: #adb5bd !important;
                opacity: 1 !important;
            }
            
            .cpv-help-text {
                margin: 10px 0 0 0;
                color: #6c757d;
                font-size: 13px;
                display: flex;
                align-items: flex-start;
                gap: 8px;
                line-height: 1.6;
            }
            
            .cpv-help-text .dashicons {
                font-size: 16px;
                margin-top: 2px;
                flex-shrink: 0;
            }
            
            .cpv-help-text span:last-child {
                flex: 1;
            }
            
            .cpv-form-actions {
                margin-top: 25px;
                padding-top: 25px;
                border-top: 1px solid #e9ecef;
            }
            
            .cpv-btn-primary {
                background: linear-gradient(135deg, #FFD08E 0%, #FF9A3C 100%);
                color: #2c1810;
                border: none;
                padding: 12px 28px;
                border-radius: 8px;
                font-size: 14px;
                font-weight: 600;
                cursor: pointer;
                display: inline-flex;
                align-items: center;
                gap: 8px;
                transition: all 0.3s ease;
                box-shadow: 0 4px 12px rgba(255, 154, 60, 0.3);
            }
            
            .cpv-btn-primary:hover {
                transform: translateY(-2px);
                box-shadow: 0 6px 20px rgba(255, 154, 60, 0.4);
            }
            
            .cpv-btn-primary:active {
                transform: translateY(0);
            }
            
            .cpv-btn-primary .dashicons {
                font-size: 18px;
            }
            
            .cpv-card-info {
                grid-column: span 1;
            }
            
            .cpv-card-info .cpv-card-body {
                overflow-x: visible;
            }
            
            .cpv-info-text {
                color: #495057;
                margin: 0 0 20px 0;
                font-size: 14px;
            }
            
            .cpv-shortcode-box {
                background: #f8f9fa;
                border: 2px solid #e9ecef;
                border-radius: 8px;
                padding: 16px;
                margin-bottom: 20px;
                display: grid;
                grid-template-columns: 220px 1fr auto;
                align-items: center;
                gap: 20px;
                transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
                position: relative;
                overflow: visible;
                width: 100%;
            }
            
            .cpv-shortcode-box:hover {
                border-color: #FFD08E;
                background: #fff;
                box-shadow: 0 4px 12px rgba(255, 208, 142, 0.2);
            }
            
            .cpv-shortcode-box.copied {
                animation: cpvShortcodeFlash 0.6s ease;
            }
            
            @keyframes cpvShortcodeFlash {
                0%, 100% {
                    background: #f8f9fa;
                }
                50% {
                    background: rgba(40, 167, 69, 0.1);
                    border-color: #28a745;
                }
            }
            
            .cpv-shortcode-label {
                font-size: 12px;
                color: #6c757d;
                font-weight: 600;
                text-transform: uppercase;
                letter-spacing: 0.5px;
                transition: color 0.3s ease;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
                line-height: 1.4;
                padding-right: 10px;
                min-width: 0;
            }
            
            .cpv-shortcode-box:hover .cpv-shortcode-label {
                color: #FF9A3C;
            }
            
            .cpv-shortcode-code {
                background: #2c1810;
                color: #FFD08E;
                padding: 10px 14px;
                border-radius: 6px;
                font-family: 'Courier New', monospace;
                font-size: 13px;
                display: block;
                transition: all 0.3s ease;
                position: relative;
                overflow: hidden;
                white-space: nowrap;
                line-height: 1.5;
                width: 100%;
                text-overflow: ellipsis;
            }
            
            .cpv-shortcode-box:hover .cpv-shortcode-code {
                box-shadow: 0 2px 8px rgba(44, 24, 16, 0.2);
            }
            
            .cpv-shortcode-code::after {
                content: '';
                position: absolute;
                top: -50%;
                right: -50%;
                bottom: -50%;
                left: -50%;
                background: linear-gradient(to bottom, rgba(255, 255, 255, 0) 0%, rgba(255, 208, 142, 0.2) 50%, rgba(255, 255, 255, 0) 100%);
                transform: rotateZ(60deg) translateY(-100%);
                transition: transform 0.6s ease;
                pointer-events: none;
            }
            
            .cpv-shortcode-box:hover .cpv-shortcode-code::after {
                transform: rotateZ(60deg) translateY(100%);
            }
            
            .cpv-copy-btn {
                background: linear-gradient(135deg, #FFD08E 0%, #FFC770 100%);
                border: none;
                color: #2c1810;
                padding: 0;
                border-radius: 6px;
                cursor: pointer;
                transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 6px;
                position: relative;
                overflow: hidden;
                min-width: 46px;
                width: 46px;
                min-height: 40px;
                height: 40px;
                flex-shrink: 0;
                white-space: nowrap;
                font-size: 13px;
                font-weight: 600;
                vertical-align: middle;
            }
            
            .cpv-copy-btn::before {
                content: '';
                position: absolute;
                top: 50%;
                left: 50%;
                width: 0;
                height: 0;
                border-radius: 50%;
                background: rgba(255, 255, 255, 0.5);
                transform: translate(-50%, -50%);
                transition: width 0.6s ease, height 0.6s ease;
                pointer-events: none;
                z-index: 0;
            }
            
            .cpv-copy-btn:hover {
                transform: scale(1.05);
                box-shadow: 0 4px 12px rgba(255, 208, 142, 0.5);
            }
            
            .cpv-copy-btn:active {
                transform: scale(0.95);
            }
            
            .cpv-copy-btn.copying::before {
                width: 300px;
                height: 300px;
            }
            
            .cpv-copy-btn.copied {
                animation: cpvCopySuccess 0.6s ease;
            }
            
            .cpv-copy-btn .dashicons {
                font-size: 20px;
                width: 20px;
                height: 20px;
                transition: all 0.3s ease;
                position: relative;
                z-index: 1;
                line-height: 1;
                vertical-align: middle;
                margin: 0;
            }
            
            .cpv-copy-btn:hover .dashicons {
                transform: scale(1.1);
            }
            
            .cpv-copy-btn.has-text {
                padding: 0 16px;
                width: auto;
                min-width: 110px;
                max-width: 150px;
            }
            
            .cpv-copy-btn span {
                display: inline-flex;
                align-items: center;
                vertical-align: middle;
            }
            
            @keyframes cpvCopySuccess {
                0% {
                    transform: scale(1);
                }
                50% {
                    transform: scale(1.15);
                }
                100% {
                    transform: scale(1);
                }
            }
            
            .cpv-card-links .cpv-card-body {
                padding: 0;
            }
            
            .cpv-quick-link {
                display: flex;
                align-items: center;
                gap: 12px;
                padding: 18px 25px;
                color: #495057;
                text-decoration: none;
                transition: all 0.3s ease;
                border-bottom: 1px solid #e9ecef;
            }
            
            .cpv-quick-link:last-child {
                border-bottom: none;
            }
            
            .cpv-quick-link:hover {
                background: linear-gradient(90deg, rgba(255, 208, 142, 0.1) 0%, transparent 100%);
                color: #2c1810;
                padding-left: 30px;
            }
            
            .cpv-quick-link .dashicons:first-child {
                color: #FF9A3C;
                font-size: 20px;
            }
            
            .cpv-quick-link span:nth-child(2) {
                flex: 1;
                font-weight: 500;
            }
            
            .cpv-quick-link .dashicons:last-child {
                color: #FFD08E;
                opacity: 0;
                transition: all 0.3s ease;
            }
            
            .cpv-quick-link:hover .dashicons:last-child {
                opacity: 1;
                transform: translateX(4px);
            }
            
            .cpv-notice-fade-in {
                animation: cpvFadeInDown 0.4s ease-out;
            }
            
            @keyframes cpvFadeIn {
                from {
                    opacity: 0;
                }
                to {
                    opacity: 1;
                }
            }
            
            @keyframes cpvFadeInDown {
                from {
                    opacity: 0;
                    transform: translateY(-20px);
                }
                to {
                    opacity: 1;
                    transform: translateY(0);
                }
            }
            
            @keyframes cpvSlideUp {
                from {
                    opacity: 0;
                    transform: translateY(30px);
                }
                to {
                    opacity: 1;
                    transform: translateY(0);
                }
            }
            
            @keyframes cpvRotate {
                0%, 100% {
                    transform: rotate(0deg);
                }
                50% {
                    transform: rotate(10deg);
                }
            }
            
            /* Responsive Design */
            @media (max-width: 1280px) {
                .cpv-settings-grid {
                    grid-template-columns: 1fr;
                }
                
                .cpv-card-info {
                    grid-column: span 1;
                }
            }
            
            @media (max-width: 980px) {
                .cpv-shortcode-box {
                    grid-template-columns: 180px 1fr auto;
                    gap: 15px;
                }
            }
            
            @media (max-width: 768px) {
                .cpv-settings-header {
                    padding: 30px 20px;
                }
                
                .cpv-settings-header h1 {
                    font-size: 24px;
                }
                
                .cpv-shortcode-box {
                    grid-template-columns: 1fr;
                    gap: 12px;
                    padding: 15px;
                }
                
                .cpv-shortcode-label {
                    text-align: left;
                    white-space: normal;
                }
                
                .cpv-shortcode-code {
                    text-align: left;
                    white-space: normal;
                    word-break: break-word;
                    display: block;
                }
                
                .cpv-copy-btn {
                    justify-self: center;
                    margin: 0 auto;
                }
                
                .cpv-input-modern,
                .cpv-settings-form input[type="url"],
                .cpv-settings-form input[type="text"] {
                    padding: 12px 12px 12px 40px !important;
                    font-size: 13px !important;
                }
                
                .cpv-input-icon {
                    left: 12px !important;
                    font-size: 18px !important;
                }
            }
            
            @media (min-width: 769px) and (max-width: 1100px) {
                .cpv-shortcode-box {
                    grid-template-columns: 190px 1fr auto;
                    gap: 15px;
                }
            }
            
            /* Color Picker Styles */
            .cpv-color-grid {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
                gap: 24px;
            }
            
            .cpv-color-picker-wrapper {
                display: flex;
                align-items: center;
                gap: 12px;
                padding: 12px;
                background: #f8f9fa;
                border: 2px solid #e9ecef;
                border-radius: 10px;
                transition: all 0.3s ease;
            }
            
            .cpv-color-picker-wrapper:hover {
                border-color: #FFD08E;
                background: #fff;
            }
            
            .cpv-color-picker {
                width: 60px;
                height: 60px;
                border: 3px solid #fff;
                border-radius: 10px;
                cursor: pointer;
                box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
                transition: all 0.3s ease;
            }
            
            .cpv-color-picker:hover {
                transform: scale(1.1);
                box-shadow: 0 6px 20px rgba(255, 154, 60, 0.3);
            }
            
            .cpv-color-value {
                flex: 1;
                padding: 12px 16px;
                background: #fff;
                border: 2px solid #dee2e6;
                border-radius: 8px;
                font-family: 'Courier New', monospace;
                font-size: 14px;
                font-weight: 600;
                color: #495057;
                text-transform: uppercase;
                transition: all 0.3s ease;
            }
            
            .cpv-color-value:focus {
                outline: none;
                border-color: #FFD08E;
                box-shadow: 0 0 0 3px rgba(255, 208, 142, 0.2);
            }
            
            .cpv-btn-secondary {
                background: #fff;
                color: #495057;
                border: 2px solid #dee2e6;
                padding: 12px 24px;
                border-radius: 10px;
                font-size: 14px;
                font-weight: 600;
                cursor: pointer;
                transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
                display: inline-flex;
                align-items: center;
                gap: 8px;
                box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            }
            
            .cpv-btn-secondary:hover {
                background: #f8f9fa;
                border-color: #FFD08E;
                color: #FF9A3C;
                transform: translateY(-2px);
                box-shadow: 0 4px 12px rgba(0, 0, 0, 0.12);
            }
            
            .cpv-btn-secondary .dashicons {
                font-size: 18px;
                width: 18px;
                height: 18px;
            }
            
            /* Toggle Switch */
            .cpv-toggle-label {
                display: flex;
                align-items: center;
                gap: 16px;
                cursor: pointer;
                padding: 20px;
                background: linear-gradient(135deg, #f8f9fa 0%, #fff 100%);
                border: 2px solid #e9ecef;
                border-radius: 12px;
                transition: all 0.3s ease;
            }
            
            .cpv-toggle-label:hover {
                border-color: #FFD08E;
                background: #fff;
                box-shadow: 0 4px 12px rgba(255, 154, 60, 0.1);
            }
            
            .cpv-toggle-input {
                display: none;
            }
            
            .cpv-toggle-switch {
                position: relative;
                width: 60px;
                height: 32px;
                background: #dee2e6;
                border-radius: 32px;
                transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
                flex-shrink: 0;
                box-shadow: inset 0 2px 4px rgba(0, 0, 0, 0.1);
            }
            
            .cpv-toggle-switch::before {
                content: '';
                position: absolute;
                top: 4px;
                left: 4px;
                width: 24px;
                height: 24px;
                background: #fff;
                border-radius: 50%;
                transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
                box-shadow: 0 2px 6px rgba(0, 0, 0, 0.2);
            }
            
            .cpv-toggle-input:checked + .cpv-toggle-switch {
                background: linear-gradient(135deg, #FFD08E 0%, #FF9A3C 100%);
                box-shadow: 0 0 12px rgba(255, 154, 60, 0.3);
            }
            
            .cpv-toggle-input:checked + .cpv-toggle-switch::before {
                left: 32px;
                box-shadow: 0 2px 8px rgba(255, 154, 60, 0.4);
            }
            
            .cpv-toggle-text {
                display: flex;
                flex-direction: column;
                gap: 4px;
            }
            
            .cpv-toggle-text strong {
                color: #2c1810;
                font-size: 15px;
                font-weight: 700;
            }
            
            .cpv-toggle-desc {
                color: #6c757d;
                font-size: 13px;
                line-height: 1.5;
            }
        </style>
        
        <script>
            function cpvCopyShortcode(text) {
                var btn = event.target.closest('.cpv-copy-btn');
                var shortcodeBox = btn.closest('.cpv-shortcode-box');
                var originalHTML = btn.innerHTML;
                
                // Add copying animation (ripple effect)
                btn.classList.add('copying');
                
                navigator.clipboard.writeText(text).then(function() {
                    // Remove copying class
                    setTimeout(function() {
                        btn.classList.remove('copying');
                    }, 600);
                    
                    // Add success class for animation
                    btn.classList.add('copied');
                    
                    // Animate the shortcode box
                    if (shortcodeBox) {
                        shortcodeBox.classList.add('copied');
                        setTimeout(function() {
                            shortcodeBox.classList.remove('copied');
                        }, 600);
                    }
                    
                    // Change to checkmark with smooth transition
                    btn.classList.add('has-text');
                    btn.innerHTML = '<span class="dashicons dashicons-yes"></span> Copied!';
                    btn.style.background = 'linear-gradient(135deg, #28a745 0%, #20c997 100%)';
                    btn.style.color = '#fff';
                    btn.style.transform = 'scale(1.05)';
                    btn.style.boxShadow = '0 4px 16px rgba(40, 167, 69, 0.4)';
                    
                    // Reset after delay with smooth transition
                    setTimeout(function() {
                        btn.classList.remove('copied');
                        btn.style.transition = 'all 0.5s cubic-bezier(0.4, 0, 0.2, 1)';
                        btn.style.transform = '';
                        btn.style.boxShadow = '';
                        
                        // Fade back to original
                        setTimeout(function() {
                            btn.classList.remove('has-text');
                            btn.innerHTML = originalHTML;
                            btn.style.background = '';
                            btn.style.color = '';
                        }, 100);
                    }, 1800);
                }).catch(function(err) {
                    console.error('Failed to copy: ', err);
                    btn.classList.remove('copying');
                    
                    // Show error state
                    btn.classList.add('has-text');
                    btn.innerHTML = '<span class="dashicons dashicons-no"></span> Failed';
                    btn.style.background = 'linear-gradient(135deg, #dc3545 0%, #c82333 100%)';
                    btn.style.color = '#fff';
                    btn.style.transform = 'scale(1.05)';
                    
                    setTimeout(function() {
                        btn.style.transition = 'all 0.4s ease';
                        btn.style.transform = '';
                        btn.classList.remove('has-text');
                        btn.innerHTML = originalHTML;
                        btn.style.background = '';
                        btn.style.color = '';
                    }, 2000);
                });
            }
            
            // Color Picker Sync
            document.addEventListener('DOMContentLoaded', function() {
                // Sync color picker with text input
                var colorPickers = document.querySelectorAll('.cpv-color-picker');
                
                colorPickers.forEach(function(picker) {
                    var wrapper = picker.closest('.cpv-color-picker-wrapper');
                    var valueInput = wrapper.querySelector('.cpv-color-value');
                    
                    // Update text when color picker changes
                    picker.addEventListener('input', function() {
                        valueInput.value = picker.value.toUpperCase();
                    });
                });
            });
            
            // Reset Colors to Default
            function cpvResetColors() {
                if (confirm('Reset all colors to default values?')) {
                    document.getElementById('cpv_primary_color').value = '#FFD08E';
                    document.getElementById('cpv_secondary_color').value = '#FF9A3C';
                    document.getElementById('cpv_text_color').value = '#2c1810';
                    document.getElementById('cpv_label_text_color').value = '#6c757d';
                    document.getElementById('cpv_button_text_color').value = '#ffffff';
                    
                    // Update text inputs
                    document.querySelectorAll('.cpv-color-value').forEach(function(input, index) {
                        var defaults = ['#FFD08E', '#FF9A3C', '#2c1810', '#6C757D', '#FFFFFF'];
                        input.value = defaults[index];
                    });
                }
            }
        </script>
        <?php
    }

    /**
     * Show notice when validation ID is saved
     */
    public function validation_id_saved_notice()
    {
        global $post;

        // Show saved validation ID on product edit screen
        if (isset($_GET['post']) && get_post_type($_GET['post']) === 'product') {
            $product_id = intval($_GET['post']);
            $saved_value = get_post_meta($product_id, '_custom_validation_id', true);

            if (!empty($saved_value) && isset($_GET['message']) && $_GET['message'] == 1) {
                echo '<div class="notice notice-info"><p><strong>Current Validation ID:</strong> <code>' . esc_html($saved_value) . '</code></p></div>';
            }
        }

        $validation_id = get_transient('cpv_validation_id_saved');
        if ($validation_id) {
            delete_transient('cpv_validation_id_saved');
            echo '<div class="notice notice-success is-dismissible"><p><strong>Success!</strong> Validation ID "<code>' . esc_html($validation_id) . '</code>" has been saved.</p></div>';
        }

        $sync_message = get_transient('cpv_validation_synced');
        if ($sync_message) {
            delete_transient('cpv_validation_synced');
            echo '<div class="notice notice-success is-dismissible"><p><strong>Synced!</strong> ' . esc_html($sync_message) . ' <a href="' . admin_url('edit.php?post_type=product_validation') . '">View All Validations</a></p></div>';
        }

        $error = get_transient('cpv_validation_error');
        if ($error) {
            delete_transient('cpv_validation_error');
            echo '<div class="notice notice-warning is-dismissible"><p><strong>Note:</strong> ' . esc_html($error) . '</p></div>';
        }
    }

    /**
     * Register custom post type for Product Validation IDs
     */
    public function register_validation_post_type()
    {
        $labels = array(
            'name' => _x('Product Validations', 'post type general name', 'custom-product-validation'),
            'singular_name' => _x('Product Validation', 'post type singular name', 'custom-product-validation'),
            'menu_name' => _x('Validations', 'admin menu', 'custom-product-validation'),
            'name_admin_bar' => _x('Product Validation', 'add new on admin bar', 'custom-product-validation'),
            'add_new' => _x('Add New', 'validation', 'custom-product-validation'),
            'add_new_item' => __('Add New Validation', 'custom-product-validation'),
            'new_item' => __('New Validation', 'custom-product-validation'),
            'edit_item' => __('Edit Validation', 'custom-product-validation'),
            'view_item' => __('View Validation', 'custom-product-validation'),
            'all_items' => __('All Validations', 'custom-product-validation'),
            'search_items' => __('Search Validations', 'custom-product-validation'),
            'not_found' => __('No validations found.', 'custom-product-validation'),
            'not_found_in_trash' => __('No validations found in Trash.', 'custom-product-validation')
        );

        $args = array(
            'labels' => $labels,
            'public' => false,
            'publicly_queryable' => false,
            'show_ui' => true,
            'show_in_menu' => true,
            'menu_icon' => 'dashicons-yes-alt',
            'query_var' => true,
            'rewrite' => array('slug' => 'product-validation'),
            'capability_type' => 'post',
            'capabilities' => array(
                'create_posts' => 'do_not_allow', // Removes "Add New" button
            ),
            'map_meta_cap' => true, // Required for capabilities to work
            'has_archive' => false,
            'hierarchical' => false,
            'menu_position' => 56,
            'supports' => array('title'),
        );

        register_post_type('product_validation', $args);
    }

    /**
     * Add custom validation ID field to WooCommerce product page - Method 1
     */
    public function add_validation_id_field()
    {
        global $post;

        if (!function_exists('woocommerce_wp_text_input')) {
            return;
        }

        $post_id = $post->ID;

        // Get field settings
        $fields_settings = get_option('cpv_fields_settings', array(
            'validation_id' => array(
                'enabled' => 1,
                'label' => 'Product Validation ID',
                'placeholder' => 'e.g., A12345',
                'required' => 1,
            ),
            'autograph' => array(
                'enabled' => 1,
                'label' => 'Autograph',
                'placeholder' => 'e.g., Tony Bennett',
                'required' => 0,
            ),
            'date' => array(
                'enabled' => 1,
                'label' => 'Date',
                'placeholder' => 'e.g., 2024-01-20',
                'required' => 0,
            ),
        ));

        echo '<div class="options_group">';

        // Validation ID field
        if (isset($fields_settings['validation_id']) && $fields_settings['validation_id']['enabled']) {
            $field = $fields_settings['validation_id'];
            woocommerce_wp_text_input(
                array(
                'id' => '_custom_validation_id',
                'label' => $field['label'],
                'placeholder' => $field['placeholder'],
                'desc_tip' => false,
                'description' => __('This ID will be used for customer product verification.', 'custom-product-validation'),
                'type' => 'text',
                'value' => get_post_meta($post_id, '_custom_validation_id', true),
                'custom_attributes' => $field['required'] ? array('required' => 'required') : array(),
            )
            );
        }

        // Autograph field
        if (isset($fields_settings['autograph']) && $fields_settings['autograph']['enabled']) {
            $field = $fields_settings['autograph'];
            woocommerce_wp_text_input(
                array(
                'id' => '_validation_autograph',
                'label' => $field['label'],
                'placeholder' => $field['placeholder'],
                'desc_tip' => false,
                'description' => __('Name of the person who autographed this item.', 'custom-product-validation'),
                'type' => 'text',
                'value' => get_post_meta($post_id, '_validation_autograph', true),
                'custom_attributes' => $field['required'] ? array('required' => 'required') : array(),
            )
            );
        }

        // Date field
        if (isset($fields_settings['date']) && $fields_settings['date']['enabled']) {
            $field = $fields_settings['date'];
            woocommerce_wp_text_input(
                array(
                'id' => '_validation_date',
                'label' => $field['label'],
                'placeholder' => $field['placeholder'],
                'desc_tip' => false,
                'description' => __('Date of authentication or autograph.', 'custom-product-validation'),
                'type' => 'text',
                'value' => get_post_meta($post_id, '_validation_date', true),
                'custom_attributes' => $field['required'] ? array('required' => 'required') : array(),
            )
            );
        }

        // Custom fields
        foreach ($fields_settings as $key => $field) {
            // Skip default fields (already handled above)
            if (in_array($key, array('validation_id', 'autograph', 'date'))) {
                continue;
            }

            if ($field['enabled']) {
                $meta_key = '_validation_' . $key;
                woocommerce_wp_text_input(
                    array(
                    'id' => $meta_key,
                    'label' => $field['label'],
                    'placeholder' => $field['placeholder'],
                    'desc_tip' => false,
                    'description' => __('Custom field', 'custom-product-validation'),
                    'type' => 'text',
                    'value' => get_post_meta($post_id, $meta_key, true),
                    'custom_attributes' => $field['required'] ? array('required' => 'required') : array(),
                )
                );
            }
        }

        echo '</div>';
    }

    /**
     * Add validation field in SKU section - Method 2
     */
    public function add_validation_id_field_sku()
    {
        global $post;

        $post_id = $post->ID;
        $value = get_post_meta($post_id, '_custom_validation_id', true);

?>
        <p class="form-field">
            <label for="cpv_validation_id_alt"><?php _e('Product Validation ID', 'custom-product-validation'); ?></label>
            <input type="text" 
                   id="cpv_validation_id_alt" 
                   name="_custom_validation_id" 
                   value="<?php echo esc_attr($value); ?>" 
                   placeholder="e.g., A12345"
                   style="width: 100%; max-width: 300px;">
            <span class="description" style="display: block; margin-top: 5px;">
                <?php _e('Enter a unique validation ID for customer verification', 'custom-product-validation'); ?>
            </span>
        </p>
        <?php
    }

    /**
     * Add simple meta box - Method 3 (Most reliable)
     */
    public function add_simple_meta_box()
    {
        add_meta_box(
            'cpv_simple_validation_box',
            __('✅ Product Validation ID', 'custom-product-validation'),
            array($this, 'render_simple_meta_box'),
            'product',
            'side',
            'high'
        );
    }

    /**
     * Render simple meta box
     */
    public function render_simple_meta_box($post)
    {
        $value = get_post_meta($post->ID, '_custom_validation_id', true);
        wp_nonce_field('cpv_save_simple', 'cpv_simple_nonce');
?>
        <div style="padding: 10px 0;">
            <p>
                <label for="cpv_validation_id_simple" style="display: block; margin-bottom: 5px; font-weight: 600;">
                    <?php _e('Validation ID:', 'custom-product-validation'); ?>
                </label>
                <input 
                    type="text" 
                    id="cpv_validation_id_simple"
                    name="_custom_validation_id" 
                    value="<?php echo esc_attr($value); ?>" 
                    placeholder="e.g., A12345"
                    style="width: 100%; padding: 8px; font-size: 14px; border: 2px solid #2271b1; border-radius: 4px; font-family: monospace;"
                />
            </p>
            <p style="color: #666; font-size: 12px; margin: 8px 0 0 0;">
                <?php _e('Enter a unique ID for customer verification', 'custom-product-validation'); ?>
            </p>
            <?php if (!empty($value)): ?>
                <p style="background: #d4edda; padding: 8px; border-radius: 4px; margin: 10px 0 0 0;">
                    <strong>Current ID:</strong> <code style="font-size: 13px;"><?php echo esc_html($value); ?></code>
                </p>
            <?php
        endif; ?>
        </div>
        <?php
    }

    /**
     * Save using WooCommerce Product Object (Most Reliable)
     */
    public function save_via_product_object($product)
    {
        $product_id = $product->get_id();

        error_log('CPV SAVE VIA OBJECT: Running for product ID ' . $product_id);

        // Save validation ID
        if (isset($_POST['_custom_validation_id'])) {
            $value = sanitize_text_field($_POST['_custom_validation_id']);
            $product->update_meta_data('_custom_validation_id', $value);
            error_log('CPV SAVE VIA OBJECT: Set validation ID = ' . $value);
        }

        // Save autograph
        if (isset($_POST['_validation_autograph'])) {
            $value = sanitize_text_field($_POST['_validation_autograph']);
            $product->update_meta_data('_validation_autograph', $value);
            error_log('CPV SAVE VIA OBJECT: Set autograph = ' . $value);
        }

        // Save date
        if (isset($_POST['_validation_date'])) {
            $value = sanitize_text_field($_POST['_validation_date']);
            $product->update_meta_data('_validation_date', $value);
            error_log('CPV SAVE VIA OBJECT: Set date = ' . $value);
        }
    }

    /**
     * DIRECT SAVE - Simple and reliable
     */
    public function save_validation_fields_direct($post_id)
    {
        // Only for products
        if ('product' !== get_post_type($post_id)) {
            error_log('CPV SAVE: Not a product, type is: ' . get_post_type($post_id));
            return;
        }

        // Skip autosave
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            error_log('CPV SAVE: Skipping autosave');
            return;
        }

        error_log('CPV SAVE: Running for product ID ' . $post_id);
        error_log('CPV SAVE: POST data validation_id = ' . (isset($_POST['_custom_validation_id']) ? $_POST['_custom_validation_id'] : 'NOT SET'));

        // Save validation ID
        if (isset($_POST['_custom_validation_id'])) {
            $value = sanitize_text_field($_POST['_custom_validation_id']);
            update_post_meta($post_id, '_custom_validation_id', $value);
            error_log('CPV SAVE: Saved validation ID = ' . $value);
        }
        else {
            error_log('CPV SAVE: _custom_validation_id NOT in POST');
        }

        // Save autograph
        if (isset($_POST['_validation_autograph'])) {
            $value = sanitize_text_field($_POST['_validation_autograph']);
            update_post_meta($post_id, '_validation_autograph', $value);
            error_log('CPV SAVE: Saved autograph = ' . $value);
        }

        // Save date
        if (isset($_POST['_validation_date'])) {
            $value = sanitize_text_field($_POST['_validation_date']);
            update_post_meta($post_id, '_validation_date', $value);
            error_log('CPV SAVE: Saved date = ' . $value);
        }

        // Save custom fields
        $fields_settings = get_option('cpv_fields_settings', array());
        foreach ($fields_settings as $key => $field) {
            // Skip default fields (already handled above)
            if (in_array($key, array('validation_id', 'autograph', 'date'))) {
                continue;
            }

            $meta_key = '_validation_' . $key;
            if (isset($_POST[$meta_key])) {
                $value = sanitize_text_field($_POST[$meta_key]);
                update_post_meta($post_id, $meta_key, $value);
                error_log('CPV SAVE: Saved custom field ' . $meta_key . ' = ' . $value);
            }
        }

        // Verify it was saved
        $check = get_post_meta($post_id, '_custom_validation_id', true);
        error_log('CPV SAVE: Verification check - value in DB = ' . $check);
    }

    /**
     * Save custom validation ID field (OLD - BACKUP)
     */
    public function save_validation_id_field($post_id, $post = null)
    {
        // Verify this is a product
        if (get_post_type($post_id) !== 'product') {
            return;
        }

        // Check autosave
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        // Check user permissions
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        // Get the validation ID from POST data
        $validation_id = isset($_POST['_custom_validation_id']) ? sanitize_text_field(trim($_POST['_custom_validation_id'])) : '';
        $autograph = isset($_POST['_validation_autograph']) ? sanitize_text_field(trim($_POST['_validation_autograph'])) : '';
        $date = isset($_POST['_validation_date']) ? sanitize_text_field(trim($_POST['_validation_date'])) : '';

        // Save using update_post_meta (works for both new and existing values)
        update_post_meta($post_id, '_custom_validation_id', $validation_id);
        update_post_meta($post_id, '_validation_autograph', $autograph);
        update_post_meta($post_id, '_validation_date', $date);

        // Also save using WooCommerce product object for compatibility
        $product = wc_get_product($post_id);
        if ($product) {
            $product->update_meta_data('_custom_validation_id', $validation_id);
            $product->update_meta_data('_validation_autograph', $autograph);
            $product->update_meta_data('_validation_date', $date);
            $product->save();
        }

        // Set transient for success notice if not empty
        if (!empty($validation_id)) {
            set_transient('cpv_validation_id_saved', $validation_id, 30);
        }
    }

    /**
     * Simple save method - backup (no nonce required)
     */
    public function save_validation_id_simple($post_id, $post, $update)
    {
        // Verify this is a product
        if (get_post_type($post_id) !== 'product') {
            return;
        }

        // Check autosave
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        // Check permissions
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        // Save all validation fields if they exist in POST
        if (isset($_POST['_custom_validation_id'])) {
            $validation_id = sanitize_text_field(trim($_POST['_custom_validation_id']));
            update_post_meta($post_id, '_custom_validation_id', $validation_id);
        }

        if (isset($_POST['_validation_autograph'])) {
            $autograph = sanitize_text_field(trim($_POST['_validation_autograph']));
            update_post_meta($post_id, '_validation_autograph', $autograph);
        }

        if (isset($_POST['_validation_date'])) {
            $date = sanitize_text_field(trim($_POST['_validation_date']));
            update_post_meta($post_id, '_validation_date', $date);
        }
    }

    /**
     * Sync validation ID to custom post type
     */
    public function sync_validation_post($product_id)
    {
        // Prevent running on autosave
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        // Check if this is a product
        if (get_post_type($product_id) !== 'product') {
            return;
        }

        // Prevent multiple runs
        static $already_run = array();
        if (isset($already_run[$product_id])) {
            return;
        }
        $already_run[$product_id] = true;

        // Get validation ID
        $validation_id = get_post_meta($product_id, '_custom_validation_id', true);

        // If empty, don't create a validation post
        if (empty($validation_id)) {
            return;
        }

        // Get autograph, date, and event
        $autograph = get_post_meta($product_id, '_validation_autograph', true);
        $date = get_post_meta($product_id, '_validation_date', true);
        $event = get_post_meta($product_id, '_validation_event', true);

        // Check if validation post already exists for this ID
        $existing_posts = get_posts(array(
            'post_type' => 'product_validation',
            'meta_query' => array(
                    array(
                    'key' => '_validation_id',
                    'value' => $validation_id,
                )
            ),
            'posts_per_page' => 1,
            'post_status' => 'any',
        ));

        // Get product name
        $product = wc_get_product($product_id);
        $product_name = $product ? $product->get_name() : get_the_title($product_id);

        if (!empty($existing_posts)) {
            // Update existing validation post
            $validation_post_id = $existing_posts[0]->ID;
            wp_update_post(array(
                'ID' => $validation_post_id,
                'post_title' => $validation_id . ' - ' . $product_name,
                'post_status' => 'publish',
            ));
            update_post_meta($validation_post_id, '_product_id', $product_id);
            update_post_meta($validation_post_id, '_validation_autograph', $autograph);
            update_post_meta($validation_post_id, '_validation_date', $date);
            update_post_meta($validation_post_id, '_validation_event', $event);

            // Set success transient
            set_transient('cpv_validation_synced', 'Validation entry updated in "All Validations" list.', 30);
        }
        else {
            // Create new validation post
            $validation_post_id = wp_insert_post(array(
                'post_type' => 'product_validation',
                'post_title' => $validation_id . ' - ' . $product_name,
                'post_status' => 'publish',
            ));

            if ($validation_post_id && !is_wp_error($validation_post_id)) {
                update_post_meta($validation_post_id, '_validation_id', $validation_id);
                update_post_meta($validation_post_id, '_product_id', $product_id);
                update_post_meta($validation_post_id, '_validation_autograph', $autograph);
                update_post_meta($validation_post_id, '_validation_date', $date);
                update_post_meta($validation_post_id, '_validation_event', $event);

                // Set success transient
                set_transient('cpv_validation_synced', 'Validation entry created in "All Validations" list.', 30);
            }
            else {
                // Set error transient
                set_transient('cpv_validation_error', 'Failed to create validation post. Please try again.', 30);
            }
        }
    }

    /**
     * AJAX handler for validation
     */
    public function ajax_validate_product_id()
    {
        check_ajax_referer('cpv_nonce', 'nonce');

        $validation_id = isset($_POST['validation_id']) ? sanitize_text_field($_POST['validation_id']) : '';
        $validation_id = trim($validation_id);

        if (empty($validation_id)) {
            wp_send_json_error(array(
                'message' => __('Please enter a validation ID.', 'custom-product-validation')
            ));
        }

        // If user copied full line like "ICON000123 - Elisabeth Shue" (name after " - "), extract only the ID part.
        // Do NOT strip when format is "ICON - 12347" (numbers after " - " = part of ID).
        if (strpos($validation_id, ' - ') !== false) {
            $after = trim(substr($validation_id, strpos($validation_id, ' - ') + 3));
            // Only strip if part after " - " contains letters (looks like a name, not ID numbers)
            if (!empty($after) && preg_match('/[a-zA-Z]/', $after)) {
                $validation_id = trim(substr($validation_id, 0, strpos($validation_id, ' - ')));
            }
        }

        if (empty($validation_id)) {
            wp_send_json_error(array(
                'message' => __('Please enter a validation ID.', 'custom-product-validation')
            ));
        }

        // Search for validation ID in custom post type
        $validation_posts = get_posts(array(
            'post_type' => 'product_validation',
            'meta_query' => array(
                    array(
                    'key' => '_validation_id',
                    'value' => $validation_id,
                )
            ),
            'posts_per_page' => 1,
        ));

        if (!empty($validation_posts)) {
            $validation_post = $validation_posts[0];
            $product_id = get_post_meta($validation_post->ID, '_product_id', true);

            if ($product_id) {
                $product = wc_get_product($product_id);

                if ($product && $product->get_status() === 'publish') {
                    // Get product image
                    $image_id = $product->get_image_id();
                    $image_url = $image_id ? wp_get_attachment_image_url($image_id, 'medium') : wc_placeholder_img_src('medium');

                    // Get additional validation data
                    $autograph = get_post_meta($product_id, '_validation_autograph', true);
                    $date = get_post_meta($product_id, '_validation_date', true);
                    $event = get_post_meta($product_id, '_validation_event', true);

                    // Get all custom fields
                    $custom_fields = array();
                    $fields_settings = get_option('cpv_fields_settings', array());
                    foreach ($fields_settings as $key => $field) {
                        if ($field['enabled']) {
                            $meta_key = ($key === 'validation_id') ? '_custom_validation_id' : '_validation_' . $key;
                            $value = get_post_meta($product_id, $meta_key, true);
                            if (!empty($value)) {
                                $custom_fields[$key] = array(
                                    'label' => $field['label'],
                                    'value' => $value,
                                );
                            }
                        }
                    }

                    wp_send_json_success(array(
                        'message' => __('Validation successful!', 'custom-product-validation'),
                        'validation_id' => $validation_id,
                        'product_name' => $product->get_name(),
                        'product_url' => get_permalink($product_id),
                        'product_image' => $image_url,
                        'autograph' => $autograph,
                        'date' => $date,
                        'event' => $event,
                        'custom_fields' => $custom_fields,
                    ));
                }
            }
        }

        wp_send_json_error(array(
            'message' => __('Number cannot be found. Please try again.', 'custom-product-validation')
        ));
    }

    /**
     * Recursively extract content from Gutenberg blocks (including wp-block-group)
     */
    private function extract_content_from_blocks($blocks)
    {
        $content = '';

        if (!is_array($blocks)) {
            return $content;
        }

        foreach ($blocks as $block) {
            // Check block name (including wp-block-group, core/group, etc.)
            $block_name = isset($block['blockName']) ? $block['blockName'] : '';

            // Check innerHTML (rendered content)
            if (isset($block['innerHTML']) && is_string($block['innerHTML'])) {
                $content .= ' ' . $block['innerHTML'];
            }

            // Check innerContent array
            if (isset($block['innerContent']) && is_array($block['innerContent'])) {
                foreach ($block['innerContent'] as $inner_content) {
                    if (is_string($inner_content)) {
                        $content .= ' ' . $inner_content;
                    }
                }
            }

            // Check innerBlocks recursively (for wp-block-group, columns, etc.)
            if (isset($block['innerBlocks']) && is_array($block['innerBlocks']) && !empty($block['innerBlocks'])) {
                $content .= ' ' . $this->extract_content_from_blocks($block['innerBlocks']);
            }

            // Check attrs for any content
            if (isset($block['attrs']) && is_array($block['attrs'])) {
                foreach ($block['attrs'] as $attr_value) {
                    if (is_string($attr_value)) {
                        $content .= ' ' . $attr_value;
                    }
                }
            }
        }

        return $content;
    }

    /**
     * Process shortcodes in Gutenberg blocks (including wp-block-group)
     */
    public function process_shortcodes_in_block($block_content, $block)
    {
        // Check if this block contains our shortcodes
        if (empty($block_content)) {
            return $block_content;
        }

        // Check for shortcodes in block content
        $has_validation = stripos($block_content, 'cpv_product_validation') !== false;
        $has_icon_coa = stripos($block_content, 'cpv_icon_coa_verification') !== false;

        // Enqueue assets if shortcodes found
        if ($has_validation && !wp_style_is('cpv-frontend-style', 'enqueued')) {
            wp_enqueue_style('cpv-frontend-style', CPV_PLUGIN_URL . 'assets/css/frontend.css', array(), CPV_VERSION);
            wp_enqueue_script('cpv-frontend-script', CPV_PLUGIN_URL . 'assets/css/js/frontend.js', array('jquery'), CPV_VERSION, true);

            wp_localize_script('cpv-frontend-script', 'cpvAjax', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('cpv_nonce'),
            ));
        }

        if ($has_icon_coa && !wp_style_is('cpv-icon-coa-style', 'enqueued')) {
            // Ensure popup uses the same styling as [product_validation]
            if (!wp_style_is('cpv-frontend-style', 'enqueued')) {
                wp_enqueue_style('cpv-frontend-style', CPV_PLUGIN_URL . 'assets/css/frontend.css', array(), CPV_VERSION);
            }

            wp_enqueue_style('cpv-icon-coa-style', CPV_PLUGIN_URL . 'assets/css/icon-coa-page.css', array(), CPV_VERSION);
            wp_enqueue_script('cpv-frontend-script', CPV_PLUGIN_URL . 'assets/css/js/frontend.js', array('jquery'), CPV_VERSION, true);

            wp_localize_script('cpv-frontend-script', 'cpvAjax', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('cpv_nonce'),
            ));
        }

        // Ensure shortcodes are executed (WordPress should do this, but ensure it happens)
        if ($has_validation || $has_icon_coa) {
            $block_content = do_shortcode($block_content);
        }

        return $block_content;
    }

    /**
     * Detect shortcodes in content and enqueue assets
     */
    public function detect_shortcodes_in_content($content)
    {
        if (empty($content)) {
            return $content;
        }

        // Check for shortcodes in content
        $has_validation = strpos($content, 'cpv_product_validation') !== false;
        $has_icon_coa = strpos($content, 'cpv_icon_coa_verification') !== false;

        // Enqueue assets if shortcodes found
        if ($has_validation && !wp_style_is('cpv-frontend-style', 'enqueued')) {
            wp_enqueue_style('cpv-frontend-style', CPV_PLUGIN_URL . 'assets/css/frontend.css', array(), CPV_VERSION);
            wp_enqueue_script('cpv-frontend-script', CPV_PLUGIN_URL . 'assets/css/js/frontend.js', array('jquery'), CPV_VERSION, true);

            wp_localize_script('cpv-frontend-script', 'cpvAjax', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('cpv_nonce'),
            ));
        }

        if ($has_icon_coa && !wp_style_is('cpv-icon-coa-style', 'enqueued')) {
            // Ensure popup uses the same styling as [product_validation]
            if (!wp_style_is('cpv-frontend-style', 'enqueued')) {
                wp_enqueue_style('cpv-frontend-style', CPV_PLUGIN_URL . 'assets/css/frontend.css', array(), CPV_VERSION);
            }

            wp_enqueue_style('cpv-icon-coa-style', CPV_PLUGIN_URL . 'assets/css/icon-coa-page.css', array(), CPV_VERSION);
            wp_enqueue_script('cpv-frontend-script', CPV_PLUGIN_URL . 'assets/css/js/frontend.js', array('jquery'), CPV_VERSION, true);

            wp_localize_script('cpv-frontend-script', 'cpvAjax', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('cpv_nonce'),
            ));
        }

        return $content;
    }

    /**
     * Enqueue frontend assets
     */
    public function enqueue_frontend_assets()
    {
        global $post, $wp_query;

        // Get content from multiple sources (works with Elementor, Gutenberg, etc.)
        $post_content = '';
        $elementor_data = '';
        $gutenberg_blocks = '';

        // Check current post object
        if (is_object($post)) {
            $post_content = $post->post_content;
            $elementor_data = get_post_meta($post->ID, '_elementor_data', true);
        }

        // Check queried object (for homepage, archive pages, etc.)
        $queried_object = get_queried_object();
        if (is_object($queried_object)) {
            if (isset($queried_object->post_content)) {
                $post_content = $queried_object->post_content;
            }
            if (isset($queried_object->ID)) {
                $elementor_data = get_post_meta($queried_object->ID, '_elementor_data', true);
            }
        }

        // Check homepage if it's a static page
        if (is_front_page() || is_home()) {
            $front_page_id = get_option('page_on_front');
            if ($front_page_id) {
                $front_page = get_post($front_page_id);
                if ($front_page) {
                    $post_content = $front_page->post_content;
                    $elementor_data = get_post_meta($front_page_id, '_elementor_data', true);
                }
            }
        }

        // Check Gutenberg blocks content - specifically handle wp-block-group
        if (function_exists('parse_blocks') && !empty($post_content)) {
            $blocks = parse_blocks($post_content);
            $gutenberg_blocks = $this->extract_content_from_blocks($blocks);
        }

        // Combine all content sources for shortcode detection
        $all_content = $post_content . ' ' . $elementor_data . ' ' . $gutenberg_blocks;

        // Check if shortcodes exist in any content source (case-insensitive)
        $all_content_lower = strtolower($all_content);
        $has_validation = stripos($all_content, 'cpv_product_validation') !== false;
        $has_icon_coa = stripos($all_content, 'cpv_icon_coa_verification') !== false;

        // Standard validation form
        if ($has_validation) {
            wp_enqueue_style('cpv-frontend-style', CPV_PLUGIN_URL . 'assets/css/frontend.css', array(), CPV_VERSION);
            wp_enqueue_script('cpv-frontend-script', CPV_PLUGIN_URL . 'assets/css/js/frontend.js', array('jquery'), CPV_VERSION, true);

            wp_localize_script('cpv-frontend-script', 'cpvAjax', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('cpv_nonce'),
            ));
        }

        // ICON COA verification page
        if ($has_icon_coa) {
            // Ensure popup uses the same styling as [product_validation]
            wp_enqueue_style('cpv-frontend-style', CPV_PLUGIN_URL . 'assets/css/frontend.css', array(), CPV_VERSION);

            wp_enqueue_style('cpv-icon-coa-style', CPV_PLUGIN_URL . 'assets/css/icon-coa-page.css', array(), CPV_VERSION);
            wp_enqueue_script('cpv-frontend-script', CPV_PLUGIN_URL . 'assets/css/js/frontend.js', array('jquery'), CPV_VERSION, true);

            wp_localize_script('cpv-frontend-script', 'cpvAjax', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('cpv_nonce'),
            ));
        }
    }

    /**
     * Output dynamic CSS for custom colors
     */
    public function output_custom_colors_css()
    {
        $primary_color = get_option('cpv_primary_color', '#FFD08E');
        $secondary_color = get_option('cpv_secondary_color', '#FF9A3C');
        $text_color = get_option('cpv_text_color', '#2c1810');
        $label_text_color = get_option('cpv_label_text_color', '#6c757d');
        $button_text_color = get_option('cpv_button_text_color', '#ffffff');

?>
        <style id="cpv-custom-colors">
            /* Dynamic Popup Colors */
            :root {
                --cpv-primary: <?php echo esc_attr($primary_color); ?>;
                --cpv-secondary: <?php echo esc_attr($secondary_color); ?>;
                --cpv-text: <?php echo esc_attr($text_color); ?>;
                --cpv-label-text: <?php echo esc_attr($label_text_color); ?>;
                --cpv-button-text: <?php echo esc_attr($button_text_color); ?>;
            }
            
            /* Popup Elements */
            .cpv-popup-banner {
                background: linear-gradient(135deg, var(--cpv-primary) 0%, var(--cpv-secondary) 100%) !important;
                color: var(--cpv-button-text) !important;
            }
            
            .cpv-popup-message {
                color: var(--cpv-text) !important;
            }
            
            .cpv-popup-verify-another {
                background: linear-gradient(135deg, var(--cpv-primary) 0%, var(--cpv-secondary) 100%) !important;
                color: var(--cpv-button-text) !important;
            }
            
            .cpv-popup-detail-icon {
                background: linear-gradient(135deg, var(--cpv-primary) 0%, var(--cpv-secondary) 100%) !important;
            }
            
            .cpv-popup-detail-icon .dashicons {
                color: var(--cpv-button-text) !important;
            }
            
            .cpv-popup-detail-label,
            .cpv-detail-label {
                color: var(--cpv-label-text) !important;
            }
            
            .cpv-popup-detail-value {
                color: var(--cpv-text) !important;
            }
            
            /* Validation ID Badge */
            .post-type-product_validation .column-validation_id strong {
                background: linear-gradient(135deg, var(--cpv-primary) 0%, var(--cpv-secondary) 100%) !important;
                color: var(--cpv-button-text) !important;
            }
            
            /* Loading Spinner */
            .cpv-spinner::before {
                border-color: var(--cpv-primary) transparent var(--cpv-primary) transparent !important;
            }
            
            .cpv-loading-text {
                color: var(--cpv-text) !important;
            }
            
            /* Admin Bar Styling */
            #wp-admin-bar-cpv-validations .ab-icon::before {
                content: '\f147';
                top: 2px;
            }
            
            #wp-admin-bar-cpv-validations > .ab-item {
                background: linear-gradient(135deg, rgba(255, 208, 142, 0.1) 0%, rgba(255, 154, 60, 0.1) 100%);
            }
            
            #wp-admin-bar-cpv-validations:hover > .ab-item {
                background: linear-gradient(135deg, var(--cpv-primary) 0%, var(--cpv-secondary) 100%);
                color: #fff;
            }
        </style>
        <?php
    }

    /**
     * Add menu to WordPress admin bar
     */
    public function add_admin_bar_menu($wp_admin_bar)
    {
        // Check if admin bar should be shown and user is logged in
        if (!is_user_logged_in()) {
            return;
        }

        // Check if setting is enabled
        $show_in_admin_bar = get_option('cpv_show_in_admin_bar', '1');
        if ($show_in_admin_bar !== '1') {
            return;
        }

        // Check if user has capability (allow editors and admins)
        if (!current_user_can('edit_posts')) {
            return;
        }

        // Add main menu
        $wp_admin_bar->add_node(array(
            'id' => 'cpv-validations',
            'title' => '<span class="ab-icon dashicons dashicons-yes-alt"></span><span class="ab-label">Validations</span>',
            'href' => admin_url('edit.php?post_type=product_validation'),
            'meta' => array(
                'title' => __('Product Validations', 'custom-product-validation'),
                'class' => 'cpv-admin-bar-menu',
            ),
        ));

        // Add submenu items
        $wp_admin_bar->add_node(array(
            'parent' => 'cpv-validations',
            'id' => 'cpv-all-validations',
            'title' => __('All Validations', 'custom-product-validation'),
            'href' => admin_url('edit.php?post_type=product_validation'),
        ));

        $wp_admin_bar->add_node(array(
            'parent' => 'cpv-validations',
            'id' => 'cpv-add-validation',
            'title' => __('Add Validation', 'custom-product-validation'),
            'href' => admin_url('admin.php?page=cpv-add-validation'),
        ));

        $wp_admin_bar->add_node(array(
            'parent' => 'cpv-validations',
            'id' => 'cpv-manage-fields',
            'title' => __('Manage Fields', 'custom-product-validation'),
            'href' => admin_url('admin.php?page=cpv-fields'),
        ));

        $wp_admin_bar->add_node(array(
            'parent' => 'cpv-validations',
            'id' => 'cpv-settings',
            'title' => __('Settings', 'custom-product-validation'),
            'href' => admin_url('admin.php?page=cpv-settings'),
        ));
    }

    /**
     * Enqueue admin assets
     */
    public function enqueue_admin_assets($hook)
    {
        global $post_type;

        // Load on product edit pages
        if (('post.php' === $hook || 'post-new.php' === $hook) && 'product' === $post_type) {
            wp_enqueue_style('cpv-admin-style', CPV_PLUGIN_URL . 'assets/css/admin.css', array(), CPV_VERSION);

            // Add debug script to check form submission
            wp_add_inline_script('jquery', "
                jQuery(document).ready(function($) {
                    console.log('CPV: Debug script loaded');
                    
                    // Check if fields exist
                    var valIdField = $('#_custom_validation_id');
                    var autographField = $('#_validation_autograph');
                    var dateField = $('#_validation_date');
                    
                    console.log('CPV: Validation ID field exists:', valIdField.length > 0);
                    console.log('CPV: Autograph field exists:', autographField.length > 0);
                    console.log('CPV: Date field exists:', dateField.length > 0);
                    
                    if (valIdField.length) {
                        console.log('CPV: Current Validation ID value:', valIdField.val());
                    }
                    
                    // Log on form submit
                    $('#post').on('submit', function() {
                        console.log('CPV: Form submitting...');
                        console.log('CPV: Validation ID field value:', $('#_custom_validation_id').val());
                        console.log('CPV: Autograph field value:', $('#_validation_autograph').val());
                        console.log('CPV: Date field value:', $('#_validation_date').val());
                    });
                });
            ");
        }

        // Load on validation post type list page
        if ('edit.php' === $hook && 'product_validation' === $post_type) {
            wp_enqueue_style('cpv-admin-style', CPV_PLUGIN_URL . 'assets/css/admin.css', array(), CPV_VERSION);
        }
    }

    /**
     * Set custom columns for validation post type admin list
     */
    public function set_custom_columns($columns)
    {
        // Remove date column temporarily
        $date = $columns['date'];
        unset($columns['date']);

        // Add custom columns
        $columns['validation_id'] = __('Validation ID', 'custom-product-validation');
        $columns['product_name'] = __('Product', 'custom-product-validation');
        $columns['product_status'] = __('Product Status', 'custom-product-validation');

        // Re-add date column at the end
        $columns['date'] = $date;

        return $columns;
    }

    /**
     * Display custom column content
     */
    public function custom_column_content($column, $post_id)
    {
        switch ($column) {
            case 'validation_id':
                $validation_id = get_post_meta($post_id, '_validation_id', true);
                if ($validation_id) {
                    echo '<strong style="font-family: monospace; font-size: 14px; color: #2271b1;">' . esc_html($validation_id) . '</strong>';
                }
                else {
                    echo '<span style="color: #999;">—</span>';
                }
                break;

            case 'product_name':
                $product_id = get_post_meta($post_id, '_product_id', true);
                if ($product_id) {
                    $product = wc_get_product($product_id);
                    if ($product) {
                        $edit_link = get_edit_post_link($product_id);
                        $view_link = get_permalink($product_id);
                        echo '<a href="' . esc_url($edit_link) . '" style="font-weight: 600;">' . esc_html($product->get_name()) . '</a>';
                        echo '<div class="row-actions">';
                        echo '<span class="edit"><a href="' . esc_url($edit_link) . '">Edit Product</a> | </span>';
                        echo '<span class="view"><a href="' . esc_url($view_link) . '" target="_blank">View</a></span>';
                        echo '</div>';
                    }
                    else {
                        echo '<span style="color: #d63638;">Product not found</span>';
                    }
                }
                else {
                    echo '<span style="color: #999;">—</span>';
                }
                break;

            case 'product_status':
                $product_id = get_post_meta($post_id, '_product_id', true);
                if ($product_id) {
                    $product = wc_get_product($product_id);
                    if ($product) {
                        $status = $product->get_status();
                        $status_labels = array(
                            'publish' => array('label' => 'Published', 'color' => '#00a32a'),
                            'draft' => array('label' => 'Draft', 'color' => '#996800'),
                            'pending' => array('label' => 'Pending', 'color' => '#996800'),
                            'private' => array('label' => 'Private', 'color' => '#2271b1'),
                        );

                        $label_data = isset($status_labels[$status]) ? $status_labels[$status] : array('label' => ucfirst($status), 'color' => '#999');

                        echo '<span style="display: inline-block; padding: 3px 8px; background: ' . $label_data['color'] . '; color: #fff; border-radius: 3px; font-size: 11px; font-weight: 600;">' . esc_html($label_data['label']) . '</span>';
                    }
                    else {
                        echo '<span style="color: #d63638;">N/A</span>';
                    }
                }
                else {
                    echo '<span style="color: #999;">—</span>';
                }
                break;
        }
    }

    /**
     * Make columns sortable
     */
    public function sortable_columns($columns)
    {
        $columns['validation_id'] = 'validation_id';
        $columns['product_name'] = 'product_name';
        return $columns;
    }

    /**
     * Display validation ID in order item meta
     */
    public function display_validation_id_in_order($item_id, $item, $order, $plain_text = false)
    {
        // Get product ID from order item
        $product_id = $item->get_product_id();

        if (!$product_id) {
            return;
        }

        // Get validation ID
        $validation_id = get_post_meta($product_id, '_custom_validation_id', true);

        if (!empty($validation_id)) {
            if ($plain_text) {
                echo "\n" . __('Validation ID: ', 'custom-product-validation') . $validation_id;
            }
            else {
                echo '<div class="cpv-order-validation-id" style="margin-top: 10px; padding: 10px; background: #f0f6fc; border-left: 3px solid #2271b1; border-radius: 4px;">';
                echo '<strong style="color: #2271b1;">' . __('🔐 Product Validation ID:', 'custom-product-validation') . '</strong> ';
                echo '<code style="background: #fff; padding: 4px 8px; border-radius: 3px; font-size: 14px; font-weight: 600; color: #2271b1;">' . esc_html($validation_id) . '</code>';
                echo '<p style="margin: 8px 0 0 0; font-size: 12px; color: #666;">' . __('Use this ID to verify your product authenticity.', 'custom-product-validation') . '</p>';
                echo '</div>';
            }
        }
    }

    /**
     * Display all validation IDs after order (Thank You page and My Account)
     */
    public function display_validation_ids_after_order($order_id)
    {
        if (!$order_id) {
            return;
        }

        $order = wc_get_order($order_id);

        if (!$order) {
            return;
        }

        $validation_ids = array();

        // Get all items in the order
        foreach ($order->get_items() as $item_id => $item) {
            $product_id = $item->get_product_id();
            $validation_id = get_post_meta($product_id, '_custom_validation_id', true);

            if (!empty($validation_id)) {
                $validation_ids[] = array(
                    'product_name' => $item->get_name(),
                    'validation_id' => $validation_id,
                    'quantity' => $item->get_quantity(),
                );
            }
        }

        // Display validation IDs if any exist
        if (!empty($validation_ids)) {
?>
            <section class="cpv-order-validations" style="margin-top: 30px; padding: 20px; background: #f9f9f9; border: 2px solid #2271b1; border-radius: 8px;">
                <h2 style="margin: 0 0 15px 0; color: #2271b1; font-size: 20px;">
                    🔐 <?php _e('Product Validation IDs', 'custom-product-validation'); ?>
                </h2>
                <p style="margin: 0 0 15px 0; color: #666;">
                    <?php _e('Please save these validation IDs. You can use them to verify the authenticity of your products.', 'custom-product-validation'); ?>
                </p>
                
                <div class="cpv-validation-list">
                    <?php foreach ($validation_ids as $item): ?>
                        <div class="cpv-validation-item" style="margin-bottom: 15px; padding: 15px; background: #fff; border-radius: 6px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                                <div style="flex: 1; min-width: 200px;">
                                    <strong style="font-size: 16px; color: #333;">
                                        <?php echo esc_html($item['product_name']); ?>
                                    </strong>
                                    <?php if ($item['quantity'] > 1): ?>
                                        <span style="color: #999; font-size: 14px;">
                                            (× <?php echo $item['quantity']; ?>)
                                        </span>
                                    <?php
                endif; ?>
                                </div>
                                <div style="text-align: right;">
                                    <div style="font-size: 12px; color: #666; margin-bottom: 5px;">
                                        <?php _e('Validation ID:', 'custom-product-validation'); ?>
                                    </div>
                                    <code style="display: inline-block; background: #f0f6fc; color: #2271b1; padding: 8px 16px; border-radius: 4px; font-size: 16px; font-weight: 700; letter-spacing: 1px;">
                                        <?php echo esc_html($item['validation_id']); ?>
                                    </code>
                                </div>
                            </div>
                        </div>
                    <?php
            endforeach; ?>
                </div>
                
                <?php
            // Get the verification page URL if shortcode exists
            $pages = get_posts(array(
                'post_type' => 'page',
                'post_status' => 'publish',
                's' => '[product_validation]',
                'posts_per_page' => 1,
            ));

            if (!empty($pages)) {
                $verification_url = get_permalink($pages[0]->ID);
?>
                    <div style="margin-top: 20px; padding: 15px; background: #d4edda; border-radius: 6px;">
                        <p style="margin: 0 0 10px 0; font-weight: 600; color: #155724;">
                            ✅ <?php _e('Verify Your Product:', 'custom-product-validation'); ?>
                        </p>
                        <a href="<?php echo esc_url($verification_url); ?>" 
                           class="button" 
                           style="display: inline-block; padding: 10px 20px; background: #2271b1; color: #fff; text-decoration: none; border-radius: 5px; font-weight: 600;">
                            <?php _e('Verify Product Now', 'custom-product-validation'); ?> →
                        </a>
                    </div>
                <?php
            }?>
            </section>
            <?php
        }
    }

    /**
     * Add validation ID to order emails
     */
    public function add_validation_id_to_email($item_id, $item, $order, $plain_text = false)
    {
        // Only show in email context
        if (!is_email_context()) {
            return;
        }

        $product_id = $item->get_product_id();

        if (!$product_id) {
            return;
        }

        $validation_id = get_post_meta($product_id, '_custom_validation_id', true);

        if (!empty($validation_id)) {
            if ($plain_text) {
                echo "\n" . __('Validation ID: ', 'custom-product-validation') . $validation_id . "\n";
            }
            else {
                echo '<div style="margin: 10px 0; padding: 10px; background: #f0f6fc; border-left: 3px solid #2271b1;">';
                echo '<strong style="color: #2271b1;">' . __('Validation ID:', 'custom-product-validation') . '</strong> ';
                echo '<span style="font-family: monospace; font-weight: 600; font-size: 14px;">' . esc_html($validation_id) . '</span>';
                echo '</div>';
            }
        }
    }
}

/**
 * Check if we're in email context
 */
function is_email_context()
{
    return did_action('woocommerce_email_header');
}

// Initialize the plugin
function cpv_init()
{
    // Only initialize if WooCommerce is active
    if (cpv_is_woocommerce_active()) {
        return Custom_Product_Validation::get_instance();
    }
}
add_action('plugins_loaded', 'cpv_init');

// Activation hook
register_activation_hook(__FILE__, 'cpv_activate');
function cpv_activate()
{
    // Only proceed if WooCommerce is active
    if (cpv_is_woocommerce_active()) {
        // Register the post type
        $plugin = Custom_Product_Validation::get_instance();
        $plugin->register_validation_post_type();

        // Flush rewrite rules
        flush_rewrite_rules();
    }
}

// Deactivation hook
register_deactivation_hook(__FILE__, 'cpv_deactivate');
function cpv_deactivate()
{
    flush_rewrite_rules();
}

/**
 * Declare WooCommerce HPOS compatibility
 */
add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

/**
 * Declare WooCommerce feature compatibility
 */
add_action('before_woocommerce_init', function () {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, false);
    }
});