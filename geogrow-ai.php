<?php
/**
 * Plugin Name: GEOGrow AI
 * Plugin URI: https://geogrow.ai
 * Description: Schema, posting, JSON Datalakes, llms.txt files, and a ChatGPT-powered chatbot. Create datalakes from your WordPress content, generate llms.txt files, and power chatbots with AI. Perfect for GEO (Generative Engine Optimization).
 * Version: 1.2.0
 * Author: GEOGrow
 * Author URI: https://geogrow.ai
 * License: GPL v2 or later
 * Text Domain: geogrow-ai
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly
}

// Include required files
require_once plugin_dir_path(__FILE__) . 'includes/settings.php';
require_once plugin_dir_path(__FILE__) . 'includes/log.php';
require_once plugin_dir_path(__FILE__) . 'includes/training.php';
require_once plugin_dir_path(__FILE__) . 'includes/export.php';
require_once plugin_dir_path(__FILE__) . 'includes/llms-text.php';
require_once plugin_dir_path(__FILE__) . 'includes/editor-meta-box.php';
// Admin-only file: it exits early when not in wp-admin.
if (is_admin()) {
	require_once plugin_dir_path(__FILE__) . 'includes/post-log.php';
}

class GEOGrow_AI_Chatbot {

	public function __construct() {
		add_action('admin_menu', array($this, 'add_chatbot_menu'));
		add_action('admin_init', array($this, 'register_settings'));
		add_action('rest_api_init', array($this, 'register_rest_routes'));
		add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
		register_activation_hook(__FILE__, array(__CLASS__, 'activate_plugin'));

		// Register AJAX handlers for logged-in and guest users
		add_action('wp_ajax_chatgpt_query', array($this, 'handle_chat_query_ajax'));
		add_action('wp_ajax_nopriv_chatgpt_query', array($this, 'handle_chat_query_ajax'));

		// Register AJAX handlers for feedback
		add_action('wp_ajax_chatgpt_feedback', array($this, 'handle_feedback_submission'));
		add_action('wp_ajax_nopriv_chatgpt_feedback', array($this, 'handle_feedback_submission'));

		// Register AJAX handler for saving schema
		add_action('wp_ajax_geogrow_save_schema', array($this, 'handle_save_schema'));
		add_action('wp_ajax_geogrow_get_post_id_from_url', array($this, 'handle_get_post_id_from_url'));
		add_action('wp_ajax_geogrow_save_rule', array($this, 'handle_save_rule'));
		add_action('wp_ajax_geogrow_delete_rule', array($this, 'handle_delete_rule'));
		add_action('wp_ajax_geogrow_generate_schema', array($this, 'handle_generate_schema'));
		add_action('wp_ajax_geogrow_generate_from_wp', array($this, 'handle_generate_from_wp'));
		add_action('wp_ajax_geogrow_resolve_schema', array($this, 'handle_resolve_schema'));
		add_action('wp_ajax_geogrow_find_new_pages', array($this, 'handle_find_new_pages'));
		add_action('wp_ajax_geogrow_bulk_action', array($this, 'handle_bulk_action'));
		add_action('wp_ajax_geogrow_update_page_type', array($this, 'handle_update_page_type'));
	}

	public static function activate_plugin() {
		$instance = new self();
		$instance->create_chat_log_table();
		$instance->create_remote_publish_log_table();
		
		// Also create training table
		global $wpdb;
		$training_table = $wpdb->prefix . 'geogrow_ai_training';
		$charset_collate = $wpdb->get_charset_collate();
		$sql = "CREATE TABLE IF NOT EXISTS $training_table (
			id BIGINT(20) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
			user_query TEXT NOT NULL,
			bot_response TEXT NOT NULL,
			feedback VARCHAR(20) NULL,
			timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP
		) $charset_collate;";
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta($sql);
		
		error_log("GEOGrow AI Plugin activated");
	}

	public function create_chat_log_table() {
		global $wpdb;
		$table_name = $wpdb->prefix . "geogrow_ai_chat_log";
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE IF NOT EXISTS `$table_name` (
			`id` BIGINT(20) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
			`user_id` BIGINT(20) UNSIGNED NULL,
			`user_query` TEXT NOT NULL,
			`bot_response` TEXT NOT NULL,
			`feedback` VARCHAR(20) NULL,
			`timestamp` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta($sql);
	}

	public function create_remote_publish_log_table() {
		global $wpdb;
		$table_name = $wpdb->prefix . 'geogrow_ai_remote_publish_log';
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE IF NOT EXISTS `$table_name` (
			`id` BIGINT(20) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
			`action` VARCHAR(50) NOT NULL,
			`external_id` VARCHAR(191) NULL,
			`post_id` BIGINT(20) UNSIGNED NULL,
			`post_type` VARCHAR(50) NULL,
			`status` VARCHAR(20) NULL,
			`success` TINYINT(1) NOT NULL DEFAULT 0,
			`message` TEXT NULL,
			`request_ip` VARCHAR(45) NULL,
			`user_agent` TEXT NULL,
			`request_json` LONGTEXT NULL,
			`response_json` LONGTEXT NULL,
			`created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta($sql);
	}

	public function add_chatbot_menu() {
		// Use seedling SVG as data URI - WordPress should handle this
		$seedling_svg = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20"><path d="M6 18h8v2H6v-2z" fill="#8b7355"/><path d="M5 16h10v2H5v-2z" fill="#a0826d"/><path d="M9.5 4v12h1V4h-1z" fill="#2d5016"/><path d="M7 6c-1 0-2 1-2 2s1 2 2 2c.5 0 1-.2 1.4-.6L9.5 8l-1.1-1.1C8 6.5 7.5 6 7 6z" fill="#4a7c2a"/><path d="M13 6c-1 0-2 1-2 2s1 2 2 2c.5 0 1-.2 1.4-.6L13.5 8l1.1-1.1C14.5 6.5 14 6 13 6z" fill="#4a7c2a"/><path d="M8.5 2c-.8 0-1.5.7-1.5 1.5s.7 1.5 1.5 1.5c.4 0 .8-.2 1.1-.4L10 4l-.4-.4C9.3 3.2 8.9 2 8.5 2z" fill="#5a9c3a"/><path d="M11.5 2c-.8 0-1.5.7-1.5 1.5s.7 1.5 1.5 1.5c.4 0 .8-.2 1.1-.4L13 4l.4-.4C13.2 3.2 12.8 2 11.5 2z" fill="#5a9c3a"/></svg>';
		$seedling_icon = 'data:image/svg+xml;base64,' . base64_encode($seedling_svg);
		
		add_menu_page(
			'GEOGrow AI',
			'GEOGrow AI',
			'manage_options',
			'geogrow-ai',
			array($this, 'main_plugin_page'),
			$seedling_icon,
			30
		);
		
		// Add CSS to style the icon
		add_action('admin_head', array($this, 'add_menu_icon_css'));
	}

	public function enqueue_admin_scripts($hook) {
		// Only load on our plugin pages
		if (strpos($hook, 'geogrow-ai') !== false) {
			wp_enqueue_script('jquery');
		}
	}
	
	public function add_menu_icon_css() {
		?>
		<style>
			#toplevel_page_geogrow-ai .wp-menu-image {
				background-image: url('data:image/svg+xml;base64,<?php echo base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20"><path d="M6 18h8v2H6v-2z" fill="#8b7355"/><path d="M5 16h10v2H5v-2z" fill="#a0826d"/><path d="M9.5 4v12h1V4h-1z" fill="#2d5016"/><path d="M7 6c-1 0-2 1-2 2s1 2 2 2c.5 0 1-.2 1.4-.6L9.5 8l-1.1-1.1C8 6.5 7.5 6 7 6z" fill="#4a7c2a"/><path d="M13 6c-1 0-2 1-2 2s1 2 2 2c.5 0 1-.2 1.4-.6L13.5 8l1.1-1.1C14.5 6.5 14 6 13 6z" fill="#4a7c2a"/><path d="M8.5 2c-.8 0-1.5.7-1.5 1.5s.7 1.5 1.5 1.5c.4 0 .8-.2 1.1-.4L10 4l-.4-.4C9.3 3.2 8.9 2 8.5 2z" fill="#5a9c3a"/><path d="M11.5 2c-.8 0-1.5.7-1.5 1.5s.7 1.5 1.5 1.5c.4 0 .8-.2 1.1-.4L13 4l.4-.4C13.2 3.2 12.8 2 11.5 2z" fill="#5a9c3a"/></svg>'); ?>');
				background-size: 20px 20px;
				background-repeat: no-repeat;
				background-position: center;
			}
			#toplevel_page_geogrow-ai .wp-menu-image img {
				display: none;
			}
		</style>
		<?php
	}

	// Main plugin page - dynamically loads content based on `subpage` parameter
	public function main_plugin_page() {
		echo '<div class="wrap">';
		echo '<h1>GEOGrow AI</h1>';

		// Display navigation
		include plugin_dir_path(__FILE__) . 'includes/navigation.php';

		// Get the requested subpage from navigation
		$current_subpage = isset($_GET['subpage']) ? sanitize_text_field($_GET['subpage']) : 'setup';
		$current_tab = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : '';

		// Load the correct page content based on subpage
		switch ($current_subpage) {
			case 'setup':
				$settings_instance = new GEOGrow_AI_Settings();
				$settings_instance->setup_page();
				break;

			case 'json-sync':
				$this->json_sync_page();
				break;

			case 'json-pages-content':
				$this->json_pages_content_page();
				break;

			case 'chatbot':
				// Handle chatbot sub-tabs
				switch ($current_tab) {
					case 'chatbot':
						echo '<p>Here\'s a sample chatbot powered by GEOGrow AI.</p>';
						echo '<p>Display chat with shortcode: [geogrow_ai_chatbot] or [geogrow_ai_chatbot training="true"]</p>';
						echo do_shortcode('[geogrow_ai_chatbot training="true"]');
						break;

					case 'training':
						$training_instance = new GEOGrow_AI_Training();
						$training_instance->display_training_page();
						break;

					case 'settings':
						$settings_instance = new GEOGrow_AI_Settings();
						$settings_instance->chatbot_settings_page();
						break;

					case 'log':
						$log_instance = new GEOGrow_AI_Chat_Log();
						$log_instance->display_chat_logs();
						break;

					default:
						echo '<p>Here\'s a sample chatbot powered by GEOGrow AI.</p>';
						echo '<p>Display chat with shortcode: [geogrow_ai_chatbot] or [geogrow_ai_chatbot training="true"]</p>';
						echo do_shortcode('[geogrow_ai_chatbot training="true"]');
						break;
				}
				break;

			case 'export':
				$export_instance = new GEOGrow_AI_JSON_Export();
				$export_instance->display_export_page();
				break;

			case 'llms-text':
				$llms_instance = new GEOGrow_AI_LLMS_Text_Export();
				$llms_instance->display_llms_text_page();
				break;

			case 'post-log':
				$post_log_instance = new GEOGrow_AI_Remote_Publish_Log_Admin();
				$post_log_instance->display_page();
				break;

			case 'info':
			default:
				include plugin_dir_path(__FILE__) . 'includes/info.php';
				break;
		}

		echo '</div>';
	}

	public function register_settings() {
		register_setting('geogrow_ai_options_group', 'geogrow_ai_api_key');
		register_setting('geogrow_ai_options_group', 'geogrow_ai_geogrow_api_key');
		register_setting('geogrow_ai_options_group', 'geogrow_ai_is_local');
		register_setting('geogrow_ai_options_group', 'geogrow_ai_bot_name');
		register_setting('geogrow_ai_options_group', 'geogrow_ai_bot_personality');
		register_setting('geogrow_ai_options_group', 'geogrow_ai_primary_color');
		register_setting('geogrow_ai_options_group', 'geogrow_ai_font_family');
		register_setting('geogrow_ai_options_group', 'geogrow_ai_training_data');
	}

	// Register REST API routes
	public function register_rest_routes() {
		register_rest_route('geogrow-ai/v1', '/query/', array(
			'methods'  => 'POST',
			'callback' => array($this, 'handle_chat_query_raw'),
			'permission_callback' => '__return_true',
		));

		register_rest_route('geogrow-ai/v1', '/feedback/', array(
			'methods'  => 'POST',
			'callback' => array($this, 'handle_chat_feedback'),
			'permission_callback' => '__return_true',
		));

		// Remote post publishing (server-to-server) authenticated via GEOGrow API Key.
		register_rest_route('geogrow-ai/v1', '/post', array(
			'methods'  => 'POST',
			'callback' => array($this, 'handle_remote_publish_post'),
			'permission_callback' => array($this, 'remote_publish_permission_check'),
		));
		register_rest_route('geogrow-ai/v1', '/post/', array(
			'methods'  => 'POST',
			'callback' => array($this, 'handle_remote_publish_post'),
			'permission_callback' => array($this, 'remote_publish_permission_check'),
		));

		// Fetch taxonomy terms for remote app dropdowns (categories/tags).
		register_rest_route('geogrow-ai/v1', '/terms', array(
			'methods'  => 'GET',
			'callback' => array($this, 'handle_remote_publish_terms'),
			'permission_callback' => array($this, 'remote_publish_permission_check'),
		));
		register_rest_route('geogrow-ai/v1', '/terms/', array(
			'methods'  => 'GET',
			'callback' => array($this, 'handle_remote_publish_terms'),
			'permission_callback' => array($this, 'remote_publish_permission_check'),
		));

		// Fetch authors for remote app dropdowns.
		register_rest_route('geogrow-ai/v1', '/authors', array(
			'methods'  => 'GET',
			'callback' => array($this, 'handle_remote_publish_authors'),
			'permission_callback' => array($this, 'remote_publish_permission_check'),
		));
		register_rest_route('geogrow-ai/v1', '/authors/', array(
			'methods'  => 'GET',
			'callback' => array($this, 'handle_remote_publish_authors'),
			'permission_callback' => array($this, 'remote_publish_permission_check'),
		));

		// Remote publishing logs (auditing/debugging).
		register_rest_route('geogrow-ai/v1', '/remote-publish/logs', array(
			'methods'  => 'GET',
			'callback' => array($this, 'handle_remote_publish_logs'),
			'permission_callback' => array($this, 'remote_publish_permission_check'),
		));
		register_rest_route('geogrow-ai/v1', '/remote-publish/logs/', array(
			'methods'  => 'GET',
			'callback' => array($this, 'handle_remote_publish_logs'),
			'permission_callback' => array($this, 'remote_publish_permission_check'),
		));
	}

	/**
	 * GET /wp-json/geogrow-ai/v1/terms?taxonomy=category&hide_empty=0
	 *
	 * Returns terms so the remote app can let users choose categories/tags.
	 */
	public function handle_remote_publish_terms(WP_REST_Request $request) {
		$taxonomy = sanitize_key($request->get_param('taxonomy') ?? 'category');

		$allowed_taxonomies = (array) apply_filters(
			'geogrow_ai_remote_publish_allowed_taxonomies',
			array('category', 'post_tag')
		);
		if (!in_array($taxonomy, $allowed_taxonomies, true)) {
			return new WP_Error('geogrow_ai_invalid_taxonomy', 'Invalid taxonomy.', array('status' => 400));
		}
		if (!taxonomy_exists($taxonomy)) {
			return new WP_Error('geogrow_ai_taxonomy_not_found', 'Taxonomy not found.', array('status' => 404));
		}

		$hide_empty = $request->get_param('hide_empty');
		$hide_empty = ($hide_empty === null) ? false : (bool) absint($hide_empty);

		$terms = get_terms(array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => $hide_empty,
			'orderby'    => 'name',
			'order'      => 'ASC',
			'number'     => 0,
		));
		if (is_wp_error($terms)) {
			return $terms;
		}

		$items = array();
		foreach ($terms as $t) {
			$items[] = array(
				'id'     => (int) $t->term_id,
				'name'   => (string) $t->name,
				'slug'   => (string) $t->slug,
				'parent' => (int) $t->parent,
				'count'  => (int) $t->count,
			);
		}

		$defaults = null;
		if ($taxonomy === 'category') {
			$default_category_ids = get_option('geogrow_ai_remote_publish_default_categories', array());
			if (!is_array($default_category_ids)) {
				$default_category_ids = array();
			}
			$defaults = array_values(array_filter(array_map('absint', $default_category_ids)));
		}

		return rest_ensure_response(array(
			'taxonomy' => $taxonomy,
			'defaults' => $defaults,
			'terms'    => $items,
		));
	}

	/**
	 * GET /wp-json/geogrow-ai/v1/authors
	 *
	 * Returns users that can author content so the remote app can offer an author dropdown.
	 */
	public function handle_remote_publish_authors(WP_REST_Request $request) {
		$max = (int) apply_filters('geogrow_ai_remote_publish_max_authors', 500);
		if ($max < 1) $max = 1;

		$users = get_users(array(
			'orderby' => 'display_name',
			'order'   => 'ASC',
			'number'  => $max,
		));

		$items = array();
		foreach ($users as $u) {
			if (!$u instanceof WP_User) continue;
			if (!user_can($u, 'edit_posts')) continue;

			$items[] = array(
				'id' => (int) $u->ID,
				'display_name' => (string) $u->display_name,
				'user_login' => (string) $u->user_login,
			);
		}

		$default_author_id = absint(get_option('geogrow_ai_remote_publish_default_author_id', 0));

		return rest_ensure_response(array(
			'default_author_id' => $default_author_id ?: null,
			'authors' => $items,
		));
	}

	private function remote_publish_redact_payload($payload) {
		if (!is_array($payload)) return $payload;

		// Avoid storing huge base64 blobs in logs.
		if (!empty($payload['images_base64']) && is_array($payload['images_base64'])) {
			$payload['images_base64'] = array_map(function($img) {
				if (!is_array($img)) return $img;
				if (isset($img['data'])) $img['data'] = '[redacted]';
				return $img;
			}, $payload['images_base64']);
		}

		return $payload;
	}

	private function remote_publish_log_event($action, $context = array()) {
		global $wpdb;
		$table = $wpdb->prefix . 'geogrow_ai_remote_publish_log';

		$max_json_chars = (int) apply_filters('geogrow_ai_remote_publish_log_max_json_chars', 20000);
		if ($max_json_chars < 1000) $max_json_chars = 1000;

		$request = $context['request'] ?? null;
		$request_ip = '';
		$user_agent = '';
		if ($request instanceof WP_REST_Request) {
			$user_agent = (string) $request->get_header('user-agent');
		}
		if (!empty($_SERVER['REMOTE_ADDR'])) {
			$request_ip = sanitize_text_field((string) $_SERVER['REMOTE_ADDR']);
		}

		$request_json = null;
		if (array_key_exists('request_data', $context)) {
			$redacted = $this->remote_publish_redact_payload($context['request_data']);
			$request_json = wp_json_encode($redacted, JSON_UNESCAPED_SLASHES);
			if (is_string($request_json) && strlen($request_json) > $max_json_chars) {
				$request_json = substr($request_json, 0, $max_json_chars) . '…';
			}
		}

		$response_json = null;
		if (array_key_exists('response_data', $context)) {
			$response_json = wp_json_encode($context['response_data'], JSON_UNESCAPED_SLASHES);
			if (is_string($response_json) && strlen($response_json) > $max_json_chars) {
				$response_json = substr($response_json, 0, $max_json_chars) . '…';
			}
		}

		$wpdb->insert(
			$table,
			array(
				'action' => sanitize_key((string) $action),
				'external_id' => isset($context['external_id']) ? sanitize_text_field((string) $context['external_id']) : null,
				'post_id' => isset($context['post_id']) ? (int) $context['post_id'] : null,
				'post_type' => isset($context['post_type']) ? sanitize_key((string) $context['post_type']) : null,
				'status' => isset($context['status']) ? sanitize_key((string) $context['status']) : null,
				'success' => !empty($context['success']) ? 1 : 0,
				'message' => isset($context['message']) ? wp_kses_post((string) $context['message']) : null,
				'request_ip' => $request_ip ?: null,
				'user_agent' => $user_agent ?: null,
				'request_json' => $request_json,
				'response_json' => $response_json,
				'created_at' => current_time('mysql'),
			),
			array('%s','%s','%d','%s','%s','%d','%s','%s','%s','%s','%s','%s')
		);
	}

	/**
	 * GET /wp-json/geogrow-ai/v1/remote-publish/logs?limit=50&external_id=abc-123
	 */
	public function handle_remote_publish_logs(WP_REST_Request $request) {
		global $wpdb;
		$table = $wpdb->prefix . 'geogrow_ai_remote_publish_log';

		$limit = absint($request->get_param('limit') ?? 50);
		if ($limit < 1) $limit = 1;
		if ($limit > 200) $limit = 200;

		$external_id = sanitize_text_field((string) ($request->get_param('external_id') ?? ''));
		$post_id = absint($request->get_param('post_id') ?? 0);
		$success = $request->get_param('success');
		$success = ($success === null) ? null : absint($success);

		$where = array();
		$args = array();

		if ($external_id !== '') {
			$where[] = 'external_id = %s';
			$args[] = $external_id;
		}
		if ($post_id) {
			$where[] = 'post_id = %d';
			$args[] = $post_id;
		}
		if ($success !== null) {
			$where[] = 'success = %d';
			$args[] = (int) $success;
		}

		$sql = "SELECT id, action, external_id, post_id, post_type, status, success, message, request_ip, created_at
		        FROM {$table}";
		if (!empty($where)) {
			$sql .= ' WHERE ' . implode(' AND ', $where);
		}
		$sql .= ' ORDER BY id DESC LIMIT %d';
		$args[] = $limit;

		$prepared = $wpdb->prepare($sql, $args);
		$rows = $wpdb->get_results($prepared, ARRAY_A);

		return rest_ensure_response(array(
			'count' => is_array($rows) ? count($rows) : 0,
			'logs'  => is_array($rows) ? $rows : array(),
		));
	}

	/**
	 * Auth for remote publishing.
	 *
	 * Accepts either:
	 * - X-API-Key: <key>
	 * - Authorization: Bearer <key>
	 *
	 * Compares against the saved option geogrow_ai_geogrow_api_key.
	 */
	public function remote_publish_permission_check(WP_REST_Request $request) {
		$stored_key = (string) get_option('geogrow_ai_geogrow_api_key', '');
		if ($stored_key === '') {
			return new WP_Error(
				'geogrow_ai_missing_api_key',
				'Remote publishing is not configured (missing GEOGrow API key).',
				array('status' => 500)
			);
		}

		$provided = (string) $request->get_header('x-api-key');
		if ($provided === '') {
			$auth = (string) $request->get_header('authorization');
			if (preg_match('/^\s*Bearer\s+(.+)\s*$/i', $auth, $m)) {
				$provided = trim($m[1]);
			}
		}

		if ($provided === '' || !hash_equals($stored_key, $provided)) {
			return new WP_Error('geogrow_ai_forbidden', 'Invalid API key.', array('status' => 401));
		}

		return true;
	}

	/**
	 * POST /wp-json/geogrow-ai/v1/post
	 *
	 * Upserts a post by stable external_id and can sideload images.
	 */
	public function handle_remote_publish_post(WP_REST_Request $request) {
		$data = $request->get_json_params();
		if (empty($data) || !is_array($data)) {
			$this->remote_publish_log_event('post_error', array(
				'request' => $request,
				'success' => false,
				'message' => 'Invalid JSON body.',
			));
			return new WP_Error('geogrow_ai_bad_json', 'Invalid JSON body.', array('status' => 400));
		}

		$external_id = sanitize_text_field($data['external_id'] ?? '');
		if ($external_id === '') {
			$this->remote_publish_log_event('post_error', array(
				'request' => $request,
				'request_data' => $data,
				'success' => false,
				'message' => 'external_id is required.',
			));
			return new WP_Error('geogrow_ai_missing_external_id', 'external_id is required.', array('status' => 400));
		}

		$post_type = sanitize_key($data['post_type'] ?? 'post');
		$public_post_types = get_post_types(array('public' => true), 'names');
		$allowed_post_types = (array) apply_filters('geogrow_ai_remote_publish_allowed_post_types', $public_post_types);
		if (!in_array($post_type, $allowed_post_types, true)) {
			$this->remote_publish_log_event('post_error', array(
				'request' => $request,
				'request_data' => $data,
				'external_id' => $external_id,
				'post_type' => $post_type,
				'success' => false,
				'message' => 'Invalid post_type.',
			));
			return new WP_Error('geogrow_ai_invalid_post_type', 'Invalid post_type.', array('status' => 400));
		}

		$status = sanitize_key($data['status'] ?? 'draft');
		$allowed_statuses = (array) apply_filters(
			'geogrow_ai_remote_publish_allowed_statuses',
			array('draft', 'publish', 'pending', 'private', 'future')
		);
		if (!in_array($status, $allowed_statuses, true)) {
			$this->remote_publish_log_event('post_error', array(
				'request' => $request,
				'request_data' => $data,
				'external_id' => $external_id,
				'post_type' => $post_type,
				'status' => $status,
				'success' => false,
				'message' => 'Invalid status.',
			));
			return new WP_Error('geogrow_ai_invalid_status', 'Invalid status.', array('status' => 400));
		}

		// Optional scheduling: publish_at (ISO-8601). If publish_at is in the future,
		// WordPress requires post_status=future to schedule.
		$publish_at = isset($data['publish_at']) ? (string) $data['publish_at'] : '';
		$schedule = null;
		if ($publish_at !== '') {
			if (!in_array($status, array('publish', 'future'), true)) {
				$this->remote_publish_log_event('post_error', array(
					'request' => $request,
					'request_data' => $data,
					'external_id' => $external_id,
					'post_type' => $post_type,
					'status' => $status,
					'success' => false,
					'message' => 'Scheduling requires status "publish" or "future".',
				));
				return new WP_Error(
					'geogrow_ai_invalid_status_for_scheduling',
					'Scheduling requires status "publish" or "future".',
					array('status' => 400)
				);
			}

			$schedule = $this->remote_publish_parse_publish_at($publish_at);
			if (is_wp_error($schedule)) {
				$this->remote_publish_log_event('post_error', array(
					'request' => $request,
					'request_data' => $data,
					'external_id' => $external_id,
					'post_type' => $post_type,
					'status' => $status,
					'success' => false,
					'message' => 'Invalid publish_at.',
				));
				return $schedule;
			}

			// If the scheduled time is in the future and caller asked for publish, schedule it.
			if ($schedule['timestamp_gmt'] > time() && $status === 'publish') {
				$status = 'future';
			}
		}

		$title = sanitize_text_field($data['title'] ?? '');
		$slug = sanitize_title($data['slug'] ?? '');
		$excerpt = wp_kses_post($data['excerpt'] ?? '');
		$content = wp_kses_post($data['content_html'] ?? '');

		$author_id = absint($data['author_id'] ?? 0);
		if ($author_id && !get_user_by('id', $author_id)) {
			$author_id = 0;
		}
		if (!$author_id) {
			$author_id = absint(get_option('geogrow_ai_remote_publish_default_author_id', 0));
			if ($author_id && !get_user_by('id', $author_id)) {
				$author_id = 0;
			}
		}
		if (!$author_id) {
			$author_id = get_current_user_id();
		}
		if (!$author_id && get_user_by('id', 1)) {
			$author_id = 1;
		}

		$meta_key_external_id = '_geogrow_ai_remote_external_id';

		$existing = get_posts(array(
			'post_type'   => $post_type,
			'meta_key'    => $meta_key_external_id,
			'meta_value'  => $external_id,
			'fields'      => 'ids',
			'numberposts' => 1,
		));

		$existing_post = null;
		if (!empty($existing)) {
			$existing_post = get_post((int) $existing[0]);
		}

		$postarr = array(
			'post_type'    => $post_type,
			'post_status'  => $status,
			'post_title'   => $title,
			'post_excerpt' => $excerpt,
			'post_content' => $content,
		);
		if (is_array($schedule)) {
			$postarr['post_date'] = $schedule['post_date'];
			$postarr['post_date_gmt'] = $schedule['post_date_gmt'];
		} else {
			// If a post was previously scheduled and we're updating it to a non-scheduled status,
			// reset dates to now so it doesn't remain "dated in the future".
			if ($existing_post && $existing_post->post_status === 'future' && $status !== 'future') {
				$postarr['post_date'] = current_time('mysql');
				$postarr['post_date_gmt'] = current_time('mysql', true);
			}
		}
		if ($slug !== '') {
			$postarr['post_name'] = $slug;
		}
		if ($author_id) {
			$postarr['post_author'] = $author_id;
		}

		$updated = false;
		if (!empty($existing)) {
			$postarr['ID'] = (int) $existing[0];
			$post_id = wp_update_post($postarr, true);
			$updated = true;
		} else {
			$post_id = wp_insert_post($postarr, true);
		}

		if (is_wp_error($post_id)) {
			$this->remote_publish_log_event('post_error', array(
				'request' => $request,
				'request_data' => $data,
				'external_id' => $external_id,
				'post_type' => $post_type,
				'status' => $status,
				'success' => false,
				'message' => $post_id->get_error_message(),
			));
			return $post_id;
		}

		update_post_meta($post_id, $meta_key_external_id, $external_id);
		$warnings = array();

		// Taxonomies
		$taxonomy_payload = !empty($data['taxonomy']) && is_array($data['taxonomy']) ? $data['taxonomy'] : array();

		// Back-compat + simpler client payload: category_ids -> taxonomy.category
		$category_ids_provided = array_key_exists('category_ids', $data);
		if ($category_ids_provided) {
			$raw = $data['category_ids'];
			$ids = array();
			if (is_array($raw)) {
				$ids = array_values(array_filter(array_map('absint', $raw)));
			}
			// Even an empty array counts as "specified" (it should prevent default categories).
			$taxonomy_payload['category'] = $ids;
		}

		if (!empty($taxonomy_payload)) {
			foreach ($taxonomy_payload as $tax => $terms) {
				$tax = sanitize_key($tax);
				if (!taxonomy_exists($tax)) {
					continue;
				}
				$safe_terms = array();
				foreach ((array) $terms as $t) {
					if (is_numeric($t)) {
						$safe_terms[] = (int) $t;
					} else {
						$safe_terms[] = sanitize_text_field((string) $t);
					}
				}
				wp_set_object_terms($post_id, $safe_terms, $tax, false);
			}
		}

		// Default categories (if app did not send taxonomy.category)
		$default_category_ids = get_option('geogrow_ai_remote_publish_default_categories', array());
		if (!is_array($default_category_ids)) {
			$default_category_ids = array();
		}
		$default_category_ids = array_values(array_filter(array_map('absint', $default_category_ids)));

		$category_specified = array_key_exists('category', $taxonomy_payload);
		if (!$category_specified && !empty($default_category_ids) && taxonomy_exists('category')) {
			wp_set_object_terms($post_id, $default_category_ids, 'category', false);
		}

		// Meta (restricted by allowlist/prefixes)
		$meta_payload = (!empty($data['meta']) && is_array($data['meta'])) ? $data['meta'] : array();
		$seo_meta = $this->remote_publish_seo_meta_from_payload($data, $warnings);
		if (!empty($seo_meta)) {
			$meta_payload = array_merge($meta_payload, $seo_meta);
		}
		if (!empty($meta_payload)) {
			$this->remote_publish_update_meta($post_id, $meta_payload);
		}

		// featured_image_url -> images[] (featured)
		if (!empty($data['featured_image_url']) && is_string($data['featured_image_url'])) {
			$featured_url = esc_url_raw($data['featured_image_url']);
			if ($featured_url !== '') {
				$images = (!empty($data['images']) && is_array($data['images'])) ? $data['images'] : array();
				$images_b64 = (!empty($data['images_base64']) && is_array($data['images_base64'])) ? $data['images_base64'] : array();
				$already_has_featured = false;
				foreach (array_merge($images, $images_b64) as $img) {
					if (is_array($img) && !empty($img['featured'])) {
						$already_has_featured = true;
						break;
					}
				}
				if (!$already_has_featured) {
					$images[] = array(
						'remote_id' => 'featured',
						'url'       => $featured_url,
						'alt'       => $title ?: '',
						'featured'  => true,
					);
					$data['images'] = $images;
				}
			}
		}

		// Images (URL + optional base64)
		$media_map = array(); // remote_id => attach_id
		$media = array();

		$handled = $this->remote_publish_handle_images($post_id, $data, $warnings);
		$media_map = $handled['media_map'];
		$media = $handled['media'];

		// Replace placeholders in content with actual URLs
		if (!empty($media_map) && is_string($content) && $content !== '') {
			$new_content = $content;
			foreach ($media_map as $remote_id => $attach_id) {
				$src = wp_get_attachment_url($attach_id);
				if (!$src) {
					continue;
				}
				$alt = get_post_meta($attach_id, '_wp_attachment_image_alt', true);
				$pattern = '/<img[^>]*data-remote-id=["\']' . preg_quote($remote_id, '/') . '["\'][^>]*>/i';
				$replacement = '<img src="' . esc_url($src) . '" alt="' . esc_attr((string) $alt) . '" />';
				$new_content = preg_replace($pattern, $replacement, $new_content);
			}

			if ($new_content !== $content) {
				wp_update_post(array('ID' => $post_id, 'post_content' => $new_content));
			}
		}

		$response = array(
			'success'  => true,
			'external_id' => $external_id,
			'post_id'  => (int) $post_id,
			'post_url' => get_permalink($post_id),
			'updated'  => (bool) $updated,
			'post_type' => $post_type,
			'status' => get_post_status($post_id),
			'scheduled' => (bool) ($status === 'future'),
			'publish_at' => is_array($schedule) ? $schedule['iso8601_gmt'] : null,
			'media'    => $media,
			'warnings' => $warnings,
		);

		$this->remote_publish_log_event('post_upsert', array(
			'request' => $request,
			'request_data' => $data,
			'response_data' => $response,
			'external_id' => $external_id,
			'post_id' => (int) $post_id,
			'post_type' => $post_type,
			'status' => (string) get_post_status($post_id),
			'success' => true,
			'message' => $updated ? 'updated' : 'created',
		));

		return rest_ensure_response($response);
	}

	/**
	 * Parse publish_at datetime into post_date + post_date_gmt.
	 *
	 * - Accepts ISO-8601 strings (e.g. 2026-02-01T10:00:00Z, 2026-02-01T10:00:00-05:00)
	 * - If no timezone info is provided, it is interpreted as the site's timezone.
	 */
	private function remote_publish_parse_publish_at($publish_at_raw) {
		$publish_at_raw = trim((string) $publish_at_raw);
		if ($publish_at_raw === '') {
			return new WP_Error('geogrow_ai_invalid_publish_at', 'publish_at is empty.', array('status' => 400));
		}

		$has_tz = (bool) preg_match('/(Z|[+\-]\d{2}:?\d{2})$/i', $publish_at_raw);

		try {
			$site_tz = wp_timezone(); // DateTimeZone
			$dt = $has_tz
				? new DateTimeImmutable($publish_at_raw)
				: new DateTimeImmutable($publish_at_raw, $site_tz);
		} catch (Exception $e) {
			return new WP_Error('geogrow_ai_invalid_publish_at', 'Invalid publish_at datetime.', array('status' => 400));
		}

		$dt_site = $dt->setTimezone(wp_timezone());
		$dt_gmt = $dt->setTimezone(new DateTimeZone('UTC'));

		return array(
			'timestamp_gmt' => $dt_gmt->getTimestamp(),
			'post_date' => $dt_site->format('Y-m-d H:i:s'),
			'post_date_gmt' => $dt_gmt->format('Y-m-d H:i:s'),
			'iso8601_gmt' => $dt_gmt->format('c'),
		);
	}

	private function remote_publish_update_meta($post_id, array $meta) {
		$allowed_keys = (array) apply_filters('geogrow_ai_remote_publish_allowed_meta_keys', array());
		$allowed_prefixes = (array) apply_filters(
			'geogrow_ai_remote_publish_allowed_meta_prefixes',
			array('_yoast_wpseo_', 'rank_math_', '_seopress_', 'aioseo_', '_genesis_', 'geogrow_', 'geogrow_ai_')
		);

		foreach ($meta as $k => $v) {
			if (!is_string($k) || $k === '') {
				continue;
			}
			$key = sanitize_key($k);
			if ($key === '') {
				continue;
			}

			$allowed = in_array($key, $allowed_keys, true);
			if (!$allowed) {
				foreach ($allowed_prefixes as $prefix) {
					if ($prefix !== '' && strpos($key, $prefix) === 0) {
						$allowed = true;
						break;
					}
				}
			}
			if (!$allowed) {
				continue;
			}

			if ($v === null) {
				delete_post_meta($post_id, $key);
			} elseif (is_scalar($v)) {
				update_post_meta($post_id, $key, wp_kses_post((string) $v));
			} else {
				update_post_meta($post_id, $key, wp_json_encode($v));
			}
		}
	}

	/**
	 * Map top-level SEO fields (seo_title/seo_description/focus_keyword) to post meta keys
	 * for the selected SEO plugin.
	 *
	 * Plugin selection precedence:
	 * - request payload: seo_plugin (optional)
	 * - WP option: geogrow_ai_remote_publish_seo_plugin (default: yoast)
	 */
	private function remote_publish_seo_meta_from_payload(array $data, array &$warnings) {
		$has_title = array_key_exists('seo_title', $data);
		$has_desc  = array_key_exists('seo_description', $data);
		$has_focus = array_key_exists('focus_keyword', $data);

		// Nothing to do.
		if (!$has_title && !$has_desc && !$has_focus) {
			return array();
		}

		$title = $has_title ? $data['seo_title'] : null;
		$desc  = $has_desc ? $data['seo_description'] : null;
		$focus = $has_focus ? $data['focus_keyword'] : null;

		// Normalize scalars to strings (preserve null for deletion).
		$title = ($title === null) ? null : trim((string) $title);
		$desc  = ($desc === null) ? null : trim((string) $desc);
		$focus = ($focus === null) ? null : trim((string) $focus);

		$plugin = sanitize_key((string) ($data['seo_plugin'] ?? get_option('geogrow_ai_remote_publish_seo_plugin', 'yoast')));
		$allowed = array('rank_math', 'yoast', 'aioseo', 'seopress', 'seo_framework');
		if (!in_array($plugin, $allowed, true)) {
			$plugin = 'yoast';
		}

		$meta = array();
		switch ($plugin) {
			case 'rank_math':
				if ($has_title) $meta['rank_math_title'] = ($title === '' ? null : $title);
				if ($has_desc)  $meta['rank_math_description'] = ($desc === '' ? null : $desc);
				if ($has_focus) $meta['rank_math_focus_keyword'] = ($focus === '' ? null : $focus);
				break;

			case 'seopress':
				if ($has_title) $meta['_seopress_titles_title'] = ($title === '' ? null : $title);
				if ($has_desc)  $meta['_seopress_titles_desc'] = ($desc === '' ? null : $desc);
				if ($has_focus) $meta['_seopress_analysis_target_kw'] = ($focus === '' ? null : $focus);
				break;

			case 'seo_framework':
				// The SEO Framework stores title/description in Genesis-compatible keys.
				if ($has_title) $meta['_genesis_title'] = ($title === '' ? null : $title);
				if ($has_desc)  $meta['_genesis_description'] = ($desc === '' ? null : $desc);
				if ($has_focus && $focus !== null && $focus !== '') {
					$warnings[] = 'focus_keyword was provided but is not supported for The SEO Framework mapping; ignored.';
				}
				break;

			case 'aioseo':
				// AIOSEO title/description can be stored as post meta; focus keyword is not mapped here.
				if ($has_title) $meta['aioseo_title'] = ($title === '' ? null : $title);
				if ($has_desc)  $meta['aioseo_description'] = ($desc === '' ? null : $desc);
				if ($has_focus && $focus !== null && $focus !== '') {
					$warnings[] = 'focus_keyword was provided but is not mapped for AIOSEO; ignored.';
				}
				break;

			case 'yoast':
			default:
				if ($has_title) $meta['_yoast_wpseo_title'] = ($title === '' ? null : $title);
				if ($has_desc)  $meta['_yoast_wpseo_metadesc'] = ($desc === '' ? null : $desc);
				if ($has_focus) $meta['_yoast_wpseo_focuskw'] = ($focus === '' ? null : $focus);
				break;
		}

		return $meta;
	}

	private function remote_publish_handle_images($post_id, array $data, array &$warnings) {
		$media_map = array();
		$media = array();

		$max_images = (int) apply_filters('geogrow_ai_remote_publish_max_images', 20);
		$allowed_mimes = (array) apply_filters(
			'geogrow_ai_remote_publish_allowed_mimes',
			array('image/jpeg', 'image/png', 'image/gif', 'image/webp')
		);

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$images = !empty($data['images']) && is_array($data['images']) ? $data['images'] : array();
		$images_b64 = !empty($data['images_base64']) && is_array($data['images_base64']) ? $data['images_base64'] : array();

		$count = 0;

		foreach ($images as $img) {
			if ($count >= $max_images) {
				$warnings[] = 'Max image count reached; remaining images skipped.';
				break;
			}
			if (!is_array($img)) {
				continue;
			}

			$url = esc_url_raw($img['url'] ?? '');
			if ($url === '') {
				continue;
			}

			$remote_id = sanitize_text_field($img['remote_id'] ?? '');
			$alt = sanitize_text_field($img['alt'] ?? '');
			$caption = wp_kses_post($img['caption'] ?? '');
			$filename = sanitize_file_name($img['filename'] ?? basename((string) wp_parse_url($url, PHP_URL_PATH)));
			$featured = !empty($img['featured']);

			$attach_id = $this->remote_publish_get_existing_attachment($post_id, $remote_id);
			if (!$attach_id) {
				$attach_id = $this->remote_publish_sideload_url_image($post_id, $url, $filename, $allowed_mimes, $warnings);
			}

			if ($attach_id) {
				if ($alt !== '') {
					update_post_meta($attach_id, '_wp_attachment_image_alt', $alt);
				}
				if ($caption !== '') {
					wp_update_post(array('ID' => $attach_id, 'post_excerpt' => $caption));
				}
				if ($remote_id !== '') {
					update_post_meta($attach_id, '_geogrow_ai_remote_id', $remote_id);
					$media_map[$remote_id] = $attach_id;
				}
				if ($featured) {
					set_post_thumbnail($post_id, $attach_id);
				}

				$media[] = array(
					'remote_id'      => $remote_id,
					'attachment_id'  => (int) $attach_id,
					'url'            => wp_get_attachment_url($attach_id),
					'featured'       => (bool) $featured,
				);
				$count++;
			}
		}

		foreach ($images_b64 as $img) {
			if ($count >= $max_images) {
				$warnings[] = 'Max image count reached; remaining images skipped.';
				break;
			}
			if (!is_array($img)) {
				continue;
			}

			$remote_id = sanitize_text_field($img['remote_id'] ?? '');
			$alt = sanitize_text_field($img['alt'] ?? '');
			$caption = wp_kses_post($img['caption'] ?? '');
			$mime = sanitize_text_field($img['mime'] ?? '');
			$featured = !empty($img['featured']);

			if ($mime === '' || !in_array($mime, $allowed_mimes, true)) {
				$warnings[] = 'Skipped base64 image: unsupported mime type.';
				continue;
			}

			$attach_id = $this->remote_publish_get_existing_attachment($post_id, $remote_id);
			if (!$attach_id) {
				$attach_id = $this->remote_publish_sideload_base64_image($post_id, $img, $allowed_mimes, $warnings);
			}

			if ($attach_id) {
				if ($alt !== '') {
					update_post_meta($attach_id, '_wp_attachment_image_alt', $alt);
				}
				if ($caption !== '') {
					wp_update_post(array('ID' => $attach_id, 'post_excerpt' => $caption));
				}
				if ($remote_id !== '') {
					update_post_meta($attach_id, '_geogrow_ai_remote_id', $remote_id);
					$media_map[$remote_id] = $attach_id;
				}
				if ($featured) {
					set_post_thumbnail($post_id, $attach_id);
				}

				$media[] = array(
					'remote_id'      => $remote_id,
					'attachment_id'  => (int) $attach_id,
					'url'            => wp_get_attachment_url($attach_id),
					'featured'       => (bool) $featured,
				);
				$count++;
			}
		}

		return array(
			'media_map' => $media_map,
			'media'     => $media,
		);
	}

	private function remote_publish_get_existing_attachment($post_id, $remote_id) {
		$remote_id = (string) $remote_id;
		if ($remote_id === '') {
			return 0;
		}

		$existing = get_posts(array(
			'post_type'   => 'attachment',
			'post_parent' => (int) $post_id,
			'meta_key'    => '_geogrow_ai_remote_id',
			'meta_value'  => $remote_id,
			'fields'      => 'ids',
			'numberposts' => 1,
		));

		return !empty($existing) ? (int) $existing[0] : 0;
	}

	private function remote_publish_sideload_url_image($post_id, $url, $filename, array $allowed_mimes, array &$warnings) {
		$max_bytes = (int) apply_filters('geogrow_ai_remote_publish_max_image_bytes', 10 * 1024 * 1024);

		$tmp = download_url($url, 30);
		if (is_wp_error($tmp)) {
			$warnings[] = 'Failed to download image: ' . $tmp->get_error_message();
			return 0;
		}

		$size = @filesize($tmp);
		if ($size && $size > $max_bytes) {
			@unlink($tmp);
			$warnings[] = 'Skipped image: file too large.';
			return 0;
		}

		$filename = $filename ?: 'remote-image';
		$typecheck = wp_check_filetype_and_ext($tmp, $filename);
		$mime = $typecheck['type'] ?? '';
		if ($mime === '' || !in_array($mime, $allowed_mimes, true)) {
			@unlink($tmp);
			$warnings[] = 'Skipped image: unsupported file type.';
			return 0;
		}

		$file = array(
			'name'     => $filename,
			'type'     => $mime,
			'tmp_name' => $tmp,
			'error'    => 0,
			'size'     => $size ?: 0,
		);

		$overrides = array(
			'test_form' => false,
		);

		$results = wp_handle_sideload($file, $overrides);
		@unlink($tmp);

		if (!empty($results['error']) || empty($results['file']) || empty($results['type'])) {
			$warnings[] = 'Failed to sideload image.';
			return 0;
		}

		$attachment = array(
			'post_mime_type' => $results['type'],
			'post_title'     => sanitize_text_field(pathinfo($filename, PATHINFO_FILENAME)),
			'post_content'   => '',
			'post_status'    => 'inherit',
		);

		$attach_id = wp_insert_attachment($attachment, $results['file'], $post_id);
		if (is_wp_error($attach_id)) {
			$warnings[] = 'Failed to create attachment.';
			return 0;
		}

		$attach_data = wp_generate_attachment_metadata($attach_id, $results['file']);
		wp_update_attachment_metadata($attach_id, $attach_data);

		return (int) $attach_id;
	}

	private function remote_publish_sideload_base64_image($post_id, array $img, array $allowed_mimes, array &$warnings) {
		$max_bytes = (int) apply_filters('geogrow_ai_remote_publish_max_image_bytes', 10 * 1024 * 1024);

		$mime = sanitize_text_field($img['mime'] ?? '');
		if ($mime === '' || !in_array($mime, $allowed_mimes, true)) {
			return 0;
		}

		$raw = (string) ($img['data'] ?? '');
		if ($raw === '') {
			return 0;
		}

		// Allow data URIs.
		if (preg_match('/^data:[^;]+;base64,(.+)$/', $raw, $m)) {
			$raw = $m[1];
		}

		$bytes = base64_decode($raw, true);
		if ($bytes === false) {
			$warnings[] = 'Skipped base64 image: invalid base64.';
			return 0;
		}
		if (strlen($bytes) > $max_bytes) {
			$warnings[] = 'Skipped base64 image: file too large.';
			return 0;
		}

		$ext = function_exists('wp_get_default_extension_for_mime_type') ? wp_get_default_extension_for_mime_type($mime) : '';
		$filename = sanitize_file_name($img['filename'] ?? ('remote-image' . ($ext ? '.' . $ext : '')));
		if ($filename === '') {
			$filename = 'remote-image' . ($ext ? '.' . $ext : '');
		}

		$tmp = wp_tempnam($filename);
		if (!$tmp) {
			$warnings[] = 'Failed to allocate temp file for base64 image.';
			return 0;
		}
		file_put_contents($tmp, $bytes);

		$typecheck = wp_check_filetype_and_ext($tmp, $filename);
		$detected = $typecheck['type'] ?? '';
		if ($detected === '' || !in_array($detected, $allowed_mimes, true)) {
			@unlink($tmp);
			$warnings[] = 'Skipped base64 image: unsupported file type.';
			return 0;
		}

		$file = array(
			'name'     => $filename,
			'type'     => $detected,
			'tmp_name' => $tmp,
			'error'    => 0,
			'size'     => strlen($bytes),
		);

		$overrides = array(
			'test_form' => false,
		);

		$results = wp_handle_sideload($file, $overrides);
		@unlink($tmp);

		if (!empty($results['error']) || empty($results['file']) || empty($results['type'])) {
			$warnings[] = 'Failed to sideload base64 image.';
			return 0;
		}

		$attachment = array(
			'post_mime_type' => $results['type'],
			'post_title'     => sanitize_text_field(pathinfo($filename, PATHINFO_FILENAME)),
			'post_content'   => '',
			'post_status'    => 'inherit',
		);

		$attach_id = wp_insert_attachment($attachment, $results['file'], $post_id);
		if (is_wp_error($attach_id)) {
			$warnings[] = 'Failed to create attachment for base64 image.';
			return 0;
		}

		$attach_data = wp_generate_attachment_metadata($attach_id, $results['file']);
		wp_update_attachment_metadata($attach_id, $attach_data);

		return (int) $attach_id;
	}

	public function handle_feedback_submission() {
		global $wpdb;

		// Ensure request is coming from AJAX
		if (!isset($_POST['query']) || !isset($_POST['response']) || !isset($_POST['feedback'])) {
			wp_send_json_error(['message' => '❌ ERROR: Missing required fields.']);
			wp_die();
		}

		// Sanitize input values
		$user_query = sanitize_text_field($_POST['query']);
		$bot_response = sanitize_textarea_field($_POST['response']);
		$feedback = sanitize_text_field($_POST['feedback']);

		// Ensure required data is not empty
		if (empty($user_query) || empty($bot_response) || empty($feedback)) {
			wp_send_json_error(['message' => '❌ ERROR: All fields are required.']);
			wp_die();
		}

		// Insert feedback into the database
		$table_name = $wpdb->prefix . "geogrow_ai_chat_log";

		$result = $wpdb->insert(
			$table_name,
			array(
				'user_id'      => get_current_user_id(),
				'user_query'   => $user_query,
				'bot_response' => $bot_response,
				'feedback'     => $feedback,
				'timestamp'    => current_time('mysql'),
			),
			array('%d', '%s', '%s', '%s', '%s')
		);

		// Handle potential errors
		if ($result === false) {
			error_log("❌ ERROR: Feedback submission failed - " . $wpdb->last_error);
			wp_send_json_error(['message' => '❌ ERROR: Failed to save feedback.']);
		} else {
			error_log("✅ Feedback saved successfully.");
			wp_send_json_success(['message' => '✅ Feedback submitted successfully.']);
		}

		wp_die();
	}

	public function handle_chat_query(WP_REST_Request $request) {
		$user_query = strtolower(sanitize_text_field($request->get_param('query')));
		$response = $this->handle_chat_query_raw($user_query);

		// Ensure REST API response is correctly structured
		return rest_ensure_response(['data' => $response]);
	}

	public function handle_chat_query_ajax() {
		if (!isset($_POST['query'])) {
			wp_send_json_error(['response' => '❌ ERROR: No query received.']);
			wp_die();
		}

		$user_query = sanitize_text_field($_POST['query']);
		$response_data = $this->handle_chat_query_raw($user_query);

		if (!isset($response_data['response']) || empty($response_data['response'])) {
			wp_send_json_error(['response' => '❌ ERROR: Invalid chatbot response.']);
			wp_die();
		}

		// Debugging: Log Response Data
		error_log("🔵 Sending AJAX Response: " . json_encode($response_data));

		// Ensure only the response text is sent
		wp_send_json_success($response_data['response']); 
		wp_die();
	}

	public function handle_chat_query_raw($user_query) {
		global $wpdb;
		error_log("🔵 Chat query received: " . $user_query);

		$response_text = ""; // Initialize response to avoid undefined variable error

		// Step 1: Check training data and prioritize responses with positive feedback
		$training_table = $wpdb->prefix . "geogrow_ai_training";
		$trained_response = $wpdb->get_row(
			$wpdb->prepare("SELECT bot_response FROM {$training_table} 
			WHERE user_query LIKE %s AND feedback = 'positive' ORDER BY timestamp DESC LIMIT 1", "%$user_query%")
		);

		if ($trained_response) {
			error_log("✅ Returning trained response with positive feedback.");
			$response_text = wpautop($this->make_links_clickable($trained_response->bot_response));
			$this->save_chat_log($user_query, $response_text);
			return ['response' => $response_text];
		}

		// Step 2: Load JSONL Data lake (if exists)
		$jsonl_file = ABSPATH . 'wp-content/uploads/datalake.jsonl';
		if (file_exists($jsonl_file)) {
			$jsonl_content = file($jsonl_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
			if ($jsonl_content) {
				error_log("✅ JSONL Data lake loaded successfully");

				// Step 3: Perform Fuzzy Search using both `similar_text()` and `levenshtein()`
				$best_match = null;
				$best_similarity = 0;
				$best_levenshtein = PHP_INT_MAX; // Lower is better
				$similarity_threshold = 50; // Adjust similarity threshold (0-100)
				$levenshtein_threshold = 20; // Adjust max edit distance allowed

				foreach ($jsonl_content as $line) {
					$entry = json_decode($line, true);
					if (!$entry || !isset($entry['messages']) || !is_array($entry['messages'])) continue;

					// Extract user messages from JSONL
					$user_message = array_values(array_filter($entry['messages'], fn($msg) => $msg['role'] === 'user'));
					$assistant_message = array_values(array_filter($entry['messages'], fn($msg) => $msg['role'] === 'assistant'));

					if (!empty($user_message) && !empty($assistant_message)) {
						$stored_query = strtolower($user_message[0]['content']);
						$user_query_lower = strtolower($user_query);

						// Calculate similarity scores
						similar_text($user_query_lower, $stored_query, $similarity);
						$levenshtein_distance = levenshtein($user_query_lower, $stored_query);

						// Check if the match is good enough
						if (
							($similarity > $best_similarity && $similarity >= $similarity_threshold) ||
							($levenshtein_distance < $best_levenshtein && $levenshtein_distance <= $levenshtein_threshold)
						) {
							$best_similarity = $similarity;
							$best_levenshtein = $levenshtein_distance;
							$best_match = $assistant_message[0]['content'];
						}
					}
				}

				// Step 4: Use the best match if found
				if ($best_match) {
					error_log("✅ Found best fuzzy match with similarity: $best_similarity and Levenshtein distance: $best_levenshtein -- $best_match");
					$response_text = $this->make_links_clickable($best_match);
					$this->save_chat_log($user_query, $response_text);
					return ['response' => wp_kses_post($response_text)];
				}
			}
		}

		// Fallback to ChatGPT API for general AI knowledge
		error_log("⚠️ No close match found. Fetching response from OpenAI API...");
		$response_text = $this->fetch_openai_response($user_query);

		// Save chat log and return response
		$this->save_chat_log($user_query, $response_text);
		return ['response' => wp_kses_post($response_text)];
	}

	// Get GEOGrow API base URL
	private function get_geogrow_api_base() {
		$is_local = get_option('geogrow_ai_is_local', '0') === '1';
		
		if ($is_local) {
			return 'http://localhost:3000/api/v1';
		}
		
		return 'https://api.geogrow.ai/api/v1';
	}

	// JSON Sync page
	public function json_sync_page() {
		$sync_message = '';
		$sync_type = '';
		$synced_data = null;
		$schema_rules = get_option('geogrow_ai_schema_rules', []);

		// Handle manual sync
		if (isset($_POST['geogrow_sync_json']) && check_admin_referer('geogrow_sync_json')) {
			$result = $this->sync_json_from_api();
			$sync_message = $result['message'];
			$sync_type = $result['ok'] ? 'success' : 'error';
			if ($result['ok'] && isset($result['data'])) {
				$synced_data = $result['data'];
			}
		}
		
		// Handle reset/empty JSON data
		if (isset($_POST['geogrow_reset_json']) && check_admin_referer('geogrow_reset_json')) {
			// Clear all cached JSON data (but preserve brand_id and API key)
			delete_option('geogrow_ai_core_pages_cache');
			delete_option('geogrow_ai_global_schema_cache');
			delete_option('geogrow_ai_products_services_cache');
			delete_option('geogrow_ai_last_json_sync');
			delete_transient('geogrow_ai_available_pages_cache');
			
			// Note: We intentionally preserve geogrow_ai_current_brand_id and geogrow_ai_geogrow_api_key
			// so that "Update All" can still work after reset
			
			$sync_message = 'All JSON data has been cleared. You can now use "Update All" to fetch fresh data from the API.';
			$sync_type = 'success';
		}
		
		// Handle Find New - scan WordPress for new pages/posts
		if (isset($_POST['geogrow_find_new']) && check_admin_referer('geogrow_find_new')) {
			$result = $this->find_new_pages();
			$sync_message = $result['message'];
			$sync_type = $result['ok'] ? 'success' : 'error';
		}

		// Get cached data (refresh after sync to show updated timestamp)
		$cached_global = get_option('geogrow_ai_global_schema_cache', []);
		$cached_core_pages = get_option('geogrow_ai_core_pages_cache', []);
		$cached_products_services = get_option('geogrow_ai_products_services_cache', []);
		$last_sync = get_option('geogrow_ai_last_json_sync', null);
		$current_brand_id = get_option('geogrow_ai_current_brand_id', '');
		
		// Get cached available pages - NEVER fetch on page load, only use cache
		// Fetching only happens when user clicks "Update All" (handled by sync_json_from_api())
		$available_pages_cache = get_transient('geogrow_ai_available_pages_cache');
		$available_pages = $available_pages_cache ? $available_pages_cache : [];
		$api_errors = [];
		
		// If we just synced, use the synced data for available pages
		if ($synced_data && isset($synced_data['core_pages'])) {
			$available_pages = $synced_data['core_pages'];
		}

		?>
		<div class="wrap">
			<h1>JSON Sync</h1>
			
			<?php if ($sync_message): ?>
				<div class="notice notice-<?php echo esc_attr($sync_type); ?> is-dismissible">
					<p><strong><?php echo esc_html($sync_message); ?></strong></p>
				</div>
			<?php endif; ?>

			<?php if (!empty($api_errors)): ?>
				<div class="notice notice-warning is-dismissible">
					<p><strong>API Errors:</strong></p>
					<ul>
						<?php foreach ($api_errors as $error): ?>
							<li><?php echo esc_html($error); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>

			<p>Fetch and sync JSON data from your GEOGrow API. This will retrieve brands, global schema, and core pages with their JSON-LD schemas.</p>

			<?php 
			$current_brand_id = get_option('geogrow_ai_current_brand_id', '');
			if ($current_brand_id): ?>
				<div style="background: #f0f6fc; border-left: 4px solid #2271b1; padding: 12px; margin-bottom: 20px;">
					<p style="margin: 0;"><strong>Current Brand ID:</strong> <code><?php echo esc_html($current_brand_id); ?></code></p>
					<p style="margin: 5px 0 0 0; font-size: 13px; color: #646970;">Only pages for this brand will be fetched (identified from your API key).</p>
				</div>
			<?php endif; ?>

			<div style="margin-top: 20px; margin-bottom: 20px; display: flex; gap: 10px; align-items: center;">
				<form method="post" id="geogrow-sync-form" style="margin: 0;">
					<?php wp_nonce_field('geogrow_sync_json'); ?>
					<input type="hidden" name="geogrow_sync_json" value="1" />
					<button type="button" id="geogrow-update-all-btn" class="button button-primary">Update All</button>
				</form>
				<button type="button" id="geogrow-find-new-btn" class="button button-secondary">Find New</button>
				<button type="button" id="geogrow-reset-json-btn" class="button button-secondary" style="color: #d63638; border-color: #d63638;">Reset / Empty</button>
			</div>
			
			<!-- Confirmation Modal for Update All -->
			<div id="geogrow-update-all-modal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.7); z-index: 100003;">
				<div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); background: white; padding: 0; border-radius: 4px; max-width: 500px; width: 90%; box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);">
					<div style="padding: 20px; border-bottom: 1px solid #ddd;">
						<h2 style="margin: 0; color: #d63638;">⚠️ Warning: Update All Core Pages</h2>
					</div>
					<div style="padding: 20px;">
						<p style="margin: 0 0 15px 0; font-size: 14px; line-height: 1.6;">
							This action will <strong>update all core pages</strong> by syncing data from the GEOGrow API. This will:
						</p>
						<ul style="margin: 0 0 15px 0; padding-left: 20px; font-size: 14px; line-height: 1.8;">
							<li>Fetch the latest schema data from the API</li>
							<li>Update all core pages in your local cache</li>
							<li>Refresh global schema and brand information</li>
							<li>Update products/services data</li>
						</ul>
						<p style="margin: 0; font-size: 13px; color: #666;">
							<strong>Note:</strong> This may overwrite any local changes you've made to page schemas.
						</p>
					</div>
					<div style="padding: 15px 20px; border-top: 1px solid #ddd; text-align: right;">
						<button type="button" class="button" id="geogrow-update-all-cancel" style="margin-right: 10px;">Cancel</button>
						<button type="button" class="button button-primary" id="geogrow-update-all-proceed">Proceed with Update</button>
					</div>
				</div>
			</div>
			
			<!-- Confirmation Modal for Reset/Empty -->
			<div id="geogrow-reset-json-modal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.7); z-index: 100004;">
				<div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); background: white; padding: 0; border-radius: 4px; max-width: 500px; width: 90%; box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);">
					<div style="padding: 20px; border-bottom: 1px solid #ddd;">
						<h2 style="margin: 0; color: #d63638;">⚠️ Warning: Reset All JSON Data</h2>
					</div>
					<div style="padding: 20px;">
						<p style="margin: 0 0 15px 0; font-size: 14px; line-height: 1.6;">
							This action will <strong>permanently delete all cached JSON data</strong>. This includes:
						</p>
						<ul style="margin: 0 0 15px 0; padding-left: 20px; font-size: 14px; line-height: 1.8;">
							<li>All core pages schema data</li>
							<li>Global schema (brand schema)</li>
							<li>Products/services data</li>
							<li>Last sync timestamp</li>
							<li>Available pages cache</li>
						</ul>
						<p style="margin: 10px 0 0 0; font-size: 13px; color: #00a32a; background: #f0f6fc; padding: 10px; border-radius: 3px;">
							<strong>✓ Preserved:</strong> Your API key and Brand ID will be kept, so you can use "Update All" immediately after resetting.
						</p>
						<p style="margin: 10px 0 0 0; font-size: 13px; color: #666;">
							<strong>Note:</strong> This action cannot be undone. You will need to use "Update All" to fetch fresh data from the API after resetting.
						</p>
					</div>
					<div style="padding: 15px 20px; border-top: 1px solid #ddd; text-align: right;">
						<form method="post" id="geogrow-reset-form" style="margin: 0; display: inline;">
							<?php wp_nonce_field('geogrow_reset_json'); ?>
							<input type="hidden" name="geogrow_reset_json" value="1" />
							<button type="button" class="button" id="geogrow-reset-cancel" style="margin-right: 10px;">Cancel</button>
							<button type="submit" class="button button-primary" style="background: #d63638; border-color: #d63638;">Reset All Data</button>
						</form>
					</div>
				</div>
			</div>

			<?php if ($last_sync): ?>
				<div style="background: #f0f6fc; border-left: 4px solid #2271b1; padding: 12px; margin-bottom: 20px; border-radius: 3px;">
					<p style="margin: 0;"><strong>Last Sync:</strong> <?php echo esc_html(human_time_diff($last_sync, current_time('timestamp')) . ' ago'); ?></p>
					<p style="margin: 5px 0 0 0; font-size: 13px; color: #646970;">
						<?php echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $last_sync)); ?>
					</p>
				</div>
			<?php else: ?>
				<div style="background: #fcf0f1; border-left: 4px solid #d63638; padding: 12px; margin-bottom: 20px; border-radius: 3px;">
					<p style="margin: 0;"><em>No data synced yet. Click "Update All" to fetch data from the API.</em></p>
				</div>
			<?php endif; ?>

			<hr>

			<h2>Brand Schema (Global Schema)</h2>
				
				<?php if (!empty($current_brand_id) && isset($cached_global[$current_brand_id])): ?>
				<?php 
				$global_schema = $cached_global[$current_brand_id];
				$brand_name = '';
				if (isset($cached_core_pages[$current_brand_id])) {
					$brand_name = $cached_core_pages[$current_brand_id]['brand_name'] ?? 'Brand';
				}
				?>
				<div style="background: #f0f6fc; border-left: 4px solid #2271b1; padding: 15px; margin-bottom: 20px; border-radius: 3px;">
					<div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 10px;">
						<div style="flex: 1;">
							<h3 style="margin: 0 0 5px 0;"><?php echo esc_html($brand_name); ?> - Global Schema</h3>
							<p style="margin: 0; font-size: 13px; color: #646970;">This schema is injected on all pages. It typically includes Organization and WebSite schemas.</p>
						</div>
						<div style="display: flex; flex-direction: column; gap: 8px; min-width: 200px;">
							<div style="display: flex; gap: 4px; width: 100%;">
								<button type="button" class="button button-small resolve-schema-btn" 
									data-brand-id="<?php echo esc_attr($current_brand_id); ?>"
									data-page-url="<?php echo esc_url(home_url('/')); ?>"
									data-refresh="0"
									style="flex: 1; width: 50%;"
									title="Request schema from API (returns existing or generates if missing)">
									<span class="dashicons dashicons-download" style="font-size: 16px; width: 16px; height: 16px; line-height: 1; vertical-align: middle; margin-right: 4px;"></span>
									<span class="btn-text">Request</span>
									<span class="spinner" style="float: none; margin: 0 0 0 5px; visibility: hidden;"></span>
								</button>
								<button type="button" class="button button-small resolve-schema-btn" 
									data-brand-id="<?php echo esc_attr($current_brand_id); ?>"
									data-page-url="<?php echo esc_url(home_url('/')); ?>"
									data-refresh="1"
									style="flex: 1; width: 50%;"
									title="Refresh: regenerate schema from site content">
									<span class="dashicons dashicons-update" style="font-size: 16px; width: 16px; height: 16px; line-height: 1; vertical-align: middle; margin-right: 4px;"></span>
									<span class="btn-text">Refresh</span>
									<span class="spinner" style="float: none; margin: 0 0 0 5px; visibility: hidden;"></span>
								</button>
							</div>
							<a href="https://validator.schema.org/#url=<?php echo urlencode(home_url('/')); ?>" 
								target="_blank" 
								rel="noopener noreferrer"
								class="button button-small"
								title="Validate schema on Schema.org validator"
								style="display: inline-flex; justify-content: center; align-items: center;">
								<span class="dashicons dashicons-yes-alt" style="font-size: 16px; width: 16px; height: 16px; line-height: 1; vertical-align: middle; margin-right: 4px;"></span>
								Validate Schema
							</a>
							<?php if (!empty($global_schema)): ?>
								<button type="button" class="button button-small edit-global-schema-btn" 
									data-brand-id="<?php echo esc_attr($current_brand_id); ?>"
									data-brand-name="<?php echo esc_attr($brand_name); ?>"
									data-schema-json="<?php echo esc_attr(json_encode($global_schema)); ?>">
									<span class="dashicons dashicons-edit" style="font-size: 16px; width: 16px; height: 16px; line-height: 1; vertical-align: middle; margin-right: 4px;"></span>
									Edit Schema
								</button>
								<button type="button" class="button button-small view-json-btn" 
									data-schema-json="<?php echo esc_attr(json_encode($global_schema)); ?>"
									data-page-path="Global Schema">
									<span class="dashicons dashicons-media-code" style="font-size: 16px; width: 16px; height: 16px; line-height: 1; vertical-align: middle; margin-right: 4px;"></span>
									View JSON-LD
								</button>
							<?php else: ?>
								<button type="button" class="button button-small create-global-schema-btn" 
									data-brand-id="<?php echo esc_attr($current_brand_id); ?>"
									data-brand-name="<?php echo esc_attr($brand_name); ?>">
									Create Schema
								</button>
							<?php endif; ?>
						</div>
					</div>
					<div style="margin-top: 10px;">
						<details>
							<summary style="cursor: pointer; font-weight: bold; color: #2271b1;">Preview Global Schema JSON</summary>
							<pre style="background: #f5f5f5; padding: 15px; margin-top: 10px; overflow-x: auto; max-height: 300px; font-size: 12px; border: 1px solid #ddd; border-radius: 3px;"><?php echo esc_html(json_encode($global_schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)); ?></pre>
						</details>
					</div>
				</div>
			<?php else: ?>
				<div style="background: #fcf0f1; border-left: 4px solid #d63638; padding: 15px; margin-bottom: 20px; border-radius: 3px;">
					<p style="margin: 0;"><strong>No Global Schema Found</strong></p>
					<p style="margin: 5px 0 0 0; font-size: 13px; color: #646970;">Sync from the API to fetch the global schema, or create one manually.</p>
				</div>
			<?php endif; ?>

			<hr>

			<h2>Schema Rules</h2>
			<p>Define schema injection rules for pages that aren't in the core pages list. Rules can match by URL pattern, post type, or page template.</p>

			<?php
			$schema_rules = get_option('geogrow_ai_schema_rules', []);
			?>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th style="width: 20%;">Rule Name</th>
						<th style="width: 15%;">Match Type</th>
						<th style="width: 20%;">Match Value</th>
						<th style="width: 15%;">Schema Type</th>
						<th style="width: 10%;">Active</th>
						<th style="width: 20%;">Actions</th>
					</tr>
				</thead>
				<tbody>
					<?php if (!empty($schema_rules)): ?>
						<?php foreach ($schema_rules as $rule_id => $rule): ?>
							<tr>
								<td><strong><?php echo esc_html($rule['name'] ?? 'Unnamed Rule'); ?></strong></td>
								<td><?php echo esc_html($rule['match_type'] ?? 'N/A'); ?></td>
								<td><code><?php echo esc_html($rule['match_value'] ?? 'N/A'); ?></code></td>
								<td><?php echo esc_html($rule['schema_type'] ?? 'WebPage'); ?></td>
								<td>
									<?php if ($rule['active'] ?? true): ?>
										<span style="color: #00a32a;">✓ Yes</span>
									<?php else: ?>
										<span style="color: #999;">No</span>
									<?php endif; ?>
								</td>
								<td>
									<button type="button" class="button button-small edit-rule-btn" 
										data-rule-id="<?php echo esc_attr($rule_id); ?>"
										style="margin-right: 5px;">Edit</button>
									<button type="button" class="button button-small delete-rule-btn" 
										data-rule-id="<?php echo esc_attr($rule_id); ?>"
										style="color: #b32d2e;">Delete</button>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php else: ?>
						<tr>
							<td colspan="6" style="text-align: center; padding: 20px;">
								<p><em>No schema rules defined yet.</em></p>
								<button type="button" class="button button-primary add-rule-btn">Add Schema Rule</button>
							</td>
						</tr>
					<?php endif; ?>
				</tbody>
			</table>

			<?php if (!empty($schema_rules)): ?>
				<p style="margin-top: 15px;">
					<button type="button" class="button button-primary add-rule-btn">Add New Schema Rule</button>
				</p>
			<?php endif; ?>

			<?php if ($synced_data): ?>
				<h3>Latest Sync Response</h3>
				<details>
					<summary style="cursor: pointer; font-weight: bold;">View Latest Sync Data</summary>
					<pre style="background: #f5f5f5; padding: 15px; margin-top: 10px; overflow-x: auto; max-height: 400px; font-size: 12px;"><?php echo esc_html(json_encode($synced_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)); ?></pre>
				</details>
			<?php endif; ?>
		</div>
		<?php
		// Include shared modals and scripts
		$this->include_json_sync_modals_and_scripts();
	}

	// JSON Pages/Content page
	public function json_pages_content_page() {
		$current_brand_id = get_option('geogrow_ai_current_brand_id', '');
		$cached_core_pages = get_option('geogrow_ai_core_pages_cache', []);
		$cached_products_services = get_option('geogrow_ai_products_services_cache', []);
		
		?>
		<div class="wrap">
			<h1>JSON Pages/Content</h1>
			
			<?php
			// Organize pages by post type for tabbed display
			$selected_post_types = get_option('geogrow_ai_schema_editor_post_types', array('page', 'post'));
			$pages_by_post_type = array();
			$products_services_by_post_type = array();
			
			if (!empty($cached_core_pages) && isset($cached_core_pages[$current_brand_id])) {
				$brand_data = $cached_core_pages[$current_brand_id];
				if (!empty($brand_data['core_pages'])) {
					foreach ($brand_data['core_pages'] as $page) {
						// Try to determine post_type from page data or infer from URL
						$post_type = $page['post_type'] ?? null;
						
						// If not set, try to infer from URL
						if (empty($post_type) && !empty($page['url'])) {
							$page_id = url_to_postid($page['url']);
							if ($page_id > 0) {
								$post_type = get_post_type($page_id);
							}
						}
						
						// Default to 'page' if still not determined
						if (empty($post_type)) {
							$post_type = 'page';
						}
						
						// Only include if this post type is selected in settings
						if (in_array($post_type, $selected_post_types)) {
							if (!isset($pages_by_post_type[$post_type])) {
								$post_type_obj = get_post_type_object($post_type);
								$pages_by_post_type[$post_type] = array(
									'label' => $post_type_obj ? $post_type_obj->label : ucfirst($post_type),
									'pages' => array()
								);
							}
							$pages_by_post_type[$post_type]['pages'][] = $page;
						}
					}
				}
			}
			
			if (!empty($cached_products_services) && isset($cached_products_services[$current_brand_id])) {
				$ps_data = $cached_products_services[$current_brand_id];
				if (!empty($ps_data['products_services'])) {
					foreach ($ps_data['products_services'] as $ps) {
						// Try to determine post_type from product/service data
						$post_type = $ps['post_type'] ?? null;
						
						// If not set, try to infer from URL
						if (empty($post_type) && !empty($ps['url'])) {
							$ps_page_id = url_to_postid($ps['url']);
							if ($ps_page_id > 0) {
								$post_type = get_post_type($ps_page_id);
							}
						}
						
						// Default to 'product' or 'service' if still not determined
						if (empty($post_type)) {
							// Try to guess from name or use first available product/service post type
							$product_service_types = array_intersect(array('product', 'service', 'product-service'), $selected_post_types);
							$post_type = !empty($product_service_types) ? reset($product_service_types) : 'product';
						}
						
						// Only include if this post type is selected in settings
						if (in_array($post_type, $selected_post_types)) {
							if (!isset($products_services_by_post_type[$post_type])) {
								$post_type_obj = get_post_type_object($post_type);
								$products_services_by_post_type[$post_type] = array(
									'label' => $post_type_obj ? $post_type_obj->label : ucfirst($post_type),
									'items' => array()
								);
							}
							$products_services_by_post_type[$post_type]['items'][] = $ps;
						}
					}
				}
			}
			
			// Get all unique post types for tabs (only show tabs for selected post types that have data)
			$all_post_types = array_unique(array_merge(array_keys($pages_by_post_type), array_keys($products_services_by_post_type)));
			// Filter to only show tabs for selected post types
			$all_post_types = array_intersect($all_post_types, $selected_post_types);
			$has_data = !empty($pages_by_post_type) || !empty($products_services_by_post_type);
			?>
			
			<?php if ($has_data): ?>
				<!-- Tab Navigation -->
				<div class="geogrow-post-type-tabs" style="border-bottom: 1px solid #ccc; margin-bottom: 20px;">
					<nav class="nav-tab-wrapper" style="border-bottom: none;">
						<?php 
						$first_tab = true;
						// Show tabs for all selected post types, even if they have no data yet
						foreach ($selected_post_types as $post_type):
							$post_type_obj = get_post_type_object($post_type);
							$tab_label = $post_type_obj ? $post_type_obj->label : ucfirst($post_type);
							$tab_id = 'tab-' . esc_attr($post_type);
							$count = 0;
							if (isset($pages_by_post_type[$post_type])) {
								$count += count($pages_by_post_type[$post_type]['pages']);
							}
							if (isset($products_services_by_post_type[$post_type])) {
								$count += count($products_services_by_post_type[$post_type]['items']);
							}
							
							// Only show tab if it has data or if it's page/post (always show these)
							if ($count > 0 || $post_type === 'page' || $post_type === 'post'):
						?>
							<a href="#<?php echo $tab_id; ?>" class="nav-tab geogrow-post-type-tab <?php echo $first_tab ? 'nav-tab-active' : ''; ?>" data-post-type="<?php echo esc_attr($post_type); ?>">
								<?php echo esc_html($tab_label); ?> 
								<?php if ($count > 0): ?>
									<span class="count" style="background: #2271b1; color: white; border-radius: 10px; padding: 2px 6px; font-size: 11px; margin-left: 5px;"><?php echo $count; ?></span>
								<?php endif; ?>
							</a>
						<?php 
								$first_tab = false;
							endif;
						endforeach; 
						?>
					</nav>
				</div>
				
				<!-- Tab Content -->
				<?php 
				$first_tab = true;
				foreach ($selected_post_types as $post_type):
					$post_type_obj = get_post_type_object($post_type);
					$tab_label = $post_type_obj ? $post_type_obj->label : ucfirst($post_type);
					$tab_id = 'tab-' . esc_attr($post_type);
					$tab_count = 0;
					if (isset($pages_by_post_type[$post_type])) {
						$tab_count += count($pages_by_post_type[$post_type]['pages']);
					}
					if (isset($products_services_by_post_type[$post_type])) {
						$tab_count += count($products_services_by_post_type[$post_type]['items']);
					}
					
					// Only show tab content if it has data or if it's page/post
					if ($tab_count > 0 || $post_type === 'page' || $post_type === 'post'):
				?>
					<div id="<?php echo $tab_id; ?>" class="geogrow-tab-content" style="display: <?php echo $first_tab ? 'block' : 'none'; ?>;">
						<?php if (isset($pages_by_post_type[$post_type]) && !empty($pages_by_post_type[$post_type]['pages'])): 
							// Pagination setup
							$items_per_page = 100;
							$current_page = isset($_GET['paged_' . $post_type]) ? max(1, intval($_GET['paged_' . $post_type])) : 1;
							$all_pages = $pages_by_post_type[$post_type]['pages'];
							$total_items = count($all_pages);
							$total_pages = ceil($total_items / $items_per_page);
							$offset = ($current_page - 1) * $items_per_page;
							$paginated_pages = array_slice($all_pages, $offset, $items_per_page);
						?>
							<h3><?php echo esc_html($tab_label); ?> - <?php echo $total_items; ?> item(s)</h3>
							
							<!-- Pagination Top -->
							<?php if ($total_pages > 1): ?>
								<div class="tablenav top" style="margin-bottom: 15px;">
									<div class="tablenav-pages">
										<span class="displaying-num"><?php echo $total_items; ?> items</span>
										<?php
										$paged_param = 'paged_' . $post_type;
										$base_url = remove_query_arg($paged_param);
										$pagination_args = array(
											'base' => add_query_arg($paged_param, '%#%', $base_url),
											'format' => '',
											'prev_text' => '&laquo;',
											'next_text' => '&raquo;',
											'total' => $total_pages,
											'current' => $current_page,
											'type' => 'plain'
										);
										echo paginate_links($pagination_args);
										?>
									</div>
								</div>
							<?php endif; ?>
							
							<!-- Bulk Actions -->
							<div class="geogrow-bulk-actions" style="margin-bottom: 15px; padding: 10px; background: #f0f0f1; border: 1px solid #c3c4c7; border-radius: 3px; display: none;">
								<strong style="margin-right: 15px;">Bulk Actions:</strong>
								<select id="geogrow-bulk-action-<?php echo esc_attr($post_type); ?>" class="geogrow-bulk-action-select" data-post-type="<?php echo esc_attr($post_type); ?>" style="margin-right: 10px;">
									<option value="">Select action...</option>
									<option value="delete">Delete Selected</option>
									<option value="change-page-type">Change Page Type</option>
								</select>
								<select id="geogrow-page-type-select-<?php echo esc_attr($post_type); ?>" class="geogrow-page-type-select" data-post-type="<?php echo esc_attr($post_type); ?>" style="margin-right: 10px; display: none;">
									<option value="">Select page type...</option>
									<option value="WebPage">WebPage</option>
									<option value="AboutPage">AboutPage</option>
									<option value="ContactPage">ContactPage</option>
									<option value="FAQPage">FAQPage</option>
									<option value="ItemPage">ItemPage</option>
									<option value="CollectionPage">CollectionPage</option>
									<option value="ProfilePage">ProfilePage</option>
									<option value="SearchResultsPage">SearchResultsPage</option>
									<option value="Service">Service</option>
									<option value="Product">Product</option>
									<option value="Organization">Organization</option>
									<option value="LocalBusiness">LocalBusiness</option>
								</select>
								<button type="button" class="button button-small geogrow-bulk-apply-btn" data-post-type="<?php echo esc_attr($post_type); ?>" style="margin-right: 10px;">Apply</button>
								<span class="geogrow-selected-count" style="color: #646970; font-size: 13px;"></span>
							</div>
							
							<table class="wp-list-table widefat fixed striped">
								<thead>
									<tr>
										<th style="width: 30px;">
											<input type="checkbox" class="geogrow-select-all" data-post-type="<?php echo esc_attr($post_type); ?>" title="Select All">
										</th>
										<th>Path</th>
										<th>URL</th>
										<th>Page Type</th>
										<th>Has Schema</th>
										<th>Last Updated</th>
										<th>Actions</th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ($paginated_pages as $page): ?>
										<?php
										// Ensure we have a URL - construct from path if missing or if relative
										$page_url = $page['url'] ?? '';
										$page_path = $page['path'] ?? '';
										
										// If URL is empty or is a relative path (starts with /), convert to absolute
										if (empty($page_url)) {
											if (!empty($page_path)) {
												$page_url = home_url($page_path);
											}
										} elseif (strpos($page_url, '/') === 0 && strpos($page_url, '//') !== 0) {
											// Relative path starting with / but not // (which would be protocol-relative)
											$page_url = home_url($page_url);
										} elseif (!preg_match('#^https?://#', $page_url)) {
											// Not a full URL, construct from path
											if (!empty($page_path)) {
												$page_url = home_url($page_path);
											} else {
												$page_url = home_url($page_url);
											}
										}
										
										// Get last updated timestamp
										$last_updated = $page['last_updated'] ?? null;
										
										// Check if page exists
										$page_exists = false;
										if (!empty($page_path)) {
											// Try to find page/post by path
											$page_id = url_to_postid($page_url);
											if ($page_id > 0) {
												$page_exists = true;
											} else {
												// Try checking if path matches a post/page slug
												$parsed_path = trim($page_path, '/');
												if (!empty($parsed_path)) {
													$post = get_page_by_path($parsed_path);
													if ($post) {
														$page_exists = true;
													} else {
														// Try as post
														$post = get_page_by_path($parsed_path, OBJECT, 'post');
														if ($post) {
															$page_exists = true;
														}
													}
												}
											}
										}
										?>
										<tr data-page-path="<?php echo esc_attr($page_path); ?>" data-page-url="<?php echo esc_attr($page_url); ?>" class="<?php echo $page_exists ? 'page-exists' : 'page-not-exists'; ?>">
											<td style="width: 30px; text-align: center;">
												<input type="checkbox" class="geogrow-item-checkbox" data-post-type="<?php echo esc_attr($post_type); ?>" data-page-path="<?php echo esc_attr($page_path); ?>" data-page-url="<?php echo esc_attr($page_url); ?>">
											</td>
											<td>
												<code><?php echo esc_html($page_path ?: 'N/A'); ?></code>
												<?php if (!$page_exists): ?>
													<span style="margin-left: 8px; color: #d63638; font-size: 11px;" title="This page does not exist in WordPress">⚠️ Not Found</span>
												<?php endif; ?>
											</td>
											<td>
												<a href="<?php echo esc_url($page_url ?: '#'); ?>" target="_blank" class="<?php echo $page_exists ? '' : 'page-not-exists-link'; ?>">
													<?php echo esc_html($page_url ?: 'N/A'); ?>
												</a>
											</td>
											<td class="page-type-cell" data-page-path="<?php echo esc_attr($page_path); ?>" data-page-url="<?php echo esc_attr($page_url); ?>" data-post-type="<?php echo esc_attr($post_type); ?>" data-item-type="page" style="position: relative; cursor: pointer;">
												<span class="page-type-display"><?php echo esc_html($page['page_type'] ?? 'N/A'); ?></span>
												<span class="dashicons dashicons-edit" style="font-size: 14px; margin-left: 5px; opacity: 0.5; vertical-align: middle;"></span>
											</td>
											<td>
												<?php if (!empty($page['jsonld'])): ?>
													<span style="color: #00a32a;">✓ Yes</span>
													<p style="margin: 5px 0 0 0; font-size: 11px; color: #646970;">Injected on page</p>
												<?php else: ?>
													<span style="color: #d63638;">✗ No</span>
													<p style="margin: 5px 0 0 0; font-size: 11px; color: #646970;">Not synced</p>
												<?php endif; ?>
											</td>
											<td class="last-updated-cell">
												<?php if ($last_updated): ?>
													<span class="last-updated-time" style="font-size: 12px; color: #646970;">
														<?php echo esc_html(human_time_diff($last_updated, current_time('timestamp')) . ' ago'); ?>
													</span>
													<p style="margin: 3px 0 0 0; font-size: 11px; color: #8c8f94;">
														<?php echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $last_updated)); ?>
													</p>
												<?php else: ?>
													<span style="font-size: 12px; color: #8c8f94;">Never</span>
												<?php endif; ?>
											</td>
											<td>
												<div style="display: flex; flex-direction: column; gap: 8px; padding: 8px 0;">
													<div style="display: flex; gap: 4px; width: 100%;">
														<button type="button" class="button button-small resolve-schema-btn <?php echo $page_exists ? '' : 'disabled'; ?>" 
															data-brand-id="<?php echo esc_attr($current_brand_id); ?>"
															data-page-url="<?php echo esc_attr($page_url); ?>"
															data-refresh="0"
															style="flex: 1; width: 50%;"
															<?php echo $page_exists ? '' : 'disabled title="Page does not exist - cannot request schema"'; ?>
															title="<?php echo $page_exists ? 'Request schema from API (returns existing or generates if missing)' : 'Page does not exist - cannot request schema'; ?>">
															<span class="dashicons dashicons-download" style="font-size: 16px; width: 16px; height: 16px; line-height: 1; vertical-align: middle; margin-right: 4px;"></span>
															<span class="btn-text">Request</span>
															<span class="spinner" style="float: none; margin: 0 0 0 5px; visibility: hidden;"></span>
														</button>
														<button type="button" class="button button-small resolve-schema-btn <?php echo $page_exists ? '' : 'disabled'; ?>" 
															data-brand-id="<?php echo esc_attr($current_brand_id); ?>"
															data-page-url="<?php echo esc_attr($page_url); ?>"
															data-refresh="1"
															style="flex: 1; width: 50%;"
															<?php echo $page_exists ? '' : 'disabled title="Page does not exist - cannot refresh schema"'; ?>
															title="<?php echo $page_exists ? 'Refresh: regenerate schema from page content' : 'Page does not exist - cannot refresh schema'; ?>">
															<span class="dashicons dashicons-update" style="font-size: 16px; width: 16px; height: 16px; line-height: 1; vertical-align: middle; margin-right: 4px;"></span>
															<span class="btn-text">Refresh</span>
															<span class="spinner" style="float: none; margin: 0 0 0 5px; visibility: hidden;"></span>
														</button>
													</div>
													<?php if ($page_exists): ?>
														<a href="https://validator.schema.org/#url=<?php echo urlencode($page_url); ?>" 
															target="_blank" 
															rel="noopener noreferrer"
															class="button button-small"
															title="Validate schema on Schema.org validator"
															style="display: inline-flex; justify-content: center; align-items: center;">
															<span class="dashicons dashicons-yes-alt" style="font-size: 16px; width: 16px; height: 16px; line-height: 1; vertical-align: middle; margin-right: 4px;"></span>
															Validate Schema
														</a>
													<?php else: ?>
														<span class="button button-small disabled" style="opacity: 0.5; cursor: not-allowed; pointer-events: none; display: inline-flex; justify-content: center; align-items: center;" title="Page does not exist - cannot validate schema">
															<span class="dashicons dashicons-yes-alt" style="font-size: 16px; width: 16px; height: 16px; line-height: 1; vertical-align: middle; margin-right: 4px;"></span>
															Validate Schema
														</span>
													<?php endif; ?>
													<?php if (!empty($page['jsonld'])): ?>
														<button type="button" class="button button-small edit-schema-btn" 
															data-page-path="<?php echo esc_attr($page['path'] ?? ''); ?>"
															data-page-type="<?php echo esc_attr($page['page_type'] ?? ''); ?>"
															data-page-url="<?php echo esc_attr($page['url'] ?? ''); ?>"
															data-schema-json="<?php echo esc_attr(json_encode($page['jsonld'])); ?>">
															<span class="dashicons dashicons-edit" style="font-size: 16px; width: 16px; height: 16px; line-height: 1; vertical-align: middle; margin-right: 4px;"></span>
															Edit Schema
														</button>
														<button type="button" class="button button-small view-json-btn" 
															data-schema-json="<?php echo esc_attr(json_encode($page['jsonld'])); ?>"
															data-page-path="<?php echo esc_attr($page['path'] ?? ''); ?>">
															<span class="dashicons dashicons-media-code" style="font-size: 16px; width: 16px; height: 16px; line-height: 1; vertical-align: middle; margin-right: 4px;"></span>
															View JSON-LD
														</button>
													<?php else: ?>
														<button type="button" class="button button-small create-schema-btn <?php echo $page_exists ? '' : 'disabled'; ?>" 
															data-page-path="<?php echo esc_attr($page['path'] ?? ''); ?>"
															data-page-type="<?php echo esc_attr($page['page_type'] ?? ''); ?>"
															data-page-url="<?php echo esc_attr($page['url'] ?? ''); ?>"
															<?php echo $page_exists ? '' : 'disabled title="Page does not exist - cannot create schema"'; ?>>
															Create Schema
														</button>
													<?php endif; ?>
												</div>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
							
							<!-- Pagination Bottom -->
							<?php if ($total_pages > 1): ?>
								<div class="tablenav bottom" style="margin-top: 15px;">
									<div class="tablenav-pages">
										<span class="displaying-num"><?php echo $total_items; ?> items</span>
										<?php
										$paged_param = 'paged_' . $post_type;
										$base_url = remove_query_arg($paged_param);
										$pagination_args = array(
											'base' => add_query_arg($paged_param, '%#%', $base_url),
											'format' => '',
											'prev_text' => '&laquo;',
											'next_text' => '&raquo;',
											'total' => $total_pages,
											'current' => $current_page,
											'type' => 'plain'
										);
										echo paginate_links($pagination_args);
										?>
									</div>
								</div>
							<?php endif; ?>
						<?php endif; ?>
						
						<?php if (isset($products_services_by_post_type[$post_type]) && !empty($products_services_by_post_type[$post_type]['items'])): 
							// Pagination setup for products/services
							$items_per_page_ps = 100;
							$current_page_ps = isset($_GET['paged_ps_' . $post_type]) ? max(1, intval($_GET['paged_ps_' . $post_type])) : 1;
							$all_items = $products_services_by_post_type[$post_type]['items'];
							$total_items_ps = count($all_items);
							$total_pages_ps = ceil($total_items_ps / $items_per_page_ps);
							$offset_ps = ($current_page_ps - 1) * $items_per_page_ps;
							$paginated_items = array_slice($all_items, $offset_ps, $items_per_page_ps);
						?>
							<?php if (isset($pages_by_post_type[$post_type])): ?>
								<hr style="margin: 30px 0;">
							<?php endif; ?>
							<h3><?php echo esc_html($tab_label); ?> Products/Services - <?php echo $total_items_ps; ?> item(s)</h3>
							
							<!-- Pagination Top -->
							<?php if ($total_pages_ps > 1): ?>
								<div class="tablenav top" style="margin-bottom: 15px;">
									<div class="tablenav-pages">
										<span class="displaying-num"><?php echo $total_items_ps; ?> items</span>
										<?php
										$paged_param_ps = 'paged_ps_' . $post_type;
										$base_url_ps = remove_query_arg($paged_param_ps);
										$pagination_args_ps = array(
											'base' => add_query_arg($paged_param_ps, '%#%', $base_url_ps),
											'format' => '',
											'prev_text' => '&laquo;',
											'next_text' => '&raquo;',
											'total' => $total_pages_ps,
											'current' => $current_page_ps,
											'type' => 'plain'
										);
										echo paginate_links($pagination_args_ps);
										?>
									</div>
								</div>
							<?php endif; ?>
							
							<!-- Bulk Actions for Products/Services -->
							<div class="geogrow-bulk-actions-ps" style="margin-bottom: 15px; padding: 10px; background: #f0f0f1; border: 1px solid #c3c4c7; border-radius: 3px; display: none;">
								<strong style="margin-right: 15px;">Bulk Actions:</strong>
								<select id="geogrow-bulk-action-ps-<?php echo esc_attr($post_type); ?>" class="geogrow-bulk-action-select-ps" data-post-type="<?php echo esc_attr($post_type); ?>" style="margin-right: 10px;">
									<option value="">Select action...</option>
									<option value="delete">Delete Selected</option>
									<option value="change-page-type">Change Page Type</option>
								</select>
								<select id="geogrow-page-type-select-ps-<?php echo esc_attr($post_type); ?>" class="geogrow-page-type-select-ps" data-post-type="<?php echo esc_attr($post_type); ?>" style="margin-right: 10px; display: none;">
									<option value="">Select page type...</option>
									<option value="WebPage">WebPage</option>
									<option value="AboutPage">AboutPage</option>
									<option value="ContactPage">ContactPage</option>
									<option value="FAQPage">FAQPage</option>
									<option value="ItemPage">ItemPage</option>
									<option value="CollectionPage">CollectionPage</option>
									<option value="ProfilePage">ProfilePage</option>
									<option value="SearchResultsPage">SearchResultsPage</option>
									<option value="Service">Service</option>
									<option value="Product">Product</option>
									<option value="Organization">Organization</option>
									<option value="LocalBusiness">LocalBusiness</option>
								</select>
								<button type="button" class="button button-small geogrow-bulk-apply-ps-btn" data-post-type="<?php echo esc_attr($post_type); ?>" style="margin-right: 10px;">Apply</button>
								<span class="geogrow-selected-count-ps" style="color: #646970; font-size: 13px;"></span>
							</div>
							
							<table class="wp-list-table widefat fixed striped">
								<thead>
									<tr>
										<th style="width: 30px;">
											<input type="checkbox" class="geogrow-select-all-ps" data-post-type="<?php echo esc_attr($post_type); ?>" title="Select All">
										</th>
										<th style="width: 18%;">Name</th>
										<th style="width: 20%;">URL</th>
										<th style="width: 12%;">Page Type</th>
										<th style="width: 12%;">Has Schema</th>
										<th style="width: 12%;">Last Updated</th>
										<th style="width: 16%;">Actions</th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ($paginated_items as $ps): ?>
										<?php
										$ps_id = $ps['id'] ?? '';
										$ps_name = $ps['name'] ?? 'N/A';
										$ps_url = $ps['url'] ?? 'N/A';
										$has_schema = !empty($ps['jsonld']);
										
										// Check if product/service page exists (if URL is provided)
										$ps_exists = false;
										if ($ps_url !== 'N/A' && !empty($ps_url)) {
											$ps_page_id = url_to_postid($ps_url);
											if ($ps_page_id > 0) {
												$ps_exists = true;
											}
										}
										
										// Get last updated timestamp
										$ps_last_updated = $ps['last_updated'] ?? null;
										?>
										<tr data-ps-id="<?php echo esc_attr($ps_id); ?>" data-ps-url="<?php echo esc_attr($ps_url); ?>" data-page-type="<?php echo esc_attr($ps['page_type'] ?? 'Product'); ?>" class="<?php echo $ps_exists ? 'ps-exists' : 'ps-not-exists'; ?>">
											<td>
												<input type="checkbox" class="geogrow-item-checkbox-ps" data-post-type="<?php echo esc_attr($post_type); ?>" data-ps-id="<?php echo esc_attr($ps_id); ?>" data-ps-url="<?php echo esc_attr($ps_url); ?>">
											</td>
											<td>
												<strong><?php echo esc_html($ps_name); ?></strong>
												<?php if (!$ps_exists && $ps_url !== 'N/A'): ?>
													<span style="margin-left: 8px; color: #d63638; font-size: 11px;" title="This page does not exist in WordPress">⚠️ Not Found</span>
												<?php endif; ?>
											</td>
											<td>
												<?php if ($ps_url !== 'N/A'): ?>
													<a href="<?php echo esc_url($ps_url); ?>" target="_blank" class="<?php echo $ps_exists ? '' : 'ps-not-exists-link'; ?>">
														<?php echo esc_html($ps_url); ?>
													</a>
												<?php else: ?>
													<?php echo esc_html($ps_url); ?>
												<?php endif; ?>
											</td>
											<td class="page-type-cell" data-ps-id="<?php echo esc_attr($ps_id); ?>" data-ps-name="<?php echo esc_attr($ps_name); ?>" data-ps-url="<?php echo esc_attr($ps_url); ?>" data-post-type="<?php echo esc_attr($post_type); ?>" data-item-type="ps" style="position: relative; cursor: pointer;">
												<span class="page-type-display"><?php echo esc_html($ps['page_type'] ?? 'N/A'); ?></span>
												<span class="dashicons dashicons-edit" style="font-size: 14px; margin-left: 5px; opacity: 0.5; vertical-align: middle;"></span>
											</td>
											<td>
												<?php if ($has_schema): ?>
													<span style="color: #00a32a;">✓ Yes</span>
													<p style="margin: 5px 0 0 0; font-size: 11px; color: #646970;">Injected on page</p>
												<?php else: ?>
													<span style="color: #d63638;">✗ No</span>
													<p style="margin: 5px 0 0 0; font-size: 11px; color: #646970;">Not synced</p>
												<?php endif; ?>
											</td>
											<td class="last-updated-cell">
												<?php if ($ps_last_updated): ?>
													<span class="last-updated-time" style="font-size: 12px; color: #646970;">
														<?php echo esc_html(human_time_diff($ps_last_updated, current_time('timestamp')) . ' ago'); ?>
													</span>
													<p style="margin: 3px 0 0 0; font-size: 11px; color: #8c8f94;">
														<?php echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $ps_last_updated)); ?>
													</p>
												<?php else: ?>
													<span style="font-size: 12px; color: #8c8f94;">Never</span>
												<?php endif; ?>
											</td>
											<td>
												<div style="display: flex; flex-direction: column; gap: 8px; padding: 8px 0;">
													<div style="display: flex; gap: 4px; width: 100%;">
														<button type="button" class="button button-small resolve-schema-btn <?php echo ($ps_exists || $ps_url === 'N/A') ? '' : 'disabled'; ?>" 
															data-brand-id="<?php echo esc_attr($current_brand_id); ?>"
															data-page-url="<?php echo esc_attr($ps_url); ?>"
															data-refresh="0"
															style="flex: 1; width: 50%;"
															<?php echo ($ps_exists || $ps_url === 'N/A') ? '' : 'disabled title="Page does not exist - cannot request schema"'; ?>
															title="<?php echo ($ps_exists || $ps_url === 'N/A') ? 'Request schema from API (returns existing or generates if missing)' : 'Page does not exist - cannot request schema'; ?>">
															<span class="dashicons dashicons-download" style="font-size: 16px; width: 16px; height: 16px; line-height: 1; vertical-align: middle; margin-right: 4px;"></span>
															<span class="btn-text">Request</span>
															<span class="spinner" style="float: none; margin: 0 0 0 5px; visibility: hidden;"></span>
														</button>
														<button type="button" class="button button-small resolve-schema-btn <?php echo ($ps_exists || $ps_url === 'N/A') ? '' : 'disabled'; ?>" 
															data-brand-id="<?php echo esc_attr($current_brand_id); ?>"
															data-page-url="<?php echo esc_attr($ps_url); ?>"
															data-refresh="1"
															style="flex: 1; width: 50%;"
															<?php echo ($ps_exists || $ps_url === 'N/A') ? '' : 'disabled title="Page does not exist - cannot refresh schema"'; ?>
															title="<?php echo ($ps_exists || $ps_url === 'N/A') ? 'Refresh: regenerate schema from page content' : 'Page does not exist - cannot refresh schema'; ?>">
															<span class="dashicons dashicons-update" style="font-size: 16px; width: 16px; height: 16px; line-height: 1; vertical-align: middle; margin-right: 4px;"></span>
															<span class="btn-text">Refresh</span>
															<span class="spinner" style="float: none; margin: 0 0 0 5px; visibility: hidden;"></span>
														</button>
													</div>
													<?php if ($ps_url !== 'N/A' && ($ps_exists || $ps_url === 'N/A')): ?>
														<a href="https://validator.schema.org/#url=<?php echo urlencode($ps_url); ?>" 
															target="_blank" 
															rel="noopener noreferrer"
															class="button button-small"
															title="Validate schema on Schema.org validator"
															style="display: inline-flex; justify-content: center; align-items: center;">
															<span class="dashicons dashicons-yes-alt" style="font-size: 16px; width: 16px; height: 16px; line-height: 1; vertical-align: middle; margin-right: 4px;"></span>
															Validate Schema
														</a>
													<?php elseif ($ps_url !== 'N/A'): ?>
														<span class="button button-small disabled" style="opacity: 0.5; cursor: not-allowed; pointer-events: none; display: inline-flex; justify-content: center; align-items: center;" title="Page does not exist - cannot validate schema">
															<span class="dashicons dashicons-yes-alt" style="font-size: 16px; width: 16px; height: 16px; line-height: 1; vertical-align: middle; margin-right: 4px;"></span>
															Validate Schema
														</span>
													<?php endif; ?>
													<?php if ($has_schema): ?>
														<button type="button" class="button button-small edit-product-service-btn" 
															data-ps-id="<?php echo esc_attr($ps_id); ?>"
															data-ps-name="<?php echo esc_attr($ps_name); ?>"
															data-ps-url="<?php echo esc_attr($ps_url); ?>"
															data-page-path="<?php echo esc_attr($ps_name); ?>"
															data-page-type="<?php echo esc_attr($ps['page_type'] ?? 'Service'); ?>"
															data-schema-json="<?php echo esc_attr(json_encode($ps['jsonld'])); ?>">
															<span class="dashicons dashicons-edit" style="font-size: 16px; width: 16px; height: 16px; line-height: 1; vertical-align: middle; margin-right: 4px;"></span>
															Edit Schema
														</button>
														<button type="button" class="button button-small view-json-btn" 
															data-schema-json="<?php echo esc_attr(json_encode($ps['jsonld'])); ?>"
															data-page-path="<?php echo esc_attr($ps_name); ?>">
															<span class="dashicons dashicons-media-code" style="font-size: 16px; width: 16px; height: 16px; line-height: 1; vertical-align: middle; margin-right: 4px;"></span>
															View JSON-LD
														</button>
													<?php else: ?>
														<button type="button" class="button button-small create-product-service-btn <?php echo ($ps_exists || $ps_url === 'N/A') ? '' : 'disabled'; ?>" 
															data-ps-id="<?php echo esc_attr($ps_id); ?>"
															data-ps-name="<?php echo esc_attr($ps_name); ?>"
															data-ps-url="<?php echo esc_attr($ps_url); ?>"
															<?php echo ($ps_exists || $ps_url === 'N/A') ? '' : 'disabled title="Page does not exist - cannot create schema"'; ?>>
															Create Schema
														</button>
													<?php endif; ?>
												</div>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
							
							<!-- Pagination Bottom -->
							<?php if ($total_pages_ps > 1): ?>
								<div class="tablenav bottom" style="margin-top: 15px;">
									<div class="tablenav-pages">
										<span class="displaying-num"><?php echo $total_items_ps; ?> items</span>
										<?php
										$paged_param_ps = 'paged_ps_' . $post_type;
										$base_url_ps = remove_query_arg($paged_param_ps);
										$pagination_args_ps = array(
											'base' => add_query_arg($paged_param_ps, '%#%', $base_url_ps),
											'format' => '',
											'prev_text' => '&laquo;',
											'next_text' => '&raquo;',
											'total' => $total_pages_ps,
											'current' => $current_page_ps,
											'type' => 'plain'
										);
										echo paginate_links($pagination_args_ps);
										?>
									</div>
								</div>
							<?php endif; ?>
						<?php endif; ?>
						
						<?php if (!isset($pages_by_post_type[$post_type]) && !isset($products_services_by_post_type[$post_type])): ?>
							<p><em>No items found for this post type.</em></p>
						<?php endif; ?>
					</div>
				<?php 
						$first_tab = false;
					endif;
				endforeach; 
				?>
			<?php else: ?>
				<p><em>No pages synced yet. Click "Update All" in JSON Sync to fetch data from the API.</em></p>
			<?php endif; ?>
		</div>
		<?php
		// Include modals and scripts (shared between both pages)
		$this->include_json_sync_modals_and_scripts();
	}

	// Shared modals and scripts for JSON Sync and JSON Pages/Content pages
	private function include_json_sync_modals_and_scripts() {
		$current_brand_id = get_option('geogrow_ai_current_brand_id', '');
		$cached_core_pages = get_option('geogrow_ai_core_pages_cache', []);
		$cached_products_services = get_option('geogrow_ai_products_services_cache', []);
		$schema_rules = get_option('geogrow_ai_schema_rules', []);
		
		?>
		<script type="text/javascript">
		// Wait for jQuery to be available
		if (typeof jQuery === 'undefined') {
			console.error('[GEOGrow] jQuery is not loaded! Waiting...');
			// Try to wait a bit for jQuery to load
			setTimeout(function() {
				if (typeof jQuery !== 'undefined') {
					console.log('[GEOGrow] jQuery loaded, initializing...');
					initGEOGrowScripts(jQuery);
				} else {
					console.error('[GEOGrow] jQuery still not available after timeout');
				}
			}, 1000);
		} else {
			initGEOGrowScripts(jQuery);
		}
		
		function initGEOGrowScripts($) {
			'use strict';
			
			var ajaxurl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';
			
			console.log('[GEOGrow] Script loaded, jQuery version:', $.fn.jquery);
			
			$(document).ready(function() {
				console.log('[GEOGrow] Document ready, initializing handlers...');
			// Update All button handler
			$('#geogrow-update-all-btn').on('click', function(e) {
				e.preventDefault();
				$('#geogrow-update-all-modal').show();
			});
			
			// Update All modal handlers
			$('#geogrow-update-all-cancel').on('click', function() {
				$('#geogrow-update-all-modal').hide();
			});
			
			$('#geogrow-update-all-proceed').on('click', function() {
				$('#geogrow-update-all-modal').hide();
				var $btn = $('#geogrow-update-all-btn');
				$btn.prop('disabled', true).text('Updating...');
				$('#geogrow-sync-form').submit();
			});
			
			// Close Update All modal on overlay click
			$('#geogrow-update-all-modal').on('click', function(e) {
				if ($(e.target).attr('id') === 'geogrow-update-all-modal') {
					$(this).hide();
				}
			});
			
			// Find New button handler
			$('#geogrow-find-new-btn').on('click', function(e) {
				e.preventDefault();
				if (!confirm('This will scan WordPress for new pages/posts of the selected post types that aren\'t already in the cache. Continue?')) {
					return;
				}
				var $btn = $(this);
				var originalText = $btn.text();
				$btn.prop('disabled', true).text('Finding...');
				$.post(ajaxurl, {
					action: 'geogrow_find_new_pages',
					nonce: '<?php echo wp_create_nonce("geogrow_find_new"); ?>'
				}, function(response) {
					$btn.prop('disabled', false).text(originalText);
					if (response.success) {
						alert(response.data.message || 'New pages found and added to cache.');
						location.reload();
					} else {
						alert('Error: ' + (response.data && response.data.message ? response.data.message : 'Failed to find new pages.'));
					}
				}).fail(function() {
					$btn.prop('disabled', false).text(originalText);
					alert('Error finding new pages. Please try again.');
				});
			});
			
			// Reset/Empty JSON button handler
			$('#geogrow-reset-json-btn').on('click', function(e) {
				e.preventDefault();
				$('#geogrow-reset-json-modal').show();
			});
			
			// Reset modal handlers
			$('#geogrow-reset-cancel').on('click', function() {
				$('#geogrow-reset-json-modal').hide();
			});
			
			// Close reset modal on overlay click
			$('#geogrow-reset-json-modal').on('click', function(e) {
				if ($(e.target).attr('id') === 'geogrow-reset-json-modal') {
					$(this).hide();
				}
			});
			
			// Post type tab functionality
			$('.geogrow-post-type-tab').on('click', function(e) {
				e.preventDefault();
				var postType = $(this).data('post-type');
				var tabId = '#tab-' + postType;
				
				// Update active tab
				$('.geogrow-post-type-tab').removeClass('nav-tab-active');
				$(this).addClass('nav-tab-active');
				
				// Show/hide tab content
				$('.geogrow-tab-content').hide();
				$(tabId).show();
			});
			
			// Request/Refresh schema buttons
			$(document).on('click', '.resolve-schema-btn:not(.disabled)', function(e) {
				e.preventDefault();
				console.log('[GEOGrow] Resolve schema button clicked');
				var $btn = $(this);
				
				// Check if button is actually disabled via HTML attribute
				if ($btn.prop('disabled')) {
					console.log('[GEOGrow] Button is disabled, ignoring click');
					return;
				}
				
				var brandId = $btn.data('brand-id');
				var pageUrl = $btn.data('page-url');
				var refresh = $btn.data('refresh') === 1 || $btn.data('refresh') === '1';
				var $btnText = $btn.find('.btn-text');
				var $spinner = $btn.find('.spinner');
				var originalText = $btnText.length ? $btnText.text() : $btn.text();
				
				console.log('[GEOGrow] Resolve params:', { brandId: brandId, pageUrl: pageUrl, refresh: refresh });
				
				// Show loading state
				$btn.prop('disabled', true);
				$btnText.text(refresh ? 'Refreshing...' : 'Requesting...');
				$spinner.css('visibility', 'visible').addClass('is-active');
				
				$.ajax({
					url: ajaxurl,
					type: 'POST',
					data: {
						action: 'geogrow_resolve_schema',
						nonce: '<?php echo wp_create_nonce("geogrow_resolve_schema"); ?>',
						brand_id: brandId,
						page_url: pageUrl,
						refresh: refresh ? '1' : '0'
					},
					timeout: 90000,
					success: function(response) {
						$btn.prop('disabled', false);
						$btnText.text(originalText);
						$spinner.css('visibility', 'hidden').removeClass('is-active');
						
					if (response.success) {
						alert('Schema ' + (refresh ? 'refreshed' : 'requested') + ' successfully!');
						// Preserve the active tab when reloading
						var currentHash = window.location.hash || '#tab-page';
						window.location.href = window.location.pathname + window.location.search + currentHash;
						} else {
							var errorMsg = response.data && response.data.message ? response.data.message : 'Unknown error';
							alert('Error: ' + errorMsg);
						}
					},
					error: function(xhr, status, error) {
						$btn.prop('disabled', false);
						$btnText.text(originalText);
						$spinner.css('visibility', 'hidden').removeClass('is-active');
						alert('Error: ' + (error || 'Request failed'));
					}
				});
			});
			
			// View JSON-LD button
			$(document).on('click', '.view-json-btn', function(e) {
				e.preventDefault();
				console.log('[GEOGrow] View JSON-LD button clicked');
				var $btn = $(this);
				var schemaJsonAttr = $btn.attr('data-schema-json');
				var schemaJson = $btn.data('schema-json');
				var pagePath = $btn.data('page-path') || 'Schema';
				
				console.log('[GEOGrow] Schema JSON attr:', schemaJsonAttr ? schemaJsonAttr.substring(0, 100) : 'null');
				console.log('[GEOGrow] Schema JSON data:', schemaJson);
				
				if (!schemaJson && !schemaJsonAttr) {
					alert('No schema data available.');
					return;
				}
				
				// Try to parse if it's a string
				var schemaObj = schemaJson;
				if (typeof schemaJsonAttr === 'string') {
					try {
						schemaObj = JSON.parse(schemaJsonAttr);
					} catch(e) {
						console.error('[GEOGrow] Failed to parse schema JSON:', e);
						schemaObj = schemaJson || schemaJsonAttr;
					}
				}
				
				var schemaStr = typeof schemaObj === 'string' ? schemaObj : JSON.stringify(schemaObj, null, 2);
				var modal = $('<div id="geogrow-view-json-modal" style="display: block; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.7); z-index: 100005;"><div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); background: white; padding: 20px; border-radius: 4px; max-width: 800px; width: 90%; max-height: 80vh; overflow: auto;"><h2>JSON-LD Schema: ' + $('<div>').text(pagePath).html() + '</h2><pre style="background: #f5f5f5; padding: 15px; overflow-x: auto; font-size: 12px; white-space: pre-wrap;">' + $('<div>').text(schemaStr).html() + '</pre><button type="button" class="button" style="margin-top: 15px;">Close</button></div></div>');
				
				$('body').append(modal);
				modal.find('button').on('click', function() {
					modal.remove();
				});
				modal.on('click', function(e) {
					if ($(e.target).attr('id') === 'geogrow-view-json-modal') {
						modal.remove();
					}
				});
			});
			
			// Edit Schema button (for pages)
			$(document).on('click', '.edit-schema-btn', function(e) {
				e.preventDefault();
				console.log('[GEOGrow] Edit Schema button clicked');
				var $btn = $(this);
				var schemaJson = $btn.data('schema-json');
				var pagePath = $btn.data('page-path');
				var pageType = $btn.data('page-type') || 'WebPage';
				var pageUrl = $btn.data('page-url');
				
				if (!schemaJson) {
					alert('No schema data available.');
					return;
				}
				
				// Try to find the WordPress post/page ID from the URL
				var pageId = null;
				if (pageUrl) {
					// Extract post ID from URL if possible, or we'll need to fetch it
					var urlMatch = pageUrl.match(/\/\?p=(\d+)/);
					if (urlMatch) {
						pageId = urlMatch[1];
					}
				}
				
				// If we have a page URL, try to redirect to the edit page
				if (pageUrl && pageUrl !== 'N/A' && pageUrl.indexOf('http') === 0) {
					// Try to get the post ID via AJAX
					$.ajax({
						url: ajaxurl,
						type: 'POST',
						data: {
							action: 'geogrow_get_post_id_from_url',
							nonce: '<?php echo wp_create_nonce("geogrow_get_post_id"); ?>',
							page_url: pageUrl
						},
						success: function(response) {
							if (response.success && response.data.post_id) {
								// Redirect to edit page
								var editUrl = '<?php echo admin_url("post.php"); ?>?post=' + response.data.post_id + '&action=edit';
								window.location.href = editUrl;
							} else {
								// Fallback: show modal with schema editor
								showSchemaEditorModal(schemaJson, pagePath, pageType, pageUrl);
							}
						},
						error: function() {
							// Fallback: show modal with schema editor
							showSchemaEditorModal(schemaJson, pagePath, pageType, pageUrl);
						}
					});
				} else {
					// Show modal editor
					showSchemaEditorModal(schemaJson, pagePath, pageType, pageUrl);
				}
			});
			
			// Edit Schema button (for products/services)
			$(document).on('click', '.edit-product-service-btn', function(e) {
				e.preventDefault();
				console.log('[GEOGrow] Edit Product/Service Schema button clicked');
				var $btn = $(this);
				var schemaJson = $btn.data('schema-json');
				var pagePath = $btn.data('page-path') || $btn.data('ps-name') || 'Product/Service';
				var pageType = $btn.data('page-type') || 'Service';
				var pageUrl = $btn.data('ps-url') || $btn.data('page-url');
				
				if (!schemaJson) {
					alert('No schema data available.');
					return;
				}
				
				// Try to find the WordPress post/page ID from the URL
				var pageId = null;
				if (pageUrl && pageUrl !== 'N/A') {
					// Extract post ID from URL if possible, or we'll need to fetch it
					var urlMatch = pageUrl.match(/\/\?p=(\d+)/);
					if (urlMatch) {
						pageId = urlMatch[1];
					}
				}
				
				// If we have a page URL, try to redirect to the edit page
				if (pageUrl && pageUrl !== 'N/A' && pageUrl.indexOf('http') === 0) {
					// Try to get the post ID via AJAX
					$.ajax({
						url: ajaxurl,
						type: 'POST',
						data: {
							action: 'geogrow_get_post_id_from_url',
							nonce: '<?php echo wp_create_nonce("geogrow_get_post_id"); ?>',
							page_url: pageUrl
						},
						success: function(response) {
							if (response.success && response.data.post_id) {
								// Redirect to edit page
								var editUrl = '<?php echo admin_url("post.php"); ?>?post=' + response.data.post_id + '&action=edit';
								window.location.href = editUrl;
							} else {
								// Fallback: show modal with schema editor
								showSchemaEditorModal(schemaJson, pagePath, pageType, pageUrl);
							}
						},
						error: function() {
							// Fallback: show modal with schema editor
							showSchemaEditorModal(schemaJson, pagePath, pageType, pageUrl);
						}
					});
				} else {
					// Show modal editor
					showSchemaEditorModal(schemaJson, pagePath, pageType, pageUrl);
				}
			});
			
			// Schema Editor Modal
			function showSchemaEditorModal(schemaJson, pagePath, pageType, pageUrl) {
				var schemaStr = typeof schemaJson === 'string' ? schemaJson : JSON.stringify(schemaJson, null, 2);
				
				var modal = $('<div id="geogrow-edit-schema-modal" style="display: block; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.7); z-index: 100005;"><div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); background: white; padding: 20px; border-radius: 4px; max-width: 900px; width: 90%; max-height: 85vh; overflow: auto;"><h2>Edit Schema: ' + $('<div>').text(pagePath || 'Schema').html() + '</h2><p style="font-size: 13px; color: #646970; margin-bottom: 15px;">Edit the JSON-LD schema below. Changes will be saved to the database.</p><textarea id="geogrow-schema-editor" style="width: 100%; height: 400px; font-family: monospace; font-size: 12px; padding: 10px; border: 1px solid #ddd; border-radius: 3px;">' + $('<div>').text(schemaStr).html() + '</textarea><div style="margin-top: 15px; text-align: right;"><button type="button" class="button button-secondary geogrow-cancel-edit" style="margin-right: 10px;">Cancel</button><button type="button" class="button button-primary geogrow-save-schema">Save Schema</button></div></div></div>');
				
				$('body').append(modal);
				
				// Cancel button
				modal.find('.geogrow-cancel-edit').on('click', function() {
					modal.remove();
				});
				
				// Save button
				modal.find('.geogrow-save-schema').on('click', function() {
					var $saveBtn = $(this);
					var editedSchema = modal.find('#geogrow-schema-editor').val();
					
					try {
						var parsedSchema = JSON.parse(editedSchema);
					} catch(e) {
						alert('Invalid JSON. Please check your syntax.');
						return;
					}
					
					$saveBtn.prop('disabled', true).text('Saving...');
					
					$.ajax({
						url: ajaxurl,
						type: 'POST',
						data: {
							action: 'geogrow_save_schema',
							nonce: '<?php echo wp_create_nonce("geogrow_save_schema"); ?>',
							page_path: pagePath,
							page_url: pageUrl,
							schema_json: editedSchema
						},
						success: function(response) {
							if (response.success) {
								alert('Schema saved successfully!');
								modal.remove();
								// Preserve tab on reload
								var currentHash = window.location.hash || '#tab-page';
								window.location.href = window.location.pathname + window.location.search + currentHash;
							} else {
								alert('Error: ' + (response.data && response.data.message ? response.data.message : 'Failed to save schema'));
								$saveBtn.prop('disabled', false).text('Save Schema');
							}
						},
						error: function() {
							alert('Error: Request failed');
							$saveBtn.prop('disabled', false).text('Save Schema');
						}
					});
				});
				
				// Close on background click
				modal.on('click', function(e) {
					if ($(e.target).attr('id') === 'geogrow-edit-schema-modal') {
						modal.remove();
					}
				});
			}
			
			// Create Schema button
			$(document).on('click', '.create-schema-btn:not(.disabled)', function(e) {
				e.preventDefault();
				console.log('[GEOGrow] Create Schema button clicked');
				var $btn = $(this);
				
				// Check if button is actually disabled via HTML attribute
				if ($btn.prop('disabled')) {
					console.log('[GEOGrow] Button is disabled, ignoring click');
					return;
				}
				
				var pagePath = $btn.data('page-path');
				var pageType = $btn.data('page-type') || 'WebPage';
				var pageUrl = $btn.data('page-url');
				
				alert('Create Schema functionality - Page:\n\nPath: ' + pagePath + '\nType: ' + pageType + '\n\nSchema editor coming soon. For now, use the page edit screen or Request button to generate schema.');
			});
			
			// Select All checkboxes
			$(document).on('change', '.geogrow-select-all, .geogrow-select-all-ps', function() {
				var postType = $(this).data('post-type');
				var isChecked = $(this).is(':checked');
				var checkboxClass = $(this).hasClass('geogrow-select-all-ps') ? '.geogrow-item-checkbox-ps' : '.geogrow-item-checkbox';
				$(this).closest('table').find('tbody ' + checkboxClass + '[data-post-type="' + postType + '"]').prop('checked', isChecked);
				updateBulkActionsVisibility();
			});
			
			// Individual checkbox change
			$(document).on('change', '.geogrow-item-checkbox, .geogrow-item-checkbox-ps', function() {
				updateBulkActionsVisibility();
			});
			
			// Show/hide page type selector based on bulk action selection
			$(document).on('change', '.geogrow-bulk-action-select, .geogrow-bulk-action-select-ps', function() {
				var $select = $(this);
				var postType = $select.data('post-type');
				var isPS = $select.hasClass('geogrow-bulk-action-select-ps');
				var action = $select.val();
				var pageTypeSelectId = isPS ? '#geogrow-page-type-select-ps-' + postType : '#geogrow-page-type-select-' + postType;
				var $pageTypeSelect = $(pageTypeSelectId);
				
				if (action === 'change-page-type') {
					$pageTypeSelect.show();
				} else {
					$pageTypeSelect.hide().val('');
				}
			});
			
			// Update bulk actions visibility
			function updateBulkActionsVisibility() {
				$('.geogrow-bulk-actions, .geogrow-bulk-actions-ps').each(function() {
					var postType = $(this).find('.geogrow-bulk-apply-btn, .geogrow-bulk-apply-ps-btn').data('post-type');
					var checkboxClass = $(this).hasClass('geogrow-bulk-actions-ps') ? '.geogrow-item-checkbox-ps' : '.geogrow-item-checkbox';
					var checked = $(this).closest('.geogrow-tab-content').find(checkboxClass + '[data-post-type="' + postType + '"]:checked').length;
					
					if (checked > 0) {
						$(this).show();
						$(this).find('.geogrow-selected-count, .geogrow-selected-count-ps').text(checked + ' item(s) selected');
					} else {
						$(this).hide();
					}
				});
			}
			
			// Bulk Apply button
			$(document).on('click', '.geogrow-bulk-apply-btn, .geogrow-bulk-apply-ps-btn', function(e) {
				e.preventDefault();
				var $btn = $(this);
				var postType = $btn.data('post-type');
				var isPS = $btn.hasClass('geogrow-bulk-apply-ps-btn');
				var action = isPS ? $('#geogrow-bulk-action-ps-' + postType).val() : $('#geogrow-bulk-action-' + postType).val();
				var checkboxClass = isPS ? '.geogrow-item-checkbox-ps' : '.geogrow-item-checkbox';
				
				if (!action) {
					alert('Please select an action.');
					return;
				}
				
				var checked = $btn.closest('.geogrow-tab-content').find(checkboxClass + '[data-post-type="' + postType + '"]:checked');
				if (checked.length === 0) {
					alert('Please select at least one item.');
					return;
				}
				
				var items = [];
				checked.each(function() {
					var item = {};
					if (isPS) {
						item.id = $(this).data('ps-id');
						item.url = $(this).data('ps-url');
					} else {
						item.path = $(this).data('page-path');
						item.url = $(this).data('page-url');
					}
					items.push(item);
				});
				
				if (action === 'change-page-type') {
					var pageTypeSelectId = isPS ? '#geogrow-page-type-select-ps-' + postType : '#geogrow-page-type-select-' + postType;
					var $pageTypeSelect = $(pageTypeSelectId);
					var newType = $pageTypeSelect.val();
					
					if (!newType) {
						alert('Please select a page type from the dropdown.');
						return;
					}
					
					$.ajax({
						url: ajaxurl,
						type: 'POST',
						data: {
							action: 'geogrow_bulk_action',
							nonce: '<?php echo wp_create_nonce("geogrow_bulk_action"); ?>',
							bulk_action: action,
							item_type: isPS ? 'products-services' : 'pages',
							post_type: postType,
							items: items,
							extra_data: { page_type: newType }
						},
						success: function(response) {
							if (response.success) {
								alert(response.data.message || 'Action completed successfully!');
								// Preserve the active tab when reloading
								var currentHash = window.location.hash || '#tab-' + postType;
								window.location.href = window.location.pathname + window.location.search + currentHash;
							} else {
								alert('Error: ' + (response.data && response.data.message ? response.data.message : 'Unknown error'));
							}
						},
						error: function() {
							alert('Error: Request failed');
						}
					});
				} else if (action === 'delete') {
					if (!confirm('Are you sure you want to delete ' + items.length + ' item(s)?')) {
						return;
					}
					
					$.ajax({
						url: ajaxurl,
						type: 'POST',
						data: {
							action: 'geogrow_bulk_action',
							nonce: '<?php echo wp_create_nonce("geogrow_bulk_action"); ?>',
							bulk_action: action,
							item_type: isPS ? 'products-services' : 'pages',
							post_type: postType,
							items: items
						},
						success: function(response) {
							if (response.success) {
								alert(response.data.message || 'Items deleted successfully!');
								// Preserve the active tab when reloading
								var currentHash = window.location.hash || '#tab-' + postType;
								window.location.href = window.location.pathname + window.location.search + currentHash;
							} else {
								alert('Error: ' + (response.data && response.data.message ? response.data.message : 'Unknown error'));
							}
						},
						error: function() {
							alert('Error: Request failed');
						}
					});
				}
			});
			
			// Page type editing modal
			$(document).on('click', '.page-type-cell', function(e) {
				e.stopPropagation();
				var $cell = $(this);
				var currentType = $cell.find('.page-type-display').text().trim();
				var itemType = $cell.data('item-type'); // 'page' or 'ps'
				var postType = $cell.data('post-type');
				var itemName = itemType === 'page' ? ($cell.data('page-path') || 'Page') : ($cell.data('ps-name') || 'Product/Service');
				
				// Page type options - organized by category
				var pageTypeOptions = [
					{value: 'WebPage', label: 'WebPage', category: 'Basic'},
					{value: 'AboutPage', label: 'AboutPage', category: 'Basic'},
					{value: 'ContactPage', label: 'ContactPage', category: 'Basic'},
					{value: 'FAQPage', label: 'FAQPage', category: 'Basic'},
					{value: 'ItemPage', label: 'ItemPage', category: 'Basic'},
					{value: 'CollectionPage', label: 'CollectionPage', category: 'Basic'},
					{value: 'ProfilePage', label: 'ProfilePage', category: 'Basic'},
					{value: 'SearchResultsPage', label: 'SearchResultsPage', category: 'Basic'},
					{value: 'Service', label: 'Service', category: 'Business'},
					{value: 'Product', label: 'Product', category: 'Business'},
					{value: 'Organization', label: 'Organization', category: 'Business'},
					{value: 'LocalBusiness', label: 'LocalBusiness', category: 'Business'},
					{value: 'Article', label: 'Article', category: 'Content'},
					{value: 'BlogPosting', label: 'BlogPosting', category: 'Content'},
					{value: 'NewsArticle', label: 'NewsArticle', category: 'Content'},
					{value: 'WebSite', label: 'WebSite', category: 'Basic'},
					{value: 'BreadcrumbList', label: 'BreadcrumbList', category: 'Navigation'},
					{value: 'VideoObject', label: 'VideoObject', category: 'Media'},
					{value: 'ImageObject', label: 'ImageObject', category: 'Media'},
					{value: 'Event', label: 'Event', category: 'Business'},
					{value: 'Place', label: 'Place', category: 'Business'},
					{value: 'Person', label: 'Person', category: 'Business'},
					{value: 'Review', label: 'Review', category: 'Content'},
					{value: 'Rating', label: 'Rating', category: 'Content'}
				];
				
				// Group by category
				var groupedOptions = {};
				pageTypeOptions.forEach(function(option) {
					if (!groupedOptions[option.category]) {
						groupedOptions[option.category] = [];
					}
					groupedOptions[option.category].push(option);
				});
				
				// Build select HTML with optgroups
				var selectHtml = '<select id="geogrow-page-type-modal-select" style="width: 100%; padding: 8px; font-size: 14px; margin-bottom: 15px;">';
				Object.keys(groupedOptions).sort().forEach(function(category) {
					selectHtml += '<optgroup label="' + $('<div>').text(category).html() + '">';
					groupedOptions[category].forEach(function(option) {
						var selected = option.value === currentType ? ' selected' : '';
						selectHtml += '<option value="' + $('<div>').text(option.value).html() + '"' + selected + '>' + $('<div>').text(option.label).html() + '</option>';
					});
					selectHtml += '</optgroup>';
				});
				selectHtml += '</select>';
				
				// Create modal
				var modal = $('<div id="geogrow-page-type-modal" style="display: block; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.7); z-index: 100006;"><div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); background: white; padding: 25px; border-radius: 4px; max-width: 500px; width: 90%; box-shadow: 0 2px 10px rgba(0,0,0,0.2);"><h2 style="margin-top: 0; margin-bottom: 15px;">Edit Page Type</h2><p style="font-size: 13px; color: #646970; margin-bottom: 15px;">Select a new page type for: <strong>' + $('<div>').text(itemName).html() + '</strong></p><label for="geogrow-page-type-modal-select" style="display: block; margin-bottom: 8px; font-weight: 600;">Page Type:</label>' + selectHtml + '<div style="margin-top: 20px; text-align: right;"><button type="button" class="button button-secondary geogrow-cancel-page-type" style="margin-right: 10px;">Cancel</button><button type="button" class="button button-primary geogrow-save-page-type">Save</button></div></div></div>');
				
				$('body').append(modal);
				
				// Focus the select
				modal.find('select').focus();
				
				// Cancel button
				modal.find('.geogrow-cancel-page-type').on('click', function() {
					modal.remove();
				});
				
				// Save button
				modal.find('.geogrow-save-page-type').on('click', function() {
					var $saveBtn = $(this);
					var newType = modal.find('#geogrow-page-type-modal-select').val();
					
					if (newType === currentType) {
						modal.remove();
						return;
					}
					
					$saveBtn.prop('disabled', true).text('Saving...');
					
					var data = {
						action: 'geogrow_update_page_type',
						nonce: '<?php echo wp_create_nonce("geogrow_update_page_type"); ?>',
						post_type: postType,
						new_page_type: newType
					};
					
					if (itemType === 'page') {
						data.item_type = 'pages';
						data.page_path = $cell.data('page-path');
						data.page_url = $cell.data('page-url');
					} else {
						data.item_type = 'products-services';
						data.ps_id = $cell.data('ps-id');
						data.ps_name = $cell.data('ps-name');
						data.ps_url = $cell.data('ps-url');
					}
					
					$.ajax({
						url: ajaxurl,
						type: 'POST',
						data: data,
						success: function(response) {
							if (response.success) {
								$cell.find('.page-type-display').text(newType);
								modal.remove();
								// Update data attribute
								$cell.attr('data-page-type', newType);
							} else {
								alert('Error: ' + (response.data && response.data.message ? response.data.message : 'Failed to update page type'));
								$saveBtn.prop('disabled', false).text('Save');
							}
						},
						error: function() {
							alert('Error: Request failed');
							$saveBtn.prop('disabled', false).text('Save');
						}
					});
				});
				
				// Close on background click
				modal.on('click', function(e) {
					if ($(e.target).attr('id') === 'geogrow-page-type-modal') {
						modal.remove();
					}
				});
				
				// Close on Escape key
				$(document).on('keydown.geogrow-page-type-modal', function(e) {
					if (e.keyCode === 27) { // Escape
						modal.remove();
						$(document).off('keydown.geogrow-page-type-modal');
					}
				});
			});
			
			console.log('[GEOGrow] All handlers initialized');
			}); // End document.ready
		} // End initGEOGrowScripts function
		</script>
		<?php
	}

	// Find new pages/posts in WordPress that aren't in the cache
	private function find_new_pages() {
		$current_brand_id = get_option('geogrow_ai_current_brand_id', '');
		if (empty($current_brand_id)) {
			return ['ok' => false, 'message' => 'Brand ID not found. Please test your API connection first.'];
		}
		
		// Get selected post types from settings
		$selected_post_types = get_option('geogrow_ai_schema_editor_post_types', array('page', 'post'));
		if (empty($selected_post_types)) {
			return ['ok' => false, 'message' => 'No post types selected. Please configure Schema Editor Post Types in Setup.'];
		}
		
		// Get existing cached pages
		$cached_core_pages = get_option('geogrow_ai_core_pages_cache', []);
		$existing_paths = [];
		$existing_urls = [];
		
		if (isset($cached_core_pages[$current_brand_id]['core_pages'])) {
			foreach ($cached_core_pages[$current_brand_id]['core_pages'] as $page) {
				if (!empty($page['path'])) {
					$existing_paths[] = $page['path'];
				}
				if (!empty($page['url'])) {
					$existing_urls[] = $page['url'];
				}
			}
		}
		
		// Find all posts/pages of selected post types
		$new_pages = [];
		foreach ($selected_post_types as $post_type) {
			$posts = get_posts(array(
				'post_type' => $post_type,
				'post_status' => 'publish',
				'numberposts' => -1,
				'fields' => 'ids'
			));
			
			foreach ($posts as $post_id) {
				$permalink = get_permalink($post_id);
				$path = parse_url($permalink, PHP_URL_PATH);
				$path = rtrim($path, '/');
				if ($path === '') {
					$path = '/';
				}
				if ($path[0] !== '/') {
					$path = '/' . $path;
				}
				
				// Check if this page is already in cache
				$normalized_path = rtrim($path, '/');
				$normalized_url = rtrim($permalink, '/');
				
				$is_new = true;
				foreach ($existing_paths as $existing_path) {
					if (rtrim($existing_path, '/') === $normalized_path) {
						$is_new = false;
						break;
					}
				}
				if ($is_new) {
					foreach ($existing_urls as $existing_url) {
						if (rtrim($existing_url, '/') === $normalized_url) {
							$is_new = false;
							break;
						}
					}
				}
				
				if ($is_new) {
					$post_type_obj = get_post_type_object($post_type);
					$new_pages[] = array(
						'path' => $path,
						'url' => $permalink,
						'post_type' => $post_type,
						'post_type_label' => $post_type_obj ? $post_type_obj->label : $post_type,
						'post_id' => $post_id,
						'title' => get_the_title($post_id)
					);
				}
			}
		}
		
		if (empty($new_pages)) {
			return ['ok' => true, 'message' => 'No new pages found. All pages are already synced.'];
		}
		
		// Add new pages to cache (without schema initially)
		if (!isset($cached_core_pages[$current_brand_id])) {
			$cached_core_pages[$current_brand_id] = array(
				'brand_id' => $current_brand_id,
				'brand_name' => 'Brand',
				'core_pages' => array(),
				'count' => 0
			);
		}
		
		foreach ($new_pages as $new_page) {
			$cached_core_pages[$current_brand_id]['core_pages'][] = array(
				'path' => $new_page['path'],
				'url' => $new_page['url'],
				'page_type' => 'WebPage',
				'jsonld' => null,
				'post_type' => $new_page['post_type'],
				'title' => $new_page['title'],
				'last_updated' => null
			);
		}
		
		$cached_core_pages[$current_brand_id]['count'] = count($cached_core_pages[$current_brand_id]['core_pages']);
		update_option('geogrow_ai_core_pages_cache', $cached_core_pages);
		
		return ['ok' => true, 'message' => 'Found ' . count($new_pages) . ' new page(s). They have been added to the cache. Use "Update All" to fetch their schemas from the API.'];
	}

	// Sync JSON data from API
	private function sync_json_from_api() {
		$api_key = get_option('geogrow_ai_geogrow_api_key', '');
		if (empty($api_key)) {
			return ['ok' => false, 'message' => 'GEOGrow API key is not configured. Please set it in Setup.'];
		}

		$base_url = $this->get_geogrow_api_base();
		$synced_data = [];

		// Get current brand ID (from API test)
		$current_brand_id = get_option('geogrow_ai_current_brand_id', '');
		
		if (empty($current_brand_id)) {
			return ['ok' => false, 'message' => 'Brand ID not found. Please test your API connection in Setup first to identify your brand.'];
		}
		
		// Log the sync attempt for debugging
		error_log('[GEOGrow AI] Starting sync_json_from_api - Brand ID: ' . $current_brand_id . ', API Base: ' . $base_url);

		// Fetch core pages with schema for the current brand only
		$all_core_pages = [];
		$global_schemas = [];
		$all_products_services = [];

		// Consolidated endpoint: POST /api/v1/schema with action in body
		$core_pages_url = $base_url . '/schema';
		$request_body = json_encode(array(
			'action' => 'pages'
		));
		
		error_log('[GEOGrow AI] Making API request to: ' . $core_pages_url);
		error_log('[GEOGrow AI] Request body: ' . $request_body);
		
		$core_pages_response = wp_remote_post($core_pages_url, array(
			'timeout' => 15,
			'headers' => array(
				'X-API-Key' => $api_key,
				'Accept' => 'application/json',
				'Content-Type' => 'application/json',
			),
			'body' => $request_body,
		));

		if (is_wp_error($core_pages_response)) {
			return ['ok' => false, 'message' => 'Error fetching pages: ' . $core_pages_response->get_error_message()];
		}

		$code = wp_remote_retrieve_response_code($core_pages_response);
		if ($code === 200) {
			$core_pages_body = wp_remote_retrieve_body($core_pages_response);
			$core_pages_data = json_decode($core_pages_body, true);
			
			if ($core_pages_data && isset($core_pages_data['success']) && $core_pages_data['success']) {
				// Store global schema for this brand
				if (isset($core_pages_data['global_schema'])) {
					$global_schemas[$current_brand_id] = $core_pages_data['global_schema'];
				}

				// Get existing cache to preserve last_updated timestamps
				$existing_cache = get_option('geogrow_ai_core_pages_cache', []);
				$existing_pages = isset($existing_cache[$current_brand_id]['core_pages']) 
					? $existing_cache[$current_brand_id]['core_pages'] 
					: [];

				// Store core pages - merge with existing cache to preserve last_updated
				if (isset($core_pages_data['core_pages'])) {
					// Process each page - use jsonld_string if jsonld is not set (parse from string)
					$processed_pages = array();
					foreach ($core_pages_data['core_pages'] as $page) {
						// If jsonld_string exists but jsonld doesn't, parse it
						if (empty($page['jsonld']) && !empty($page['jsonld_string'])) {
							$parsed_jsonld = json_decode($page['jsonld_string'], true);
							if ($parsed_jsonld !== null) {
								$page['jsonld'] = $parsed_jsonld;
							}
						}
						
						// Merge with existing page data to preserve last_updated timestamp
						$page_path = $page['path'] ?? '';
						$page_url = $page['url'] ?? '';
						$found_existing = false;
						
						foreach ($existing_pages as $existing_page) {
							$existing_path = $existing_page['path'] ?? '';
							$existing_url = $existing_page['url'] ?? '';
							
							// Match by path or URL
							if (($page_path && $existing_path === $page_path) || 
							    ($page_url && $existing_url === $page_url)) {
								// Preserve last_updated from existing cache if it exists
								if (isset($existing_page['last_updated'])) {
									$page['last_updated'] = $existing_page['last_updated'];
								}
								$found_existing = true;
								break;
							}
						}
						
						$processed_pages[] = $page;
					}
					
					$all_core_pages[$current_brand_id] = array(
						'brand_id' => $core_pages_data['brand_id'] ?? $current_brand_id,
						'brand_name' => $core_pages_data['brand_name'] ?? 'Unknown',
						'core_pages' => $processed_pages,
						'count' => $core_pages_data['count'] ?? count($processed_pages),
						'timestamp' => $core_pages_data['timestamp'] ?? gmdate('c'),
					);
				}

				// Store products/services - process jsonld_string if jsonld is not set
				if (isset($core_pages_data['products_services'])) {
					$processed_products_services = array();
					foreach ($core_pages_data['products_services'] as $ps) {
						// If jsonld_string exists but jsonld doesn't, parse it
						if (empty($ps['jsonld']) && !empty($ps['jsonld_string'])) {
							$parsed_jsonld = json_decode($ps['jsonld_string'], true);
							if ($parsed_jsonld !== null) {
								$ps['jsonld'] = $parsed_jsonld;
							}
						}
						$processed_products_services[] = $ps;
					}
					
					$all_products_services[$current_brand_id] = array(
						'brand_id' => $core_pages_data['brand_id'] ?? $current_brand_id,
						'brand_name' => $core_pages_data['brand_name'] ?? 'Unknown',
						'products_services' => $processed_products_services,
						'count' => $core_pages_data['products_services_count'] ?? count($processed_products_services),
						'timestamp' => $core_pages_data['timestamp'] ?? gmdate('c'),
					);
				}

				$synced_data['core_pages'][$current_brand_id] = $core_pages_data;
			} else {
				return ['ok' => false, 'message' => 'Invalid response format from API.'];
			}
		} else {
			$body = wp_remote_retrieve_body($core_pages_response);
			$error_details = '';
			
			error_log('[GEOGrow AI] API request failed - HTTP Code: ' . $code);
			error_log('[GEOGrow AI] Response body: ' . substr($body, 0, 500));
			
			// Try to parse error response
			$error_data = json_decode($body, true);
			if ($error_data && isset($error_data['error'])) {
				if (isset($error_data['error']['message'])) {
					$error_details = $error_data['error']['message'];
				} elseif (isset($error_data['error']['code'])) {
					$error_details = 'Error code: ' . $error_data['error']['code'];
				}
			}
			
			if (empty($error_details)) {
				$error_details = substr($body, 0, 200);
			}
			
			// Add helpful message for 404 errors
			$helpful_message = '';
			if ($code === 404) {
				$helpful_message = ' The API endpoint may not exist or your brand ID (' . esc_html($current_brand_id) . ') may be invalid. ';
				$helpful_message .= 'Please go to <a href="' . admin_url('admin.php?page=geogrow-ai&subpage=setup') . '">Setup</a> and test your API connection again to verify your brand ID is still valid.';
			} elseif ($code === 401 || $code === 403) {
				$helpful_message = ' Your API key may be invalid or expired. Please verify your API key in <a href="' . admin_url('admin.php?page=geogrow-ai&subpage=setup') . '">Setup</a>.';
			}
			
			return ['ok' => false, 'message' => 'Failed to fetch pages: HTTP ' . $code . ' - ' . $error_details . $helpful_message];
		}

		// Store aggregated data
		$sync_successful = false;
		if (!empty($all_core_pages)) {
			update_option('geogrow_ai_core_pages_cache', $all_core_pages);
			$sync_successful = true;
		}
		if (!empty($global_schemas)) {
			update_option('geogrow_ai_global_schema_cache', $global_schemas);
			$sync_successful = true;
		}
		if (!empty($all_products_services)) {
			update_option('geogrow_ai_products_services_cache', $all_products_services);
			$sync_successful = true;
		}
		
		// Update last sync timestamp whenever sync is successful
		if ($sync_successful) {
			update_option('geogrow_ai_last_json_sync', time());
		}
		
		// Clear and refresh available pages cache
		delete_transient('geogrow_ai_available_pages_cache');
		
		// Also update available pages cache with the synced data
		if (!empty($all_core_pages)) {
			set_transient('geogrow_ai_available_pages_cache', $all_core_pages, HOUR_IN_SECONDS);
		}
		
		$page_count = isset($all_core_pages[$current_brand_id]) ? $all_core_pages[$current_brand_id]['count'] : 0;
		$ps_count = isset($all_products_services[$current_brand_id]) ? $all_products_services[$current_brand_id]['count'] : 0;
		
		$message = sprintf('Successfully synced %d page(s)', $page_count);
		if ($ps_count > 0) {
			$message .= sprintf(' and %d product/service schema(s)', $ps_count);
		}
		$message .= sprintf(' for brand %s.', $current_brand_id);
		
		return [
			'ok' => true,
			'message' => $message,
			'data' => $synced_data
		];
	}

	// Make API call to GEOGrow
	private function geogrow_api_call($endpoint, $method = 'GET', $data = array()) {
		$api_key = get_option('geogrow_ai_geogrow_api_key', '');
		if (!$api_key) {
			return new WP_Error('geogrow_missing_key', 'GEOGrow API key is not configured.');
		}

		$base_url = $this->get_geogrow_api_base();
		$url = $base_url . $endpoint;

		$args = array(
			'timeout' => 15,
			'headers' => array(
				'X-API-Key' => $api_key,
				'Accept' => 'application/json',
				'Content-Type' => 'application/json',
			),
		);

		if ($method === 'POST' && !empty($data)) {
			$args['body'] = json_encode($data);
		}

		$response = wp_remote_request($url, $args);

		if (is_wp_error($response)) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code($response);
		$body = wp_remote_retrieve_body($response);

		if ($code < 200 || $code >= 300) {
			return new WP_Error('geogrow_http', 'GEOGrow API error: HTTP ' . $code . ' - ' . substr($body, 0, 300));
		}

		$json = json_decode($body, true);
		if (json_last_error() !== JSON_ERROR_NONE) {
			return new WP_Error('geogrow_json', 'Invalid JSON returned from GEOGrow: ' . json_last_error_msg());
		}

		return $json;
	}

	// Fetch AI response from OpenAI API
	private function fetch_openai_response($query) {
		$api_key = get_option('geogrow_ai_api_key', '');
		if (!$api_key) {
			return "I couldn't find a direct answer. Please refine your question.";
		}

		$url = "https://api.openai.com/v1/completions";
		$data = [
			"model" => "gpt-4",
			"prompt" => $query,
			"max_tokens" => 150
		];

		$args = [
			"body" => json_encode($data),
			"headers" => [
				"Authorization" => "Bearer " . $api_key,
				"Content-Type" => "application/json"
			],
			"timeout" => 10
		];

		$response = wp_remote_post($url, $args);
		if (is_wp_error($response)) {
			return "I couldn't process your request at the moment.";
		}

		$body = json_decode(wp_remote_retrieve_body($response), true);
		return $body['choices'][0]['text'] ?? "I'm not sure, but I can try again!";
	}

	// Function to save chat logs in the database
	private function save_chat_log($user_query, $bot_response) {
		global $wpdb;
		$table_name = $wpdb->prefix . "geogrow_ai_chat_log";

		$wpdb->insert(
			$table_name,
			array(
				'user_id'      => get_current_user_id(),
				'user_query'   => $user_query,
				'bot_response' => wpautop($this->make_links_clickable($bot_response)),
			),
			array('%d', '%s', '%s')
		);

		if ($wpdb->last_error) {
			error_log("❌ ERROR: Chat log failed to save - " . $wpdb->last_error);
		} else {
			error_log("✅ Chat log saved successfully.");
		}
	}

	// Function to convert URLs into clickable links
	private function make_links_clickable($text) {
		return preg_replace(
			'~(https?://[^\s]+)~i',
			'<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>',
			$text
		);
	}

	// Handle Find New Pages via AJAX
	public function handle_find_new_pages() {
		check_ajax_referer('geogrow_find_new', 'nonce');
		
		if (!current_user_can('manage_options')) {
			wp_send_json_error(['message' => 'Unauthorized']);
		}
		
		$result = $this->find_new_pages();
		if ($result['ok']) {
			wp_send_json_success(['message' => $result['message']]);
		} else {
			wp_send_json_error(['message' => $result['message']]);
		}
	}
	
	// Handle Bulk Actions via AJAX
	public function handle_bulk_action() {
		check_ajax_referer('geogrow_bulk_action', 'nonce');
		
		if (!current_user_can('manage_options')) {
			wp_send_json_error(['message' => 'Unauthorized']);
		}
		
		$action = sanitize_text_field($_POST['bulk_action'] ?? '');
		$items = $_POST['items'] ?? [];
		$item_type = sanitize_text_field($_POST['item_type'] ?? '');
		$post_type = sanitize_text_field($_POST['post_type'] ?? '');
		$extra_data = $_POST['extra_data'] ?? [];
		
		if (empty($action) || empty($items) || !is_array($items)) {
			wp_send_json_error(['message' => 'Invalid request']);
		}
		
		$current_brand_id = get_option('geogrow_ai_current_brand_id', '');
		if (empty($current_brand_id)) {
			wp_send_json_error(['message' => 'Brand ID not found']);
		}
		
		$cached_core_pages = get_option('geogrow_ai_core_pages_cache', []);
		$cached_products_services = get_option('geogrow_ai_products_services_cache', []);
		
		$updated = 0;
		$deleted = 0;
		
		if ($action === 'delete') {
			if ($item_type === 'pages') {
				if (isset($cached_core_pages[$current_brand_id]['core_pages'])) {
					$pages = &$cached_core_pages[$current_brand_id]['core_pages'];
					foreach ($items as $item) {
						$path = $item['path'] ?? '';
						$url = $item['url'] ?? '';
						foreach ($pages as $key => $page) {
							if (($path && ($page['path'] ?? '') === $path) || ($url && ($page['url'] ?? '') === $url)) {
								unset($pages[$key]);
								$deleted++;
								break;
							}
						}
					}
					$pages = array_values($pages); // Re-index array
					$cached_core_pages[$current_brand_id]['count'] = count($pages);
					update_option('geogrow_ai_core_pages_cache', $cached_core_pages);
				}
			} elseif ($item_type === 'products-services') {
				if (isset($cached_products_services[$current_brand_id]['products_services'])) {
					$ps_items = &$cached_products_services[$current_brand_id]['products_services'];
					foreach ($items as $item) {
						$ps_id = $item['id'] ?? '';
						$ps_url = $item['url'] ?? '';
						foreach ($ps_items as $key => $ps) {
							if (($ps_id && ($ps['id'] ?? '') === $ps_id) || ($ps_url && ($ps['url'] ?? '') === $ps_url)) {
								unset($ps_items[$key]);
								$deleted++;
								break;
							}
						}
					}
					$ps_items = array_values($ps_items); // Re-index array
					$cached_products_services[$current_brand_id]['count'] = count($ps_items);
					update_option('geogrow_ai_products_services_cache', $cached_products_services);
				}
			}
			wp_send_json_success(['message' => "Successfully deleted {$deleted} item(s)."]);
		} elseif ($action === 'change-page-type') {
			$new_page_type = sanitize_text_field($extra_data['page_type'] ?? '');
			if (empty($new_page_type)) {
				wp_send_json_error(['message' => 'Page type is required']);
			}
			
			if ($item_type === 'pages') {
				if (isset($cached_core_pages[$current_brand_id]['core_pages'])) {
					$pages = &$cached_core_pages[$current_brand_id]['core_pages'];
					foreach ($items as $item) {
						$path = $item['path'] ?? '';
						$url = $item['url'] ?? '';
						foreach ($pages as $key => &$page) {
							if (($path && ($page['path'] ?? '') === $path) || ($url && ($page['url'] ?? '') === $url)) {
								$page['page_type'] = $new_page_type;
								$updated++;
								break;
							}
						}
					}
					update_option('geogrow_ai_core_pages_cache', $cached_core_pages);
				}
			} elseif ($item_type === 'products-services') {
				if (isset($cached_products_services[$current_brand_id]['products_services'])) {
					$ps_items = &$cached_products_services[$current_brand_id]['products_services'];
					foreach ($items as $item) {
						$ps_id = $item['id'] ?? '';
						$ps_url = $item['url'] ?? '';
						foreach ($ps_items as $key => &$ps) {
							if (($ps_id && ($ps['id'] ?? '') === $ps_id) || ($ps_url && ($ps['url'] ?? '') === $ps_url)) {
								$ps['page_type'] = $new_page_type;
								$updated++;
								break;
							}
						}
					}
					update_option('geogrow_ai_products_services_cache', $cached_products_services);
				}
			}
			wp_send_json_success(['message' => "Successfully updated page type for {$updated} item(s) to {$new_page_type}."]);
		} else {
			wp_send_json_error(['message' => 'Unknown action']);
		}
	}

	// Handle resolve schema (Request/Refresh) via AJAX
	public function handle_resolve_schema() {
		try {
			error_log('[GEOGrow AI] handle_resolve_schema() called');
			error_log('[GEOGrow AI] POST data: ' . print_r($_POST, true));
			
			check_ajax_referer('geogrow_resolve_schema', 'nonce');

			if (!current_user_can('manage_options')) {
				error_log('[GEOGrow AI] Unauthorized access attempt');
				wp_send_json_error(['message' => 'Unauthorized']);
			}

			$brand_id = sanitize_text_field($_POST['brand_id'] ?? '');
			$page_url = sanitize_text_field($_POST['page_url'] ?? '');
			$refresh = !empty($_POST['refresh']);
			$page_type = sanitize_text_field($_POST['page_type'] ?? '');

			// Convert relative URL to absolute if needed
			if (!empty($page_url)) {
				// If it's a relative path (starts with / but not //), convert to absolute
				if (strpos($page_url, '/') === 0 && strpos($page_url, '//') !== 0) {
					$page_url = home_url($page_url);
				} elseif (!preg_match('#^https?://#', $page_url)) {
					// Not a full URL, try to construct from it
					$page_url = home_url($page_url);
				}
			}
			
			$page_url = esc_url_raw($page_url);

			error_log('[GEOGrow AI] Request parameters: ' . print_r([
				'brand_id' => $brand_id,
				'page_url' => $page_url,
				'page_type' => $page_type ?: 'not provided',
				'refresh' => $refresh ? 'true' : 'false'
			], true));

			if (empty($brand_id) || empty($page_url)) {
				error_log('[GEOGrow AI] Missing required parameters - brand_id: ' . ($brand_id ? 'set' : 'empty') . ', page_url: ' . ($page_url ? 'set' : 'empty'));
				wp_send_json_error(['message' => 'Brand ID and page URL are required']);
			}

			$api_key = get_option('geogrow_ai_geogrow_api_key', '');
			if (empty($api_key)) {
				error_log('[GEOGrow AI] API key not configured');
				wp_send_json_error(['message' => 'GEOGrow API key is not configured.']);
			}

			$base_url = $this->get_geogrow_api_base();
			$is_local = get_option('geogrow_ai_is_local', '0') === '1';
			error_log('[GEOGrow AI] Testing mode: ' . ($is_local ? 'enabled (localhost:3000)' : 'disabled (api.geogrow.ai)'));
			error_log('[GEOGrow AI] API Base URL: ' . $base_url);
			
			// Consolidated endpoint: POST /api/v1/schema with action in body
			$resolve_url = $base_url . '/schema';
			
			// Request body: action, page_url, refresh, and optionally page_type
			$request_body = array(
				'action' => 'resolve',
				'page_url' => $page_url,
				'refresh' => $refresh ? '1' : '0'
			);
			
			// Add page_type if provided (for Request, not Refresh)
			if (!empty($page_type) && !$refresh) {
				$request_body['page_type'] = $page_type;
			}

			error_log('[GEOGrow AI] Making API request to: ' . $resolve_url);
			error_log('[GEOGrow AI] Request method: POST, Timeout: 90s');
			error_log('[GEOGrow AI] Request body: ' . print_r($request_body, true));
			error_log('[GEOGrow AI] API Key present: ' . (!empty($api_key) ? 'Yes' : 'No'));

			$response = wp_remote_post($resolve_url, array(
				'timeout' => 90,
				'headers' => array(
					'X-API-Key' => $api_key,
					'Accept' => 'application/json',
					'Content-Type' => 'application/json',
				),
				'body' => json_encode($request_body),
			));

			if (is_wp_error($response)) {
				error_log('[GEOGrow AI] API request error: ' . $response->get_error_message());
				wp_send_json_error(['message' => 'API error: ' . $response->get_error_message()]);
			}

			$code = wp_remote_retrieve_response_code($response);
			$body = wp_remote_retrieve_body($response);
			$data = json_decode($body, true);

			error_log('[GEOGrow AI] API Response - HTTP Code: ' . $code);
			error_log('[GEOGrow AI] API Response Body (first 500 chars): ' . substr($body, 0, 500));

			if ($code !== 200) {
				$error_msg = isset($data['error']) ? $data['error'] : 'HTTP ' . $code;
				error_log('[GEOGrow AI] API returned error: ' . $error_msg);
				wp_send_json_error(['message' => $error_msg]);
			}

			if (empty($data['success']) || empty($data['jsonld'])) {
				error_log('[GEOGrow AI] Invalid API response - success: ' . (isset($data['success']) ? ($data['success'] ? 'true' : 'false') : 'not set') . ', has jsonld: ' . (isset($data['jsonld']) ? 'yes' : 'no'));
				wp_send_json_error(['message' => 'Invalid response from API']);
			}

			error_log('[GEOGrow AI] API response valid - success: true, has jsonld: yes');
			error_log('[GEOGrow AI] Response data keys: ' . implode(', ', array_keys($data)));

			// Update local cache with resolved page
			$path = isset($data['path']) ? $data['path'] : parse_url($page_url, PHP_URL_PATH);
			if (empty($path) || $path === '/') {
				$path = '/';
			} elseif ($path[0] !== '/') {
				$path = '/' . $path;
			}

			error_log('[GEOGrow AI] Normalized path: ' . $path);

			$cached_core_pages = get_option('geogrow_ai_core_pages_cache', []);
			$current_time = current_time('timestamp');
			error_log('[GEOGrow AI] Current timestamp: ' . $current_time . ' (' . date('Y-m-d H:i:s', $current_time) . ')');
			
			if (isset($cached_core_pages[$brand_id])) {
				error_log('[GEOGrow AI] Found brand in cache, searching for page...');
				$found = false;
				foreach ($cached_core_pages[$brand_id]['core_pages'] as $idx => $page) {
					if (($page['path'] ?? '') === $path || ($page['url'] ?? '') === $page_url) {
						error_log('[GEOGrow AI] Found existing page at index ' . $idx . ', updating...');
						$cached_core_pages[$brand_id]['core_pages'][$idx]['jsonld'] = $data['jsonld'];
						$cached_core_pages[$brand_id]['core_pages'][$idx]['page_type'] = $data['page_type'] ?? ($page['page_type'] ?? 'WebPage');
						$cached_core_pages[$brand_id]['core_pages'][$idx]['last_updated'] = $current_time;
						$found = true;
						break;
					}
				}
				if (!$found) {
					error_log('[GEOGrow AI] Page not found in cache, adding new entry...');
					$cached_core_pages[$brand_id]['core_pages'][] = array(
						'path' => $path,
						'url' => $page_url,
						'page_type' => $data['page_type'] ?? 'WebPage',
						'jsonld' => $data['jsonld'],
						'last_updated' => $current_time,
					);
					$cached_core_pages[$brand_id]['count'] = count($cached_core_pages[$brand_id]['core_pages']);
					error_log('[GEOGrow AI] New page added. Total pages for brand: ' . $cached_core_pages[$brand_id]['count']);
				}
				update_option('geogrow_ai_core_pages_cache', $cached_core_pages);
				error_log('[GEOGrow AI] Cache updated successfully');
			} else {
				error_log('[GEOGrow AI] WARNING: Brand ID not found in cache: ' . $brand_id);
			}

			$response_data = array(
				'message' => $data['added'] ?? false ? 'Schema generated and saved.' : ($data['refreshed'] ?? false ? 'Schema refreshed.' : 'Schema retrieved.'),
				'jsonld' => $data['jsonld'],
				'path' => $path,
				'page_type' => $data['page_type'] ?? 'WebPage',
				'added' => $data['added'] ?? false,
				'refreshed' => $data['refreshed'] ?? false,
			);
			
			error_log('[GEOGrow AI] Sending success response: ' . json_encode($response_data));
			wp_send_json_success($response_data);
		} catch (Exception $e) {
			error_log('[GEOGrow AI] EXCEPTION in handle_resolve_schema: ' . $e->getMessage());
			error_log('[GEOGrow AI] Exception trace: ' . $e->getTraceAsString());
			wp_send_json_error(['message' => 'Internal error: ' . $e->getMessage()]);
		} catch (Error $e) {
			error_log('[GEOGrow AI] FATAL ERROR in handle_resolve_schema: ' . $e->getMessage());
			error_log('[GEOGrow AI] Error trace: ' . $e->getTraceAsString());
			wp_send_json_error(['message' => 'Fatal error: ' . $e->getMessage()]);
		}
	}

	// Handle saving schema via AJAX
	public function handle_save_schema() {
		check_ajax_referer('geogrow_save_schema', 'nonce');

		if (!current_user_can('manage_options')) {
			wp_send_json_error(['message' => 'Unauthorized']);
		}

		$page_path = sanitize_text_field($_POST['page_path'] ?? '');
		$page_type = sanitize_text_field($_POST['page_type'] ?? '');
		$page_url = sanitize_text_field($_POST['page_url'] ?? '');
		$schema_json = wp_unslash($_POST['schema_json'] ?? '');

		if (empty($page_path) || empty($schema_json)) {
			wp_send_json_error(['message' => 'Missing required fields']);
		}

		// Validate JSON
		$schema_data = json_decode($schema_json, true);
		if (json_last_error() !== JSON_ERROR_NONE) {
			wp_send_json_error(['message' => 'Invalid JSON: ' . json_last_error_msg()]);
		}
		
		// Update @type in schema if page_type is provided
		if (!empty($page_type) && is_array($schema_data)) {
			$schema_data['@type'] = $page_type;
		}

		// Get current brand ID
		$current_brand_id = get_option('geogrow_ai_current_brand_id', '');
		if (empty($current_brand_id)) {
			wp_send_json_error(['message' => 'Brand ID not found. Please test your API connection first.']);
		}

		// Handle global schema differently
		if ($page_path === '__global__') {
			// Update global schema cache
			$cached_global = get_option('geogrow_ai_global_schema_cache', []);
			$cached_global[$current_brand_id] = $schema_data;
			update_option('geogrow_ai_global_schema_cache', $cached_global);
			
			// TODO: Add API endpoint for updating global schema if available
			// For now, just save locally
			wp_send_json_success(['message' => 'Global schema saved successfully to local cache.']);
			return;
		}

		// Save to GEOGrow API using consolidated schema endpoint
		$api_key = get_option('geogrow_ai_geogrow_api_key', '');
		$base_url = $this->get_geogrow_api_base();
		$save_url = $base_url . '/schema';
		
		// POST the schema to the API with action in body
		$api_response = wp_remote_post($save_url, array(
			'timeout' => 15,
			'headers' => array(
				'X-API-Key' => $api_key,
				'Accept' => 'application/json',
				'Content-Type' => 'application/json',
			),
			'body' => json_encode(array(
				'action' => 'page-update',
				'path' => $page_path,
				'jsonld' => $schema_data,
				'page_type' => !empty($page_type) ? $page_type : null,
			)),
		));

		// Even if API save fails, update local cache (offline support)
		$api_success = false;
		if (!is_wp_error($api_response)) {
			$api_code = wp_remote_retrieve_response_code($api_response);
			if ($api_code >= 200 && $api_code < 300) {
				$api_success = true;
				// Optionally refresh from API response
				$api_body = wp_remote_retrieve_body($api_response);
				$api_data = json_decode($api_body, true);
				if ($api_data && isset($api_data['jsonld'])) {
					$schema_data = $api_data['jsonld']; // Use API response if available
				}
			}
		}

		// Update cached core pages with new schema
		$cached_core_pages = get_option('geogrow_ai_core_pages_cache', []);
		if (isset($cached_core_pages[$current_brand_id]['core_pages'])) {
			$found = false;
			foreach ($cached_core_pages[$current_brand_id]['core_pages'] as &$page) {
				if (($page['path'] ?? '') === $page_path) {
					$page['jsonld'] = $schema_data;
					$page['has_schema'] = true;
					// Update page_type if provided
					if (!empty($page_type)) {
						$page['page_type'] = $page_type;
					}
					$found = true;
					break;
				}
			}
			
				if ($found) {
					update_option('geogrow_ai_core_pages_cache', $cached_core_pages);
					
					// Also update available pages cache
					$available_pages = get_transient('geogrow_ai_available_pages_cache');
					if ($available_pages && isset($available_pages[$current_brand_id]['core_pages'])) {
						foreach ($available_pages[$current_brand_id]['core_pages'] as &$page) {
							if (($page['path'] ?? '') === $page_path) {
								$page['jsonld'] = $schema_data;
								$page['has_schema'] = true;
								// Update page_type if provided
								if (!empty($page_type)) {
									$page['page_type'] = $page_type;
								}
								break;
							}
						}
						set_transient('geogrow_ai_available_pages_cache', $available_pages, HOUR_IN_SECONDS);
					}

					if ($api_success) {
						wp_send_json_success(['message' => 'Schema saved successfully to GEOGrow API and local cache.']);
					} else {
						wp_send_json_success(['message' => 'Schema saved to local cache. API sync may have failed - check your connection.']);
					}
				} else {
					// Try to find in products/services cache (by name or URL)
					$cached_products_services = get_option('geogrow_ai_products_services_cache', []);
					$ps_found = false;
					if (isset($cached_products_services[$current_brand_id]['products_services'])) {
						foreach ($cached_products_services[$current_brand_id]['products_services'] as &$ps) {
							// Match by name (page_path might be the product/service name) or URL
							if (($ps['name'] ?? '') === $page_path || ($ps['url'] ?? '') === $page_url) {
								$ps['jsonld'] = $schema_data;
								$ps['has_schema'] = true;
								// Update page_type if provided
								if (!empty($page_type)) {
									$ps['page_type'] = $page_type;
								}
								$ps_found = true;
								break;
							}
						}
						
						if ($ps_found) {
							update_option('geogrow_ai_products_services_cache', $cached_products_services);
							
							if ($api_success) {
								wp_send_json_success(['message' => 'Schema saved successfully to GEOGrow API and local cache.']);
							} else {
								wp_send_json_success(['message' => 'Schema saved to local cache. API sync may have failed - check your connection.']);
							}
						} else {
							wp_send_json_error(['message' => 'Page not found in cache. Please sync from API first.']);
						}
					} else {
						wp_send_json_error(['message' => 'Page not found in cache. Please sync from API first.']);
					}
				}
			} else {
				wp_send_json_error(['message' => 'No cached pages found. Please sync from API first.']);
			}
	}

	// Handle updating page type via AJAX
	public function handle_update_page_type() {
		check_ajax_referer('geogrow_update_page_type', 'nonce');

		if (!current_user_can('manage_options')) {
			wp_send_json_error(['message' => 'Unauthorized']);
		}

		$item_type = sanitize_text_field($_POST['item_type'] ?? '');
		$post_type = sanitize_text_field($_POST['post_type'] ?? '');
		$new_page_type = sanitize_text_field($_POST['new_page_type'] ?? '');
		
		if (empty($item_type) || empty($new_page_type)) {
			wp_send_json_error(['message' => 'Missing required fields']);
		}

		$current_brand_id = get_option('geogrow_ai_current_brand_id', '');
		if (empty($current_brand_id)) {
			wp_send_json_error(['message' => 'Brand ID not found. Please test your API connection first.']);
		}

		if ($item_type === 'pages') {
			$page_path = sanitize_text_field($_POST['page_path'] ?? '');
			$page_url = sanitize_text_field($_POST['page_url'] ?? '');
			
			if (empty($page_path)) {
				wp_send_json_error(['message' => 'Page path is required']);
			}
			
			$cached_core_pages = get_option('geogrow_ai_core_pages_cache', []);
			if (isset($cached_core_pages[$current_brand_id]['core_pages'])) {
				$found = false;
				foreach ($cached_core_pages[$current_brand_id]['core_pages'] as &$page) {
					if (($page['path'] ?? '') === $page_path) {
						$page['page_type'] = $new_page_type;
						// Also update @type in jsonld if it exists
						if (!empty($page['jsonld']) && is_array($page['jsonld'])) {
							$page['jsonld']['@type'] = $new_page_type;
						}
						$found = true;
						break;
					}
				}
				
				if ($found) {
					update_option('geogrow_ai_core_pages_cache', $cached_core_pages);
					wp_send_json_success(['message' => 'Page type updated successfully.']);
				} else {
					wp_send_json_error(['message' => 'Page not found in cache.']);
				}
			} else {
				wp_send_json_error(['message' => 'No cached pages found.']);
			}
		} else if ($item_type === 'products-services') {
			$ps_id = sanitize_text_field($_POST['ps_id'] ?? '');
			$ps_name = sanitize_text_field($_POST['ps_name'] ?? '');
			$ps_url = sanitize_text_field($_POST['ps_url'] ?? '');
			
			if (empty($ps_id) && empty($ps_name)) {
				wp_send_json_error(['message' => 'Product/Service ID or name is required']);
			}
			
			$cached_products_services = get_option('geogrow_ai_products_services_cache', []);
			if (isset($cached_products_services[$current_brand_id]['products_services'])) {
				$found = false;
				foreach ($cached_products_services[$current_brand_id]['products_services'] as &$ps) {
					if (($ps['id'] ?? '') === $ps_id || ($ps['name'] ?? '') === $ps_name) {
						$ps['page_type'] = $new_page_type;
						// Also update @type in jsonld if it exists
						if (!empty($ps['jsonld']) && is_array($ps['jsonld'])) {
							$ps['jsonld']['@type'] = $new_page_type;
						}
						$found = true;
						break;
					}
				}
				
				if ($found) {
					update_option('geogrow_ai_products_services_cache', $cached_products_services);
					wp_send_json_success(['message' => 'Page type updated successfully.']);
				} else {
					wp_send_json_error(['message' => 'Product/Service not found in cache.']);
				}
			} else {
				wp_send_json_error(['message' => 'No cached products/services found.']);
			}
		} else {
			wp_send_json_error(['message' => 'Invalid item type.']);
		}
	}

	// Handle getting post ID from URL
	public function handle_get_post_id_from_url() {
		check_ajax_referer('geogrow_get_post_id', 'nonce');

		if (!current_user_can('manage_options')) {
			wp_send_json_error(['message' => 'Unauthorized']);
		}

		$page_url = sanitize_text_field($_POST['page_url'] ?? '');
		if (empty($page_url)) {
			wp_send_json_error(['message' => 'Page URL is required']);
		}

		// Try to get post ID from URL
		$post_id = url_to_postid($page_url);
		
		if ($post_id > 0) {
			wp_send_json_success(['post_id' => $post_id]);
		} else {
			// Try parsing the URL path
			$parsed_url = parse_url($page_url);
			$path = trim($parsed_url['path'] ?? '', '/');
			
			if (!empty($path)) {
				// Try as page
				$post = get_page_by_path($path);
				if ($post) {
					wp_send_json_success(['post_id' => $post->ID]);
					return;
				}
				
				// Try as post
				$post = get_page_by_path($path, OBJECT, 'post');
				if ($post) {
					wp_send_json_success(['post_id' => $post->ID]);
					return;
				}
			}
			
			wp_send_json_error(['message' => 'Post not found for this URL']);
		}
	}

	// Handle saving schema rule via AJAX
	public function handle_save_rule() {
		check_ajax_referer('geogrow_save_rule', 'nonce');

		if (!current_user_can('manage_options')) {
			wp_send_json_error(['message' => 'Unauthorized']);
		}

		$rule_id = sanitize_text_field($_POST['rule_id'] ?? '');
		$rule_name = sanitize_text_field($_POST['rule_name'] ?? '');
		$match_type = sanitize_text_field($_POST['match_type'] ?? '');
		$match_value = sanitize_text_field($_POST['match_value'] ?? '');
		$schema_type = sanitize_text_field($_POST['schema_type'] ?? 'WebPage');
		$schema_json = wp_unslash($_POST['schema_json'] ?? '');
		$rule_active = isset($_POST['rule_active']) && $_POST['rule_active'] === '1';

		if (empty($rule_name) || empty($match_type) || empty($match_value)) {
			wp_send_json_error(['message' => 'Missing required fields']);
		}

		// Get existing rules
		$schema_rules = get_option('geogrow_ai_schema_rules', []);

		// Generate rule ID if new
		if (empty($rule_id)) {
			$rule_id = 'rule_' . time() . '_' . wp_generate_password(8, false);
		}

		// Build rule
		$rule = [
			'name' => $rule_name,
			'match_type' => $match_type,
			'match_value' => $match_value,
			'schema_type' => $schema_type,
			'active' => $rule_active,
		];

		if ($schema_type === 'custom' && !empty($schema_json)) {
			// Validate JSON
			$schema_data = json_decode($schema_json, true);
			if (json_last_error() !== JSON_ERROR_NONE) {
				wp_send_json_error(['message' => 'Invalid JSON: ' . json_last_error_msg()]);
			}
			$rule['schema_json'] = $schema_data;
		}

		// Save rule
		$schema_rules[$rule_id] = $rule;
		update_option('geogrow_ai_schema_rules', $schema_rules);

		wp_send_json_success(['message' => 'Rule saved successfully!', 'rule_id' => $rule_id]);
	}

	// Handle deleting schema rule via AJAX
	public function handle_delete_rule() {
		check_ajax_referer('geogrow_delete_rule', 'nonce');

		if (!current_user_can('manage_options')) {
			wp_send_json_error(['message' => 'Unauthorized']);
		}

		$rule_id = sanitize_text_field($_POST['rule_id'] ?? '');

		if (empty($rule_id)) {
			wp_send_json_error(['message' => 'Rule ID required']);
		}

		// Get existing rules
		$schema_rules = get_option('geogrow_ai_schema_rules', []);

		if (isset($schema_rules[$rule_id])) {
			unset($schema_rules[$rule_id]);
			update_option('geogrow_ai_schema_rules', $schema_rules);
			wp_send_json_success(['message' => 'Rule deleted successfully!']);
		} else {
			wp_send_json_error(['message' => 'Rule not found']);
		}
	}

	// Handle generating schema via GrowBot
	public function handle_generate_schema() {
		check_ajax_referer('geogrow_generate_schema', 'nonce');

		if (!current_user_can('manage_options')) {
			wp_send_json_error(['message' => 'Unauthorized']);
		}

		$page_path = sanitize_text_field($_POST['page_path'] ?? '');
		$page_type = sanitize_text_field($_POST['page_type'] ?? 'WebPage');
		$write_to_db = isset($_POST['write_to_db']) && $_POST['write_to_db'] === 'true';

		if (empty($page_path)) {
			wp_send_json_error(['message' => 'Page path is required']);
		}

		// Get current brand ID
		$current_brand_id = get_option('geogrow_ai_current_brand_id', '');
		if (empty($current_brand_id)) {
			wp_send_json_error(['message' => 'Brand ID not found. Please test your API connection first.']);
		}

		$api_key = get_option('geogrow_ai_geogrow_api_key', '');
		if (empty($api_key)) {
			wp_send_json_error(['message' => 'GEOGrow API key is not configured.']);
		}

		$base_url = $this->get_geogrow_api_base();
		$generate_url = $base_url . '/brands/' . urlencode($current_brand_id) . '/schema/generate?path=' . urlencode($page_path);
		
		if ($write_to_db) {
			$generate_url .= '&write_to_db=true';
		}

		// Prepare request body based on page type
		$page_type_lower = strtolower($page_type);
		$request_body = array(
			'page_type' => $page_type,
		);

		// Add page_category for catalog/listing pages (Services or Products plural)
		if ($page_type_lower === 'services' || $page_type_lower === 'products') {
			$request_body['page_category'] = 'services'; // As per API spec
		}
		// Individual pages (Service, Product, SoftwareApplication) don't need page_category

		// POST to generate endpoint
		$api_response = wp_remote_post($generate_url, array(
			'timeout' => 90, // 90 seconds for AI analysis
			'headers' => array(
				'X-API-Key' => $api_key,
				'Accept' => 'application/json',
				'Content-Type' => 'application/json',
			),
			'body' => json_encode($request_body),
		));

		if (is_wp_error($api_response)) {
			wp_send_json_error(['message' => 'Error generating schema: ' . $api_response->get_error_message()]);
		}

		$code = wp_remote_retrieve_response_code($api_response);
		$body = wp_remote_retrieve_body($api_response);
		$data = json_decode($body, true);

		if ($code >= 200 && $code < 300 && isset($data['success']) && $data['success']) {
			// If write mode, also update local cache
			if ($write_to_db && isset($data['generated_jsonld'])) {
				$cached_core_pages = get_option('geogrow_ai_core_pages_cache', []);
				if (isset($cached_core_pages[$current_brand_id]['core_pages'])) {
					$found = false;
					foreach ($cached_core_pages[$current_brand_id]['core_pages'] as &$page) {
						if (($page['path'] ?? '') === $page_path) {
							$page['jsonld'] = $data['generated_jsonld'];
							$page['has_schema'] = true;
							$found = true;
							break;
						}
					}
					if ($found) {
						update_option('geogrow_ai_core_pages_cache', $cached_core_pages);
					}
				}
			}
			
			wp_send_json_success($data);
		} else {
			$error_msg = isset($data['message']) ? $data['message'] : 'Failed to generate schema: HTTP ' . $code;
			wp_send_json_error(['message' => $error_msg]);
		}
	}

	// Handle generating schema from WordPress data (no API call)
	public function handle_generate_from_wp() {
		check_ajax_referer('geogrow_generate_from_wp', 'nonce');

		if (!current_user_can('manage_options')) {
			wp_send_json_error(['message' => 'Unauthorized']);
		}

		$page_path = sanitize_text_field($_POST['page_path'] ?? '');
		$page_type = sanitize_text_field($_POST['page_type'] ?? 'WebPage');
		$page_url = sanitize_text_field($_POST['page_url'] ?? '');

		if (empty($page_path) && empty($page_url)) {
			wp_send_json_error(['message' => 'Page path or URL is required']);
		}

		// Try to find WordPress post/page by URL or path
		$post_id = null;
		if (!empty($page_url)) {
			$post_id = url_to_postid($page_url);
		}
		
		// If not found by URL, try to find by path
		if (!$post_id && !empty($page_path)) {
			// Try to match path to WordPress permalink structure
			$path_parts = explode('/', trim($page_path, '/'));
			if (!empty($path_parts)) {
				$slug = end($path_parts);
				$post = get_page_by_path($slug);
				if ($post) {
					$post_id = $post->ID;
				} else {
					// Try as post
					$post = get_page_by_path($slug, OBJECT, 'post');
					if ($post) {
						$post_id = $post->ID;
					}
				}
			}
		}

		if (!$post_id) {
			wp_send_json_error(['message' => 'Could not find WordPress post/page for this URL. Please ensure the page exists in WordPress.']);
		}

		// Generate schema based on page type
		$schema = null;
		$post = get_post($post_id);
		$page_slug = $post ? $post->post_name : '';
		$page_title = $post ? $post->post_title : '';
		
		// Normalize page_type to handle plural vs singular
		$page_type_lower = strtolower($page_type);
		
		// Check for catalog/listing pages (plural)
		$is_services_catalog = ($page_type_lower === 'services');
		$is_products_catalog = ($page_type_lower === 'products');
		
		// Check for mixed products/services first (overrides individual types)
		$is_mixed = (
			(function_exists('get_field') && get_field('is_mixed_products_services', $post_id)) ||
			(stripos($page_slug, 'products') !== false && stripos($page_slug, 'service') !== false) ||
			(stripos($page_title, 'products') !== false && stripos($page_title, 'service') !== false) ||
			in_array($page_type_lower, ['products-services', 'productsandservices', 'mixed'])
		);

		if ($is_mixed) {
			$schema = $this->generate_mixed_products_services_schema($post_id);
		} elseif ($is_services_catalog) {
			// Services catalog/listing page (plural)
			$schema = $this->generate_services_listing_schema($post_id, get_permalink($post_id), home_url(), get_bloginfo('name'));
		} elseif ($is_products_catalog) {
			// Products catalog/listing page (plural)
			$schema = $this->generate_products_listing_schema($post_id);
		} else {
			// Individual pages (singular)
			switch ($page_type_lower) {
				case 'product':
					// Individual Product page
					$schema = $this->generate_product_schema($post_id);
					break;
				case 'service':
				case 'servicepage':
					// Individual Service page
					$schema = $this->generate_service_schema($post_id);
					break;
				case 'softwareapplication':
				case 'saas':
					// Individual SaaS/SoftwareApplication page
					$schema = $this->generate_softwareapplication_schema($post_id);
					break;
				case 'services':
					// Services catalog/listing page (plural) - handled above
					break;
				case 'products':
					// Products catalog/listing page (plural) - handled above
					break;
				case 'products-services':
				case 'productsandservices':
				case 'mixed':
					// Mixed products and services page
					$schema = $this->generate_mixed_products_services_schema($post_id);
					break;
				case 'faqpage':
					$schema = $this->generate_faqpage_schema($post_id);
					break;
				case 'aboutpage':
					$schema = $this->generate_aboutpage_schema($post_id);
					break;
				case 'blogposting':
				case 'newsarticle':
					$schema = $this->generate_blogposting_schema($post_id);
					break;
				default:
					$schema = $this->generate_webpage_schema($post_id, $page_type);
					break;
			}
		}

		if (!$schema) {
			wp_send_json_error(['message' => 'Failed to generate schema from WordPress data.']);
		}

		// Add @context if missing
		if (!isset($schema['@context'])) {
			$schema = array_merge(['@context' => 'https://schema.org'], $schema);
		}

		wp_send_json_success([
			'generated_jsonld' => $schema,
			'jsonld_string' => wp_json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
			'page_type' => $page_type,
			'path' => $page_path,
			'message' => 'Schema generated successfully from WordPress data.',
		]);
	}

	// Generate Product schema from WordPress/WooCommerce data
	private function generate_product_schema($post_id) {
		$post = get_post($post_id);
		if (!$post) return null;

		$page_url = get_permalink($post_id);
		$site_url = home_url();
		$image = get_the_post_thumbnail_url($post_id, 'full');

		$schema = [
			'@type' => 'Product',
			'name' => get_the_title($post_id),
			'description' => wp_strip_all_tags(get_the_excerpt($post_id) ?: ''),
			'url' => $page_url, // Absolute URL
		];

		if ($image) {
			// Ensure image URL is absolute
			if (!preg_match('/^https?:\/\//', $image)) {
				$image = $site_url . '/' . ltrim($image, '/');
			}
			$schema['image'] = $image; // Absolute URL
		}

		// WooCommerce integration
		if (class_exists('WooCommerce')) {
			$product = wc_get_product($post_id);
			if ($product) {
				$sku = $product->get_sku();
				if ($sku) {
					$schema['sku'] = $sku;
				}

				$schema['brand'] = [
					'@type' => 'Brand',
					'name' => get_bloginfo('name'),
				];

				$price = $product->get_price();
				if ($price) {
					$schema['offers'] = [
						'@type' => 'Offer',
						'price' => $price,
						'priceCurrency' => get_woocommerce_currency(),
						'availability' => $product->is_in_stock() 
							? 'https://schema.org/InStock' 
							: 'https://schema.org/OutOfStock',
						'url' => $page_url, // Absolute URL
					];
				}

				$rating = $product->get_average_rating();
				if ($rating) {
					$schema['aggregateRating'] = [
						'@type' => 'AggregateRating',
						'ratingValue' => $rating,
						'reviewCount' => $product->get_review_count(),
					];
				}
			}
		}

		// ACF fields
		if (function_exists('get_field')) {
			$price = get_field('price', $post_id);
			$brand = get_field('brand', $post_id);
			if ($price && !isset($schema['offers'])) {
				$schema['offers'] = [
					'@type' => 'Offer',
					'price' => $price,
					'priceCurrency' => get_field('currency', $post_id) ?: 'USD',
				];
			}
			if ($brand) {
				$schema['brand'] = ['@type' => 'Brand', 'name' => $brand];
			}
		}

		return $schema;
	}

	// Generate Service schema from WordPress data (individual service page - singular)
	private function generate_service_schema($post_id) {
		$post = get_post($post_id);
		if (!$post) return null;

		$page_url = get_permalink($post_id);
		$site_url = home_url();
		$site_name = get_bloginfo('name');

		// Generate single Service schema (not a catalog - that's handled by generate_services_listing_schema)
		$schema = [
			'@type' => 'Service',
			'name' => get_the_title($post_id),
			'description' => wp_strip_all_tags(get_the_excerpt($post_id) ?: ''),
			'url' => $page_url, // Absolute URL
			'provider' => [
				'@type' => 'Organization',
				'name' => $site_name,
				'url' => $site_url, // Absolute URL
			],
		];

		// ACF fields
		if (function_exists('get_field')) {
			$service_area = get_field('service_area', $post_id);
			$service_type = get_field('service_type', $post_id);
			$price = get_field('price', $post_id);

			if ($service_area) {
				$schema['areaServed'] = $service_area;
			}
			if ($service_type) {
				$schema['serviceType'] = $service_type;
			}
			if ($price) {
				$schema['offers'] = [
					'@type' => 'Offer',
					'price' => $price,
					'priceCurrency' => get_field('currency', $post_id) ?: 'USD',
				];
			}
		}

		return $schema;
	}

	// Generate Services Listing Page schema with OfferCatalog
	private function generate_services_listing_schema($post_id, $page_url, $site_url, $site_name) {
		$post = get_post($post_id);
		if (!$post) return null;

		$schema = [
			'@type' => 'WebPage',
			'name' => get_the_title($post_id),
			'url' => $page_url, // Absolute URL
			'about' => [
				'@type' => 'Organization',
				'name' => $site_name,
				'url' => $site_url, // Absolute URL
			],
			'mainEntity' => [
				'@type' => 'OfferCatalog',
				'name' => get_field('catalog_name', $post_id) ?: 'Services',
				'itemListElement' => [],
			],
		];

		// Get services from ACF repeater field
		$services = [];
		if (function_exists('get_field')) {
			$services = get_field('services', $post_id);
		}

		// If no ACF services, try to find related service posts
		if (empty($services)) {
			// Look for custom post type 'service' or posts with 'service' category
			$service_posts = get_posts([
				'post_type' => 'service',
				'posts_per_page' => -1,
				'post_status' => 'publish',
			]);

			// If no 'service' post type, try posts with service-related terms
			if (empty($service_posts)) {
				$service_posts = get_posts([
					'post_type' => 'any',
					'posts_per_page' => 20,
					'post_status' => 'publish',
					'tax_query' => [
						[
							'taxonomy' => 'category',
							'field' => 'slug',
							'terms' => ['service', 'services'],
						],
					],
				]);
			}

			// Convert posts to service array format
			foreach ($service_posts as $service_post) {
				$services[] = [
					'name' => get_the_title($service_post->ID),
					'description' => wp_strip_all_tags(get_the_excerpt($service_post->ID) ?: ''),
					'url' => get_permalink($service_post->ID),
				];
			}
		}

		// Build OfferCatalog items
		foreach ($services as $service) {
			$service_name = $service['name'] ?? '';
			$service_description = $service['description'] ?? '';
			$service_url = $service['url'] ?? '';

			// Skip if no name
			if (empty($service_name)) {
				continue;
			}

			// Ensure URL is absolute
			if (!empty($service_url) && !preg_match('/^https?:\/\//', $service_url)) {
				$service_url = $site_url . '/' . ltrim($service_url, '/');
			}

			$offer = [
				'@type' => 'Offer',
				'itemOffered' => [
					'@type' => 'Service',
					'name' => $service_name,
					'provider' => [
						'@type' => 'Organization',
						'name' => $site_name,
						'url' => $site_url, // Absolute URL
					],
				],
			];

			if (!empty($service_description)) {
				$offer['itemOffered']['description'] = $service_description;
			}

			if (!empty($service_url)) {
				$offer['itemOffered']['url'] = $service_url; // Absolute URL
			}

			$schema['mainEntity']['itemListElement'][] = $offer;
		}

		// If no services found, return minimal schema without OfferCatalog
		if (empty($schema['mainEntity']['itemListElement'])) {
			unset($schema['mainEntity']);
		}

		return $schema;
	}

	// Generate Products Listing Page schema with OfferCatalog
	private function generate_products_listing_schema($post_id) {
		$post = get_post($post_id);
		if (!$post) return null;

		$page_url = get_permalink($post_id);
		$site_url = home_url();
		$site_name = get_bloginfo('name');

		$schema = [
			'@type' => 'WebPage',
			'name' => get_the_title($post_id),
			'url' => $page_url, // Absolute URL
			'about' => [
				'@type' => 'Organization',
				'name' => $site_name,
				'url' => $site_url, // Absolute URL
			],
			'mainEntity' => [
				'@type' => 'OfferCatalog',
				'name' => get_field('catalog_name', $post_id) ?: 'Products',
				'itemListElement' => [],
			],
		];

		// Get products from ACF repeater field
		$products = [];
		if (function_exists('get_field')) {
			$products = get_field('products', $post_id);
		}

		// If no ACF products, try to find WooCommerce products or custom post type
		if (empty($products)) {
			// WooCommerce products
			if (class_exists('WooCommerce')) {
				$wc_products = wc_get_products([
					'limit' => 50,
					'status' => 'publish',
				]);

				foreach ($wc_products as $wc_product) {
					$products[] = [
						'name' => $wc_product->get_name(),
						'description' => wp_strip_all_tags($wc_product->get_short_description() ?: ''),
						'url' => $wc_product->get_permalink(),
						'price' => $wc_product->get_price(),
						'sku' => $wc_product->get_sku(),
						'type' => 'Product',
					];
				}
			}

			// If still no products, try custom post type 'product'
			if (empty($products)) {
				$product_posts = get_posts([
					'post_type' => 'product',
					'posts_per_page' => 50,
					'post_status' => 'publish',
				]);

				foreach ($product_posts as $product_post) {
					$products[] = [
						'name' => get_the_title($product_post->ID),
						'description' => wp_strip_all_tags(get_the_excerpt($product_post->ID) ?: ''),
						'url' => get_permalink($product_post->ID),
						'type' => 'Product',
					];
				}
			}
		}

		// Build OfferCatalog items
		foreach ($products as $product) {
			$product_name = $product['name'] ?? '';
			$product_description = $product['description'] ?? '';
			$product_url = $product['url'] ?? '';
			$product_type = $product['type'] ?? 'Product';
			$product_price = $product['price'] ?? null;
			$product_sku = $product['sku'] ?? null;

			// Skip if no name
			if (empty($product_name)) {
				continue;
			}

			// Ensure URL is absolute
			if (!empty($product_url) && !preg_match('/^https?:\/\//', $product_url)) {
				$product_url = $site_url . '/' . ltrim($product_url, '/');
			}

			$item_offered = [
				'@type' => $product_type, // Product or SoftwareApplication
				'name' => $product_name,
				'brand' => [
					'@type' => 'Organization',
					'name' => $site_name,
				],
			];

			if (!empty($product_description)) {
				$item_offered['description'] = $product_description;
			}

			if (!empty($product_url)) {
				$item_offered['url'] = $product_url; // Absolute URL
			}

			if (!empty($product_sku)) {
				$item_offered['sku'] = $product_sku;
			}

			// Check if it's SoftwareApplication (SaaS)
			if (isset($product['is_saas']) && $product['is_saas']) {
				$item_offered['@type'] = 'SoftwareApplication';
				$item_offered['applicationCategory'] = $product['application_category'] ?? 'BusinessApplication';
				$item_offered['operatingSystem'] = $product['operating_system'] ?? 'Web';
			}

			$offer = [
				'@type' => 'Offer',
				'itemOffered' => $item_offered,
			];

			// Add price if available
			if ($product_price !== null) {
				$offer['price'] = $product_price;
				$offer['priceCurrency'] = $product['currency'] ?? 'USD';
			}

			$schema['mainEntity']['itemListElement'][] = $offer;
		}

		// If no products found, return minimal schema without OfferCatalog
		if (empty($schema['mainEntity']['itemListElement'])) {
			unset($schema['mainEntity']);
		}

		return $schema;
	}

	// Generate Mixed Products + Services Listing Page schema
	private function generate_mixed_products_services_schema($post_id) {
		$post = get_post($post_id);
		if (!$post) return null;

		$page_url = get_permalink($post_id);
		$site_url = home_url();
		$site_name = get_bloginfo('name');

		$schema = [
			'@type' => 'WebPage',
			'name' => get_the_title($post_id),
			'url' => $page_url, // Absolute URL
			'about' => [
				'@type' => 'Organization',
				'name' => $site_name,
				'url' => $site_url, // Absolute URL
			],
			'mainEntity' => [
				'@type' => 'OfferCatalog',
				'name' => get_field('catalog_name', $post_id) ?: 'Products and Services',
				'itemListElement' => [],
			],
		];

		// Get items from ACF repeater field (can be products or services)
		$items = [];
		if (function_exists('get_field')) {
			$items = get_field('items', $post_id); // Mixed items field
			// Or try separate fields
			if (empty($items)) {
				$products = get_field('products', $post_id) ?: [];
				$services = get_field('services', $post_id) ?: [];
				$items = array_merge(
					array_map(function($p) { return array_merge($p, ['type' => 'Product']); }, $products),
					array_map(function($s) { return array_merge($s, ['type' => 'Service']); }, $services)
				);
			}
		}

		// Build OfferCatalog items (mixed Products and Services)
		foreach ($items as $item) {
			$item_name = $item['name'] ?? '';
			$item_description = $item['description'] ?? '';
			$item_url = $item['url'] ?? '';
			$item_type = $item['type'] ?? 'Service'; // Default to Service
			$item_price = $item['price'] ?? null;

			// Skip if no name
			if (empty($item_name)) {
				continue;
			}

			// Ensure URL is absolute
			if (!empty($item_url) && !preg_match('/^https?:\/\//', $item_url)) {
				$item_url = $site_url . '/' . ltrim($item_url, '/');
			}

			// Build itemOffered based on type
			if ($item_type === 'Product' || $item_type === 'SoftwareApplication') {
				$item_offered = [
					'@type' => $item_type,
					'name' => $item_name,
					'brand' => [
						'@type' => 'Organization',
						'name' => $site_name,
					],
				];

				if ($item_type === 'SoftwareApplication') {
					$item_offered['applicationCategory'] = $item['application_category'] ?? 'BusinessApplication';
					$item_offered['operatingSystem'] = $item['operating_system'] ?? 'Web';
				}
			} else {
				// Service
				$item_offered = [
					'@type' => 'Service',
					'name' => $item_name,
					'provider' => [
						'@type' => 'Organization',
						'name' => $site_name,
						'url' => $site_url, // Absolute URL
					],
				];
			}

			if (!empty($item_description)) {
				$item_offered['description'] = $item_description;
			}

			if (!empty($item_url)) {
				$item_offered['url'] = $item_url; // Absolute URL
			}

			$offer = [
				'@type' => 'Offer',
				'itemOffered' => $item_offered,
			];

			// Add price if available
			if ($item_price !== null) {
				$offer['price'] = $item_price;
				$offer['priceCurrency'] = $item['currency'] ?? 'USD';
			}

			$schema['mainEntity']['itemListElement'][] = $offer;
		}

		// If no items found, return minimal schema without OfferCatalog
		if (empty($schema['mainEntity']['itemListElement'])) {
			unset($schema['mainEntity']);
		}

		return $schema;
	}

	// Generate FAQPage schema from WordPress data
	private function generate_faqpage_schema($post_id) {
		$post = get_post($post_id);
		if (!$post) return null;

		$schema = [
			'@type' => 'FAQPage',
			'mainEntity' => [],
		];

		// ACF FAQ repeater field
		if (function_exists('get_field')) {
			$faqs = get_field('faqs', $post_id);
			if ($faqs && is_array($faqs)) {
				foreach ($faqs as $faq) {
					if (!empty($faq['question']) && !empty($faq['answer'])) {
						$schema['mainEntity'][] = [
							'@type' => 'Question',
							'name' => $faq['question'],
							'acceptedAnswer' => [
								'@type' => 'Answer',
								'text' => $faq['answer'],
							],
						];
					}
				}
			}
		}

		// If no FAQs found, return null (can't generate FAQPage without FAQs)
		if (empty($schema['mainEntity'])) {
			return null;
		}

		return $schema;
	}

	// Generate AboutPage schema from WordPress data
	private function generate_aboutpage_schema($post_id) {
		$post = get_post($post_id);
		if (!$post) return null;

		$site_url = home_url();
		$site_name = get_bloginfo('name');
		$page_url = get_permalink($post_id);

		$schema = [
			'@type' => 'AboutPage',
			'name' => get_the_title($post_id),
			'description' => wp_strip_all_tags(get_the_excerpt($post_id) ?: ''),
			'url' => $page_url, // Absolute URL
			'about' => [
				'@type' => 'Organization',
				'name' => $site_name,
				'url' => $site_url, // Absolute URL
			],
		];

		// Add social media links as sameAs array (not empty string)
		if (function_exists('get_field')) {
			$social_links = get_field('social_links', $post_id);
			if ($social_links && is_array($social_links)) {
				$same_as = array_filter(array_map('trim', $social_links));
				if (!empty($same_as)) {
					$schema['about']['sameAs'] = $same_as;
				}
			}
		}

		// Add team members if available
		if (function_exists('get_field')) {
			$team = get_field('team_members', $post_id);
			if ($team && is_array($team)) {
				$members = [];
				foreach ($team as $member) {
					if (!empty($member['name'])) {
						$members[] = [
							'@type' => 'Person',
							'name' => $member['name'],
							'jobTitle' => $member['title'] ?? '',
						];
					}
				}
				if (!empty($members)) {
					$schema['about']['member'] = $members;
				}
			}
		}

		return $schema;
	}

	// Generate BlogPosting schema from WordPress data
	private function generate_blogposting_schema($post_id) {
		$post = get_post($post_id);
		if (!$post) return null;

		$author = get_userdata($post->post_author);
		$post_url = get_permalink($post_id);
		$post_image = get_the_post_thumbnail_url($post_id, 'full');
		$published = get_the_date('c', $post_id);
		$modified = get_the_modified_date('c', $post_id);
		$site_url = home_url();

		$schema = [
			'@type' => 'BlogPosting',
			'headline' => get_the_title($post_id),
			'description' => wp_strip_all_tags(get_the_excerpt($post_id) ?: ''),
			'url' => $post_url, // Absolute URL
			'datePublished' => $published,
			'dateModified' => $modified,
			'author' => [
				'@type' => 'Person',
				'name' => $author ? $author->display_name : 'Unknown',
			],
		];

		if ($post_image) {
			// Ensure image URL is absolute
			if (!preg_match('/^https?:\/\//', $post_image)) {
				$post_image = $site_url . '/' . ltrim($post_image, '/');
			}
			$schema['image'] = [
				'@type' => 'ImageObject',
				'url' => $post_image, // Absolute URL
			];
		}

		// Add organization publisher from global schema
		$cached_global = get_option('geogrow_ai_global_schema_cache', []);
		$current_brand_id = get_option('geogrow_ai_current_brand_id', '');
		if (!empty($current_brand_id) && isset($cached_global[$current_brand_id])) {
			$global_data = $cached_global[$current_brand_id];
			if (isset($global_data['@graph']) && is_array($global_data['@graph'])) {
				foreach ($global_data['@graph'] as $item) {
					if (isset($item['@type']) && $item['@type'] === 'Organization') {
						$schema['publisher'] = [
							'@id' => $item['@id'] ?? $site_url . '#organization',
						];
						break;
					}
				}
			}
		}

		return $schema;
	}

	// Generate WebPage schema from WordPress data
	private function generate_webpage_schema($post_id, $schema_type = 'WebPage') {
		$post = get_post($post_id);
		if (!$post) return null;

		$page_url = get_permalink($post_id);
		$site_url = home_url();
		$image = get_the_post_thumbnail_url($post_id, 'full');

		$schema = [
			'@type' => $schema_type,
			'name' => get_the_title($post_id),
			'description' => wp_strip_all_tags(get_the_excerpt($post_id) ?: ''),
			'url' => $page_url, // Absolute URL
			'datePublished' => get_the_date('c', $post_id),
			'dateModified' => get_the_modified_date('c', $post_id),
		];

		if ($image) {
			// Ensure image URL is absolute
			if (!preg_match('/^https?:\/\//', $image)) {
				$image = $site_url . '/' . ltrim($image, '/');
			}
			$schema['image'] = $image; // Absolute URL
		}

		return $schema;
	}
}

