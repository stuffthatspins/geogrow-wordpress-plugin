<?php
if (!defined('ABSPATH') || !is_admin()) {
    exit; // Exit if accessed directly or outside the admin panel
}

// Ensure navigation only appears on the plugin's main page
if (!isset($_GET['page']) || $_GET['page'] !== 'geogrow-ai') {
    return; // Stop execution if not in the plugin's admin page
}

// Get the current subpage and tab
$current_subpage = isset($_GET['subpage']) ? sanitize_text_field($_GET['subpage']) : 'setup';
$current_tab = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : '';

// Define main tabs
$main_tabs = [
    'setup' => '⚙️ Setup',
    'json-sync' => '🔄 JSON Sync',
    'json-pages-content' => '📄 JSON Pages/Content',
    'post-log' => '📝 Published Posts',
    'export' => '💧 Create JSON Datalake',
    'llms-text' => '👾 Create llms.txt',
    'info' => 'ℹ️ Info',
];

// Define chatbot sub-tabs
$chatbot_tabs = [
    'chatbot' => 'Chatbot',
    'training' => '📚 Train the Robots',
    'settings' => '🔧 Settings',
    'log' => '📜 Chat Logs',
];

?>
<div class="wrap">
    <nav class="nav-tab-wrapper" style="margin-bottom: 20px;">
        <?php foreach ($main_tabs as $slug => $label) : ?>
            <a href="<?php echo admin_url('admin.php?page=geogrow-ai&subpage=' . esc_attr($slug)); ?>"
               class="nav-tab <?php echo ($current_subpage === $slug) ? 'nav-tab-active' : ''; ?>">
                <?php echo esc_html($label); ?>
            </a>
        <?php endforeach; ?>
    </nav>
    
    <?php if ($current_subpage === 'chatbot') : ?>
        <nav class="nav-tab-wrapper" style="margin-bottom: 20px; margin-left: 0;">
            <?php foreach ($chatbot_tabs as $tab_slug => $tab_label) : ?>
                <a href="<?php echo admin_url('admin.php?page=geogrow-ai&subpage=chatbot&tab=' . esc_attr($tab_slug)); ?>"
                   class="nav-tab <?php echo ($current_tab === $tab_slug) ? 'nav-tab-active' : ''; ?>">
                    <?php echo esc_html($tab_label); ?>
                </a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
</div>

