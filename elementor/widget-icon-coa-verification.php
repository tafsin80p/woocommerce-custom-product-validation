<?php
/**
 * Elementor ICON COA Verification Widget
 * Same functionality as [icon_coa_verification] shortcode with full edit options.
 */

if (!defined('ABSPATH')) {
    exit;
}

class CPV_Elementor_Widget_Icon_COA extends \Elementor\Widget_Base {

    public function get_name() {
        return 'cpv_icon_coa_verification';
    }

    public function get_title() {
        return __('ICON COA Verification', 'custom-product-validation');
    }

    public function get_icon() {
        return 'eicon-check-circle';
    }

    public function get_categories() {
        return ['general'];
    }

    public function get_keywords() {
        return ['verification', 'icon', 'coa', 'certification', 'validate', 'cpv'];
    }

    protected function register_controls() {
        $plugin_url = defined('CPV_PLUGIN_URL') ? CPV_PLUGIN_URL . 'assets/' : plugin_dir_url(dirname(dirname(__FILE__))) . 'assets/';

        // ─── Content: Text & Form ─────────────────────────────────────────────
        $this->start_controls_section('content_section', [
            'label' => __('Content', 'custom-product-validation'),
            'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
        ]);

        $this->add_control('instruction_text', [
            'label'       => __('Instruction Text', 'custom-product-validation'),
            'type'        => \Elementor\Controls_Manager::TEXTAREA,
            'default'     => __('Enter the certification number below to verify the authenticity of your item!', 'custom-product-validation'),
            'rows'        => 3,
            'placeholder' => __('e.g. Enter your certification number...', 'custom-product-validation'),
        ]);

        $this->add_control('prefix', [
            'label'       => __('Input Prefix', 'custom-product-validation'),
            'type'        => \Elementor\Controls_Manager::TEXT,
            'default'     => 'ICON - ',
            'description' => __('Fixed text before the input (user cannot delete it).', 'custom-product-validation'),
        ]);

        $this->add_control('input_placeholder', [
            'label'       => __('Input Placeholder', 'custom-product-validation'),
            'type'        => \Elementor\Controls_Manager::TEXT,
            'default'     => __('Certification Number', 'custom-product-validation'),
        ]);

        $this->add_control('button_text', [
            'label'   => __('Verify Button Text', 'custom-product-validation'),
            'type'    => \Elementor\Controls_Manager::TEXT,
            'default' => 'VERIFY',
        ]);

        $this->end_controls_section();

        // ─── Images: Card, Logo, Small Logo ───────────────────────────────────
        $this->start_controls_section('images_section', [
            'label' => __('Images', 'custom-product-validation'),
            'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
        ]);

        $this->add_control('card_background', [
            'label'   => __('Card Background Image', 'custom-product-validation'),
            'type'    => \Elementor\Controls_Manager::MEDIA,
            'default' => [
                'url' => $plugin_url . 'icon_bg.png',
            ],
        ]);

        $this->add_control('logo', [
            'label'   => __('Logo (ICON Signings)', 'custom-product-validation'),
            'type'    => \Elementor\Controls_Manager::MEDIA,
            'default' => [
                'url' => $plugin_url . 'logo.png',
            ],
        ]);

        $this->add_control('logo_small', [
            'label'   => __('Small Logo / Image Below Button', 'custom-product-validation'),
            'type'    => \Elementor\Controls_Manager::MEDIA,
            'default' => [
                'url' => $plugin_url . 'logoi.png',
            ],
        ]);

        $this->end_controls_section();

        // ─── URLs: Redirects ─────────────────────────────────────────────────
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

        // ─── Popup Images (optional) ──────────────────────────────────────────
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
                'url' => $plugin_url . 'logo.png',
            ],
        ]);

        $this->end_controls_section();
    }

    protected function render() {
        $s = $this->get_settings_for_display();

        $instruction = $s['instruction_text'] ?: __('Enter the certification number below to verify the authenticity of your item!', 'custom-product-validation');
        $prefix      = $s['prefix'] ?: 'ICON - ';
        $placeholder = $s['input_placeholder'] ?: __('Certification Number', 'custom-product-validation');
        $button_text = $s['button_text'] ?: 'VERIFY';

        $assets_url = defined('CPV_PLUGIN_URL') ? CPV_PLUGIN_URL . 'assets/' : plugin_dir_url(dirname(dirname(__FILE__))) . 'assets/';
        $card_bg_url    = !empty($s['card_background']['url']) ? $s['card_background']['url'] : ($assets_url . 'icon_bg.png');
        $logo_url      = !empty($s['logo']['url']) ? $s['logo']['url'] : ($assets_url . 'logo.png');
        $logo_small_url = !empty($s['logo_small']['url']) ? $s['logo_small']['url'] : ($assets_url . 'logoi.png');
        $popup_bg_url  = !empty($s['popup_background']['url']) ? $s['popup_background']['url'] : '';
        $popup_logo_url = !empty($s['popup_logo']['url']) ? $s['popup_logo']['url'] : ($assets_url . 'logo.png');

        $success_url = '';
        if (!empty($s['success_url']['url'])) {
            $success_url = $s['success_url']['url'];
        }
        $error_url = '';
        if (!empty($s['error_url']['url'])) {
            $error_url = $s['error_url']['url'];
        }
        $verify_another_url = '';
        if (!empty($s['verify_another_url']['url'])) {
            $verify_another_url = $s['verify_another_url']['url'];
        }
        if (empty($verify_another_url)) {
            $verify_another_url = get_option('cpv_verify_another_url', '');
        }

        $verify_another_js = '';
        if (!empty($verify_another_url)) {
            $verify_another_js = 'window.location.href=\'' . esc_url($verify_another_url) . '\';';
        } else {
            $verify_another_js = 'document.getElementById(\'icon-coa-popup\').style.display=\'none\'; document.body.style.overflow=\'\'; var i=document.getElementById(\'icon-coa-input\'); if(i){ i.value=\'' . esc_js($prefix) . '\'; i.focus(); }';
        }
        ?>
        <div class="icon-coa-verification-page">
            <div class="icon-coa-container">
                <div class="icon-coa-card" style="background-image: url('<?php echo esc_url($card_bg_url); ?>'); background-size: cover; background-position: center; background-repeat: no-repeat;">
                    <img src="<?php echo esc_url($logo_url); ?>" alt="<?php echo esc_attr__('ICON Signings', 'custom-product-validation'); ?>" class="icon-coa-logo" />
                    <p class="icon-coa-instruction"><?php echo esc_html($instruction); ?></p>
                    <div class="icon-coa-form"
                         data-prefix="<?php echo esc_attr($prefix); ?>"
                         data-success-url="<?php echo esc_url($success_url); ?>"
                         data-error-url="<?php echo esc_url($error_url); ?>">
                        <input type="text"
                               id="icon-coa-input"
                               class="icon-coa-input"
                               value="<?php echo esc_attr($prefix); ?>"
                               placeholder="<?php echo esc_attr($placeholder); ?>"
                               autocomplete="off"
                               data-prefix="<?php echo esc_attr($prefix); ?>" />
                        <button type="button" id="icon-coa-verify-btn" class="icon-coa-button"><?php echo esc_html($button_text); ?></button>
                        <img src="<?php echo esc_url($logo_small_url); ?>" alt="" class="icon-coa-logoi" />
                        <div id="icon-coa-message" class="icon-coa-message"></div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
}
