<?php
require_once dirname(__FILE__) . '/../../../wp-load.php';

$assets_url = defined('CPV_PLUGIN_URL') ? CPV_PLUGIN_URL . 'assets/' : plugin_dir_url(__FILE__) . 'assets/';
$url = $assets_url . 'Icon2.png';

$upload_dir = wp_get_upload_dir();
$local_path = str_replace($upload_dir['baseurl'], $upload_dir['basedir'], $url);

$plugin_url = defined('CPV_PLUGIN_URL') ? CPV_PLUGIN_URL : plugin_dir_url(__FILE__);
$local_path2 = str_replace($plugin_url, CPV_PLUGIN_DIR, $url);

echo "URL: $url\n";
echo "Local Path 1 (Uploads): $local_path\n";
echo "Local Path 2 (Plugin): $local_path2\n";
echo "Exists 1: " . (file_exists($local_path) ? 'Yes' : 'No') . "\n";
echo "Exists 2: " . (file_exists($local_path2) ? 'Yes' : 'No') . "\n";

// Test remote fetch
$response = wp_remote_get($url, array('timeout' => 10));
if (!is_wp_error($response)) {
    echo "Remote fetch status: " . wp_remote_retrieve_response_code($response) . "\n";
} else {
    echo "Remote fetch error: " . $response->get_error_message() . "\n";
}
