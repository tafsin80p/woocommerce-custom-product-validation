<?php
/**
 * Elementor Product Validation Widget
 * Same functionality as [product_validation] shortcode with full edit options.
 */

if (!defined('ABSPATH')) {
    exit;
}

class CPV_Elementor_Widget_Product_Validation extends \Elementor\Widget_Base {

    public function get_name() {
        return 'cpv_product_validation';
    }

    public function get_title() {
        return __('Product Validation', 'custom-product-validation');
    }

    public function get_icon() {
        return 'eicon-form-horizontal';
    }

    public function get_categories() {
        return ['general'];
    }

    public function get_keywords() {
        return ['validation', 'verify', 'product', 'cpv', 'form'];
    }

    protected function register_controls() {
        $assets_url = defined('CPV_PLUGIN_URL') ? CPV_PLUGIN_URL . 'assets/' : plugin_dir_url(dirname(dirname(__FILE__))) . 'assets/';

        // ─── Content ─────────────────────────────────────────────────────────
        $this->start_controls_section('content_section', [
            'label' => __('Content', 'custom-product-validation'),
            'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
        ]);

        $this->add_control('label_text', [
            'label'       => __('Label Text', 'custom-product-validation'),
            'type'        => \Elementor\Controls_Manager::TEXT,
            'default'     => __('VERIFY YOUR ICON COA', 'custom-product-validation'),
        ]);

        $this->add_control('prefix', [
            'label'       => __('Input Prefix', 'custom-product-validation'),
            'type'        => \Elementor\Controls_Manager::TEXT,
            'default'     => 'ICON - ',
            'description' => __('Fixed text before the input (user cannot delete it).', 'custom-product-validation'),
        ]);

        $this->add_control('placeholder', [
            'label'   => __('Placeholder', 'custom-product-validation'),
            'type'    => \Elementor\Controls_Manager::TEXT,
            'default' => '12345',
        ]);

        $this->add_control('button_text', [
            'label'   => __('Button Text', 'custom-product-validation'),
            'type'    => \Elementor\Controls_Manager::TEXT,
            'default' => 'GO',
        ]);

        $this->end_controls_section();

        // ─── Redirect URLs ────────────────────────────────────────────────────
        $this->start_controls_section('urls_section', [
            'label' => __('Redirect URLs', 'custom-product-validation'),
            'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
        ]);

        $this->add_control('success_url', [
            'label'       => __('Success URL', 'custom-product-validation'),
            'type'        => \Elementor\Controls_Manager::URL,
            'placeholder' => __('Leave empty to show popup', 'custom-product-validation'),
        ]);

        $this->add_control('error_url', [
            'label'       => __('Error URL', 'custom-product-validation'),
            'type'        => \Elementor\Controls_Manager::URL,
            'placeholder' => __('Leave empty to show message below form', 'custom-product-validation'),
        ]);

        $this->add_control('verify_another_url', [
            'label'       => __('Verify Another Item URL', 'custom-product-validation'),
            'type'        => \Elementor\Controls_Manager::URL,
            'description' => __('Button in success popup. Empty = close popup and stay on page.', 'custom-product-validation'),
        ]);

        $this->end_controls_section();

        // ─── Popup (Success Modal) ─────────────────────────────────────────────
        $this->start_controls_section('popup_section', [
            'label' => __('Popup (Success Modal)', 'custom-product-validation'),
            'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
        ]);

        $this->add_control('popup_background', [
            'label'   => __('Popup Background Image', 'custom-product-validation'),
            'type'    => \Elementor\Controls_Manager::MEDIA,
            'default' => [
                'url' => '',
            ],
        ]);

        $this->add_control('popup_logo', [
            'label'   => __('Popup Header Logo', 'custom-product-validation'),
            'type'    => \Elementor\Controls_Manager::MEDIA,
            'default' => [
                'url' => $assets_url . 'logo.png',
            ],
        ]);

        $this->end_controls_section();
    }

    protected function render() {
        $s = $this->get_settings_for_display();

        $label_text  = $s['label_text'] ?: __('VERIFY YOUR ICON COA', 'custom-product-validation');
        $prefix      = $s['prefix'] ?: 'ICON - ';
        $placeholder = $s['placeholder'] ?: '12345';
        $button_text = $s['button_text'] ?: 'GO';

        $assets_url     = defined('CPV_PLUGIN_URL') ? CPV_PLUGIN_URL . 'assets/' : plugin_dir_url(dirname(dirname(__FILE__))) . 'assets/';
        $popup_bg_url   = !empty($s['popup_background']['url']) ? $s['popup_background']['url'] : '';
        $popup_logo_url = !empty($s['popup_logo']['url']) ? $s['popup_logo']['url'] : ($assets_url . 'logo.png');

        $success_url = !empty($s['success_url']['url']) ? $s['success_url']['url'] : '';
        $error_url   = !empty($s['error_url']['url']) ? $s['error_url']['url'] : '';
        $verify_another_url = !empty($s['verify_another_url']['url']) ? $s['verify_another_url']['url'] : get_option('cpv_verify_another_url', '');

        $verify_another_js = !empty($verify_another_url)
            ? 'window.location.href=\'' . esc_url($verify_another_url) . '\';'
            : 'document.getElementById(\'cpv-popup\').style.display=\'none\'; document.body.style.overflow=\'\'; var i=document.getElementById(\'cpv-validation-input\'); if(i){ i.value=\'' . esc_js($prefix) . '\'; i.focus(); }';
        ?>
        <div class="cpv-validation-wrapper"
             data-prefix="<?php echo esc_attr($prefix); ?>"
             data-success-url="<?php echo esc_url($success_url); ?>"
             data-error-url="<?php echo esc_url($error_url); ?>">
            <div class="cpv-validation-form">
                <label class="cpv-label">
                    <?php echo esc_html($label_text); ?>
                    <span class="cpv-arrow">→</span>
                </label>
                <input type="text"
                       id="cpv-validation-input"
                       class="cpv-input"
                       value="<?php echo esc_attr($prefix); ?>"
                       placeholder="<?php echo esc_attr($prefix . $placeholder); ?>"
                       autocomplete="off"
                       data-prefix="<?php echo esc_attr($prefix); ?>" />
                <button type="button" id="cpv-validation-btn" class="cpv-button"><?php echo esc_html($button_text); ?></button>
            </div>
            <div id="cpv-message" class="cpv-message"></div>
        </div>
        <?php
    }
}
