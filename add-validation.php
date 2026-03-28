<?php
/**
 * Add/Edit Validation ID Page
 */

if (!defined('ABSPATH')) {
    exit;
}

// Handle form submission
if (isset($_POST['save_validation']) && wp_verify_nonce($_POST['_wpnonce'], 'add_validation')) {
    $product_id = intval($_POST['product_id']);
    $validation_id = sanitize_text_field($_POST['validation_id']);
    $autograph = sanitize_text_field($_POST['autograph']);
    $date = sanitize_text_field($_POST['date']);
    $event = sanitize_text_field($_POST['event']);
    
    if ($product_id && !empty($validation_id)) {
        // Save to product
        update_post_meta($product_id, '_custom_validation_id', $validation_id);
        update_post_meta($product_id, '_validation_autograph', $autograph);
        update_post_meta($product_id, '_validation_date', $date);
        update_post_meta($product_id, '_validation_event', $event);
        
        // Trigger sync to create validation post
        $plugin = Custom_Product_Validation::get_instance();
        $plugin->sync_validation_post($product_id);
        
        echo '<div class="notice notice-success is-dismissible cpv-notice-modern"><p><strong>Saved!</strong> Validation data saved successfully. <a href="' . admin_url('edit.php?post_type=product_validation') . '">View All Validations</a></p></div>';
    } else {
        echo '<div class="notice notice-error"><p><strong>Error:</strong> Please select a product and enter a validation ID.</p></div>';
    }
}

// Get all products
$products = get_posts(array(
    'post_type' => 'product',
    'posts_per_page' => -1,
    'post_status' => 'any',
    'orderby' => 'title',
    'order' => 'ASC',
));

// Get selected product data
$selected_product_id = isset($_GET['product_id']) ? intval($_GET['product_id']) : 0;
$current_validation_id = '';
$current_autograph = '';
$current_date = '';
$current_event = '';

if ($selected_product_id) {
    $current_validation_id = get_post_meta($selected_product_id, '_custom_validation_id', true);
    $current_autograph = get_post_meta($selected_product_id, '_validation_autograph', true);
    $current_date = get_post_meta($selected_product_id, '_validation_date', true);
    $current_event = get_post_meta($selected_product_id, '_validation_event', true);
}