// Shortcode for chatbot
function geogrow_ai_chatbot_shortcode($atts) {
	$atts = shortcode_atts(
		array(
			'training' => 'false', // Default to false
		),
		$atts,
		'geogrow_ai_chatbot'
	);

	$show_feedback = ($atts['training'] === 'true') ? true : false;

	$bot_name = get_option('geogrow_ai_bot_name', 'GEOGrow AI Assistant');
	$primary_color = get_option('geogrow_ai_primary_color', '#0073aa');
	$font_family = get_option('geogrow_ai_font_family', 'Arial, sans-serif');

	ob_start();
	?>
	<div id="geogrow-ai-chatbot" style="max-width: 400px; padding: 15px; border: 1px solid #ddd; border-radius: 5px; font-family: <?php echo esc_attr($font_family); ?>;">
		<div id="chat-response" style="height: 200px; overflow-y: auto; border: 1px solid #ddd; padding: 10px; margin-bottom: 10px;">
			<p><strong><?php echo esc_html($bot_name); ?>:</strong> Hi! Ask me anything.</p>
		</div>
		<input type="text" id="chat-input" placeholder="Type your question..." style="width: 100%; padding: 8px;">
		<button id="chat-submit" style="width: 100%; padding: 8px; background: <?php echo esc_attr($primary_color); ?>; color: white; border: none; margin-top: 5px;">Send</button>
	</div>

	<script>
	document.getElementById('chat-submit').addEventListener('click', sendMessage);

	// Allow "Enter" key to submit chat message
	document.getElementById('chat-input').addEventListener('keypress', function(event) {
		if (event.key === "Enter") {
			event.preventDefault(); // Prevent new line
			sendMessage();
		}
	});

	function sendMessage() {
		console.log("sendMessage() triggered");
		let userInput = document.getElementById('chat-input').value.trim();
		let chatResponseDiv = document.getElementById('chat-response');

		if (!userInput) return; // Ignore empty messages

		chatResponseDiv.innerHTML += "<p><strong>You:</strong> " + userInput + "</p>";
		document.getElementById('chat-input').value = ''; // Clear input

		fetch('<?php echo esc_url(admin_url('admin-ajax.php')); ?>', {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: new URLSearchParams({
				action: 'chatgpt_query',
				query: userInput
			})
		})
		.then(response => response.json()) 
		.then(data => {
			if (data.success && typeof data.data === "string") {
				appendBotResponse(chatResponseDiv, data.data, userInput, <?php echo $show_feedback ? 'true' : 'false'; ?>);
			} else {
				chatResponseDiv.innerHTML += "<p><strong><?php echo esc_html($bot_name); ?>:</strong> ❌ ERROR: Invalid response.</p>";
			}
		})
		.catch(error => {
			chatResponseDiv.innerHTML += "<p><strong><?php echo esc_html($bot_name); ?>:</strong> ❌ ERROR: Could not reach the server.</p>";
		});
	}

	function appendBotResponse(chatResponseDiv, text, userQuery, showFeedback) {
		let responseWrapper = document.createElement('div');
		responseWrapper.classList.add("bot-response");

		let responseParagraph = document.createElement('p');
		responseParagraph.innerHTML = "<strong><?php echo esc_html($bot_name); ?>:</strong> ";
		responseWrapper.appendChild(responseParagraph);
		chatResponseDiv.appendChild(responseWrapper);

		let i = 0;
		function typeWriter() {
			if (i < text.length) {
				responseParagraph.innerHTML += text.charAt(i);
				i++;
				setTimeout(typeWriter, 7);
			} else if (showFeedback) {
				appendFeedbackButtons(responseWrapper, userQuery, text);
			}
		}
		typeWriter();

		chatResponseDiv.scrollTop = chatResponseDiv.scrollHeight;
	}

	function appendFeedbackButtons(responseWrapper, userQuery, botResponse) {
		let feedbackContainer = document.createElement('div');
		feedbackContainer.classList.add("feedback-buttons");

		let thumbsUp = document.createElement('button');
		thumbsUp.innerHTML = "👍";
		thumbsUp.classList.add("thumbs-up");
		thumbsUp.addEventListener("click", function () {
			submitFeedback(userQuery, botResponse, "positive");
		});

		let spacer = document.createElement('span');
		spacer.innerHTML = "&nbsp;";
		spacer.classList.add("spacer");

		let thumbsDown = document.createElement('button');
		thumbsDown.innerHTML = "👎";
		thumbsDown.classList.add("thumbs-down");
		thumbsDown.addEventListener("click", function () {
			submitFeedback(userQuery, botResponse, "negative");
		});

		feedbackContainer.appendChild(thumbsUp);
		feedbackContainer.appendChild(spacer);
		feedbackContainer.appendChild(thumbsDown);
		responseWrapper.appendChild(feedbackContainer);
	}

	function submitFeedback(userQuery, botResponse, feedback) {
		fetch('<?php echo esc_url(admin_url('admin-ajax.php')); ?>', {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: new URLSearchParams({
				action: 'chatgpt_feedback',
				query: userQuery,
				response: botResponse,
				feedback: feedback
			})
		})
		.then(response => response.json())
		.then(data => {
			console.log("Feedback submitted:", data);
		})
		.catch(error => {
			console.error("Error submitting feedback:", error);
		});
	}
	</script>
	<?php
	return ob_get_clean();
}
add_shortcode('geogrow_ai_chatbot', 'geogrow_ai_chatbot_shortcode');

new GEOGrow_AI_Chatbot();
new GEOGrow_AI_Editor_Meta_Box();