?>
<div class="wrap">
    <h1><span class="dashicons dashicons-plus-alt" style="font-size: 28px; width: 28px; height: 28px;"></span> Add/Edit Validation ID</h1>
    <p>Add or edit validation data for any product. This saves directly to the database.</p>
    
    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-top: 20px;">
        
        <!-- Left Column: Form -->
        <div style="background: #fff; padding: 30px; border: 1px solid #ccc; border-radius: 8px;">
            <h2>Validation Data Form</h2>
            
            <form method="post" action="">
                <?php wp_nonce_field('add_validation'); ?>
                
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="product_id">Select Product <span style="color: red;">*</span></label>
                        </th>
                        <td>
                            <select name="product_id" id="product_id" class="regular-text" required onchange="window.location.href='<?php echo admin_url('admin.php?page=cpv-add-validation&product_id='); ?>' + this.value;">
                                <option value="">-- Select a Product --</option>
                                <?php foreach ($products as $product): ?>
                                    <option value="<?php echo $product->ID; ?>" <?php selected($selected_product_id, $product->ID); ?>>
                                        <?php echo esc_html($product->post_title); ?> (ID: <?php echo $product->ID; ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description">Choose the product to add validation data to.</p>
                        </td>
                    </tr>
                    
                    <?php if ($selected_product_id): ?>
                    
                    <tr>
                        <th scope="row">
                            <label for="validation_id">Product Validation ID <span style="color: red;">*</span></label>
                        </th>
                        <td>
                            <input type="text" 
                                   name="validation_id" 
                                   id="validation_id" 
                                   class="regular-text" 
                                   value="<?php echo esc_attr($current_validation_id); ?>" 
                                   placeholder="e.g., A12345"
                                   required
                                   style="font-family: monospace; font-weight: 600; font-size: 16px;">
                            <p class="description">The unique validation ID for customer verification.</p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="autograph">Autograph</label>
                        </th>
                        <td>
                            <input type="text" 
                                   name="autograph" 
                                   id="autograph" 
                                   class="regular-text" 
                                   value="<?php echo esc_attr($current_autograph); ?>" 
                                   placeholder="e.g., Tony Bennett">
                            <p class="description">Name of the person who autographed this item.</p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="date">Date</label>
                        </th>
                        <td>
                            <input type="text" 
                                   name="date" 
                                   id="date" 
                                   class="regular-text" 
                                   value="<?php echo esc_attr($current_date); ?>" 
                                   placeholder="e.g., 2024-01-20 or 1/20/2024">
                            <p class="description">Date of autograph or certification.</p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="event">Event</label>
                        </th>
                        <td>
                            <input type="text" 
                                   name="event" 
                                   id="event" 
                                   class="regular-text" 
                                   value="<?php echo esc_attr($current_event); ?>" 
                                   placeholder="e.g., Grammy Awards 2024">
                            <p class="description">Event name where the item was authenticated or signed.</p>
                        </td>
                    </tr>
                    
                    <?php endif; ?>
                </table>
                
                <?php if ($selected_product_id): ?>
                    <p class="submit">
                        <input type="submit" name="save_validation" class="button button-primary" value="Save Validation Data">
                        <a href="<?php echo admin_url('admin.php?page=cpv-add-validation'); ?>" class="button button-secondary">Clear Form</a>
                    </p>
                <?php else: ?>
                    <p style="padding: 20px; background: #fff3cd; border-left: 4px solid #ffc107;">
                        <strong>Please select a product above to continue.</strong>
                    </p>
                <?php endif; ?>
            </form>
        </div>
        
        <!-- Right Column: Current Data -->
        <div>
            <?php if ($selected_product_id): ?>
                <div style="background: #f0f6fc; padding: 20px; border: 1px solid #2271b1; border-radius: 8px; margin-bottom: 20px;">
                    <h3 style="margin-top: 0;"><span class="dashicons dashicons-products" style="font-size: 20px;"></span> Selected Product</h3>
                    <p><strong>Product:</strong> <?php echo get_the_title($selected_product_id); ?></p>
                    <p><strong>Product ID:</strong> <?php echo $selected_product_id; ?></p>
                    <p><strong>Status:</strong> <?php echo get_post_status($selected_product_id); ?></p>
                    <p>
                        <a href="<?php echo get_edit_post_link($selected_product_id); ?>" class="button button-secondary" target="_blank">Edit Product</a>
                        <a href="<?php echo get_permalink($selected_product_id); ?>" class="button button-secondary" target="_blank">View Product</a>
                    </p>
                </div>
                
                <div style="background: #fff; padding: 20px; border: 1px solid #ccc; border-radius: 8px;">
                    <h3 style="margin-top: 0;"><span class="dashicons dashicons-database" style="font-size: 20px;"></span> Current Saved Data</h3>
                    <table class="widefat">
                        <tr>
                            <th style="width: 150px;">Validation ID:</th>
                            <td><strong style="font-family: monospace; color: <?php echo $current_validation_id ? '#2271b1' : '#d63638'; ?>;">
                                <?php echo $current_validation_id ?: '(not set)'; ?>
                            </strong></td>
                        </tr>
                        <tr>
                            <th>Autograph:</th>
                            <td><?php echo $current_autograph ?: '(not set)'; ?></td>
                        </tr>
                        <tr>
                            <th>Date:</th>
                            <td><?php echo $current_date ?: '(not set)'; ?></td>
                        </tr>
                        <tr>
                            <th>Event:</th>
                            <td><?php echo $current_event ?: '(not set)'; ?></td>
                        </tr>
                    </table>
                </div>
            <?php else: ?>
                <div style="background: #fff3cd; padding: 30px; border: 1px solid #ffc107; border-radius: 8px; text-align: center;">
                    <h3><span class="dashicons dashicons-arrow-left-alt" style="font-size: 24px;"></span> Select a Product</h3>
                    <p>Choose a product from the dropdown to view and edit its validation data.</p>
                </div>
            <?php endif; ?>
            
            <div style="background: #d1ecf1; padding: 20px; border: 1px solid #0c5460; border-radius: 8px; margin-top: 20px;">
                <h3 style="margin-top: 0;"><span class="dashicons dashicons-lightbulb" style="font-size: 20px;"></span> Quick Tips</h3>
                <ul style="margin: 0; padding-left: 20px;">
                    <li>Validation ID is required</li>
                    <li>Autograph and Date are optional</li>
                    <li>Data saves directly to database</li>
                    <li>Changes appear in "All Validations" immediately</li>
                </ul>
            </div>
        </div>
    </div>
</div>

<style>
    .wrap {
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, sans-serif;
    }
    
    .wrap > h1 {
        background: linear-gradient(135deg, #FFD08E 0%, #FFC770 100%);
        color: #2c1810;
        padding: 20px 30px;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        gap: 12px;
        box-shadow: 0 4px 12px rgba(255, 208, 142, 0.3);
        animation: cpvFadeInDown 0.5s ease-out;
    }
    
    .wrap > p {
        color: #6c757d;
        margin: 15px 0 25px 0;
        animation: cpvFadeIn 0.6s ease-out;
    }
    
    .wrap > div > div:first-child {
        animation: cpvSlideUp 0.6s ease-out;
    }
    
    .wrap > div > div:last-child {
        animation: cpvSlideUp 0.7s ease-out;
    }
    
    .wrap > div > div {
        background: #fff;
        border-radius: 12px;
        box-shadow: 0 2px 12px rgba(0,0,0,0.08);
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        overflow: hidden;
        padding: 25px;
    }
    
    .wrap > div > div:hover {
        box-shadow: 0 8px 24px rgba(0,0,0,0.12);
        transform: translateY(-2px);
    }
    
    .wrap > div > div > h2 {
        background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
        color: #2c1810;
        margin: -25px -25px 25px -25px;
        padding: 20px 25px;
        border-bottom: 3px solid #FFD08E;
        font-size: 18px;
        font-weight: 600;
    }
    
    .wrap > div > div > form {
        padding: 0;
    }
    
    .form-table th {
        padding: 20px 15px 20px 0;
        vertical-align: middle;
        font-weight: 600;
        color: #2c1810;
    }
    
    .form-table td {
        padding: 15px;
    }
    
    .form-table input[type="text"],
    .form-table select {
        border: 2px solid #e9ecef;
        border-radius: 8px;
        padding: 12px 15px;
        transition: all 0.3s ease;
        background: #f8f9fa;
        font-size: 14px;
    }
    
    .form-table input[type="text"]:focus,
    .form-table select:focus {
        outline: none;
        border-color: #FFD08E;
        background: #fff;
        box-shadow: 0 0 0 4px rgba(255, 208, 142, 0.1);
    }
    
    .form-table .description {
        color: #6c757d;
        font-size: 13px;
        margin: 8px 0 0 0;
        display: flex;
        align-items: flex-start;
        gap: 6px;
    }
    
    .form-table span[style*="color: red"] {
        color: #dc3545 !important;
        font-weight: 600;
    }
    
    .submit .button-primary {
        background: linear-gradient(135deg, #FFD08E 0%, #FF9A3C 100%) !important;
        color: #2c1810 !important;
        border: none !important;
        padding: 8px 20px !important;
        border-radius: 8px !important;
        font-size: 13px !important;
        font-weight: 600 !important;
        cursor: pointer !important;
        transition: all 0.3s ease !important;
        box-shadow: 0 3px 10px rgba(255, 154, 60, 0.3) !important;
        text-shadow: none !important;
        height: auto !important;
    }
    
    .submit .button-primary:hover {
        transform: translateY(-2px) !important;
        box-shadow: 0 5px 16px rgba(255, 154, 60, 0.4) !important;
    }
    
    .submit .button-secondary {
        border: 2px solid #e9ecef !important;
        background: #fff !important;
        color: #495057 !important;
        padding: 6px 18px !important;
        border-radius: 8px !important;
        font-size: 13px !important;
        font-weight: 500 !important;
        transition: all 0.3s ease !important;
        height: auto !important;
    }
    
    .submit .button-secondary:hover {
        border-color: #FFD08E !important;
        background: #fff !important;
        color: #2c1810 !important;
        transform: translateY(-1px) !important;
    }
    
    .wrap > div > div[style*="background: #f0f6fc"],
    .wrap > div > div[style*="background: #fff"],
    .wrap > div > div[style*="background: #fff3cd"],
    .wrap > div > div[style*="background: #d1ecf1"] {
        border-radius: 12px;
        box-shadow: 0 2px 8px rgba(0,0,0,0.06);
        transition: all 0.3s ease;
    }
    
    .wrap > div > div[style*="background: #f0f6fc"]:hover,
    .wrap > div > div[style*="background: #fff"]:hover,
    .wrap > div > div[style*="background: #d1ecf1"]:hover {
        box-shadow: 0 4px 16px rgba(0,0,0,0.1);
    }
    
    .wrap > div > div > h3 {
        color: #2c1810;
        font-weight: 600;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    
    .wrap > div > div > p > strong {
        color: #2c1810;
        font-weight: 600;
    }
    
    .wrap > div > div > p > .button {
        margin: 5px 5px 5px 0;
        border-radius: 6px;
        transition: all 0.3s ease;
    }
    
    .wrap > div > div > p > .button:hover {
        transform: translateX(2px);
    }
    
    .wrap .widefat {
        border: none;
        border-radius: 8px;
        overflow: hidden;
        box-shadow: 0 1px 3px rgba(0,0,0,0.1);
    }
    
    .wrap .widefat th,
    .wrap .widefat td {
        padding: 15px;
        border-bottom: 1px solid #e9ecef;
    }
    
    .wrap .widefat th {
        background: #f8f9fa;
        font-weight: 600;
        color: #2c1810;
    }
    
    .wrap .widefat strong[style*="color: #2271b1"],
    .wrap .widefat strong[style*="color: #d63638"] {
        font-family: 'Courier New', monospace;
        padding: 4px 8px;
        border-radius: 4px;
        font-size: 13px;
    }
    
    .wrap .widefat strong[style*="color: #2271b1"] {
        background: rgba(255, 208, 142, 0.2);
        color: #FF9A3C !important;
    }
    
    .wrap .widefat strong[style*="color: #d63638"] {
        background: rgba(220, 53, 69, 0.1);
    }
    
    .wrap > div > div > ul {
        margin: 15px 0 0 0;
        padding-left: 20px;
    }
    
    .wrap > div > div > ul > li {
        margin: 8px 0;
        color: #495057;
        line-height: 1.6;
    }
    
    .cpv-notice-modern {
        animation: cpvFadeInDown 0.4s ease-out;
        border-left: 4px solid #FFD08E;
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
</style>
