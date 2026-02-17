<?php
if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly
}

class GEOGrow_AI_Settings {

	public function __construct() {
		add_action('admin_init', array($this, 'register_settings'));
		add_action('admin_init', array($this, 'schedule_datalake_export'));
		add_action('update_option_geogrow_ai_export_cron_frequency', array($this, 'schedule_datalake_export'), 10, 2);
		
		// Register custom monthly cron schedule
		add_filter('cron_schedules', array($this, 'add_monthly_cron_schedule'));
		
		// Register test API handler
		add_action('admin_post_geogrow_ai_test_api', array($this, 'test_api_connection'));
		
		// Clear API key status when API key is updated
		add_action('update_option_geogrow_ai_geogrow_api_key', array($this, 'clear_api_key_status'), 10, 2);
	}

	public function clear_api_key_status($old_value, $new_value) {
		// Clear the status when API key changes
		delete_transient('geogrow_ai_api_key_status');
	}

	// Add custom monthly cron schedule
	public function add_monthly_cron_schedule($schedules) {
		$schedules['monthly'] = array(
			'interval' => 2592000, // 30 days in seconds
			'display' => __('Once Monthly')
		);
		return $schedules;
	}

	public function register_settings() {
		register_setting('geogrow_ai_options_group', 'geogrow_ai_api_key', array('sanitize_callback' => 'sanitize_text_field'));
		register_setting('geogrow_ai_options_group', 'geogrow_ai_geogrow_api_key', array('sanitize_callback' => 'sanitize_text_field'));
		register_setting('geogrow_ai_options_group', 'geogrow_ai_is_local', array('sanitize_callback' => array($this, 'sanitize_checkbox')));
		register_setting('geogrow_ai_options_group', 'geogrow_ai_bot_name');
		register_setting('geogrow_ai_options_group', 'geogrow_ai_bot_personality');
		register_setting('geogrow_ai_options_group', 'geogrow_ai_primary_color');
		register_setting('geogrow_ai_options_group', 'geogrow_ai_font_family');
		register_setting('geogrow_ai_options_group', 'geogrow_ai_training_data');
		register_setting('geogrow_ai_options_group', 'geogrow_ai_acf_exclude_fields');
		register_setting('geogrow_ai_options_group', 'geogrow_ai_export_post_types');
		register_setting('geogrow_ai_options_group', 'geogrow_ai_export_cron_frequency');
		register_setting('geogrow_ai_options_group', 'geogrow_ai_schema_editor_post_types', array('sanitize_callback' => array($this, 'sanitize_post_types')));

		// Remote publishing defaults
		register_setting('geogrow_ai_options_group', 'geogrow_ai_remote_publish_default_author_id', array('sanitize_callback' => 'absint'));
		register_setting('geogrow_ai_options_group', 'geogrow_ai_remote_publish_default_categories', array('sanitize_callback' => array($this, 'sanitize_category_ids')));
		register_setting(
			'geogrow_ai_options_group',
			'geogrow_ai_remote_publish_seo_plugin',
			array('sanitize_callback' => array($this, 'sanitize_remote_publish_seo_plugin'))
		);
	}

	public function sanitize_remote_publish_seo_plugin($value) {
		$value = sanitize_key((string) $value);
		$allowed = array('rank_math', 'yoast', 'aioseo', 'seopress', 'seo_framework');
		return in_array($value, $allowed, true) ? $value : 'yoast';
	}

	public function sanitize_checkbox($value) {
		return isset($value) && $value === '1' ? '1' : '0';
	}

	public function sanitize_post_types($value) {
		if (!is_array($value)) {
			return array();
		}
		// Get all registered post types
		$post_types = get_post_types(array('public' => true), 'names');
		// Only allow valid post types
		return array_intersect($value, $post_types);
	}

	public function sanitize_category_ids($value) {
		if (!is_array($value)) {
			return array();
		}

		$ids = array();
		foreach ($value as $v) {
			$id = absint($v);
			if ($id && term_exists($id, 'category')) {
				$ids[] = $id;
			}
		}

		return array_values(array_unique($ids));
	}

	// Schedule datalake export based on settings
	public function schedule_datalake_export() {
		$frequency = get_option('geogrow_ai_export_cron_frequency', 'never');
		
		// Clear existing schedule
		$timestamp = wp_next_scheduled('geogrow_ai_export_datalake');
		if ($timestamp) {
			wp_unschedule_event($timestamp, 'geogrow_ai_export_datalake');
		}

		// Schedule new event if frequency is not 'never'
		if ($frequency && $frequency !== 'never') {
			if (!wp_next_scheduled('geogrow_ai_export_datalake')) {
				wp_schedule_event(time(), $frequency, 'geogrow_ai_export_datalake');
			}
		}
	}

	public function chatbot_settings_page() {
		$settings_tab = isset($_GET['settings_tab']) ? sanitize_text_field($_GET['settings_tab']) : 'chatbot';
		?>
		<div class="wrap">
			<h1>GEOGrow AI Settings</h1>
			
			<nav class="nav-tab-wrapper">
				<a href="<?php echo admin_url('admin.php?page=geogrow-ai&subpage=chatbot&tab=settings'); ?>" class="nav-tab <?php echo $settings_tab !== 'export' ? 'nav-tab-active' : ''; ?>">Chatbot</a>
				<a href="<?php echo admin_url('admin.php?page=geogrow-ai&subpage=chatbot&tab=settings&settings_tab=export'); ?>" class="nav-tab <?php echo $settings_tab === 'export' ? 'nav-tab-active' : ''; ?>">Export Settings</a>
			</nav>

			<?php if ($settings_tab !== 'export'): ?>
			<form method="post" action="options.php">
				<?php settings_fields('geogrow_ai_options_group'); ?>

				<h2>OpenAI API Configuration</h2>
				<table class="form-table">
					<tr>
						<th scope="row"><label for="geogrow_ai_api_key">OpenAI API Key</label></th>
						<td>
							<input type="text" name="geogrow_ai_api_key" id="geogrow_ai_api_key" class="regular-text"
								value="<?php echo esc_attr(get_option('geogrow_ai_api_key', '')); ?>" />
							<p class="description"><a href="https://openai.com/index/openai-api/" target="_blank">OpenAI API Key Needed</a></p>
						</td>
					</tr>
				</table>

				<h2>Chatbot Configuration</h2>
				<label for="geogrow_ai_bot_name">Chatbot Name:</label>
				<br>
				<input type="text" id="geogrow_ai_bot_name" name="geogrow_ai_bot_name" value="<?php echo esc_attr(get_option('geogrow_ai_bot_name', 'GEOGrow AI Assistant')); ?>" style="width: 100%; max-width: 400px;">
				<br><br>
				<label for="geogrow_ai_bot_personality">Chatbot Personality:</label>
				<br>
				<textarea id="geogrow_ai_bot_personality" name="geogrow_ai_bot_personality" rows="3" style="width: 100%; max-width: 400px;"><?php echo esc_textarea(get_option('geogrow_ai_bot_personality', 'Friendly and helpful AI assistant.')); ?></textarea>

				<h2>Chatbot Training</h2>
				<label for="geogrow_ai_training_data">Training Data (JSON or FAQs):</label>
				<br>
				<textarea id="geogrow_ai_training_data" name="geogrow_ai_training_data" rows="6" style="width: 100%; max-width: 600px;"><?php echo esc_textarea(get_option('geogrow_ai_training_data', '')); ?></textarea>

				<h2>Chatbot Styling</h2>
				<label for="geogrow_ai_primary_color">Primary Color:</label>
				<br>
				<input type="color" id="geogrow_ai_primary_color" name="geogrow_ai_primary_color" value="<?php echo esc_attr(get_option('geogrow_ai_primary_color', '#0073aa')); ?>">
				<br>
				<label for="geogrow_ai_font_family">Font Family:</label>
				<br>
				<input type="text" id="geogrow_ai_font_family" name="geogrow_ai_font_family" value="<?php echo esc_attr(get_option('geogrow_ai_font_family', 'Arial, sans-serif')); ?>" style="width: 100%; max-width: 400px;">

				<?php submit_button(); ?>
			</form>
			<?php else: ?>
			<?php $this->export_settings_page(); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	public function export_settings_page() {
		?>
		<form method="post" action="options.php">
			<?php settings_fields('geogrow_ai_options_group'); ?>

			<h2>Export Settings</h2>
			
			<h3>Select Post Types to Export</h3>
			<p>Select which post types should be included in the datalake export:</p>
			<?php
			// Get all public post types
			$post_types = get_post_types(array('public' => true, 'show_ui' => true), 'objects');
			$selected_post_types = get_option('geogrow_ai_export_post_types', ['post', 'page']); // Default to posts & pages
			
			foreach ($post_types as $post_type) {
				// Skip Media (attachments) & Unwanted Post Types
				if (in_array($post_type->name, ['attachment', 'saswp'])) continue;

				$checked = in_array($post_type->name, $selected_post_types) ? 'checked' : '';
				echo '<label style="display:block;">
						<input type="checkbox" name="geogrow_ai_export_post_types[]" value="' . esc_attr($post_type->name) . '" ' . $checked . '> 
						' . esc_html($post_type->label) . '
					</label>';
			}
			?>

			<h3>Exclude ACF Fields from Export</h3>
			<label for="geogrow_ai_acf_exclude_fields">ACF Fields to Ignore (comma-separated):</label>
			<br>
			<textarea id="geogrow_ai_acf_exclude_fields" name="geogrow_ai_acf_exclude_fields" rows="3" style="width: 100%; max-width: 400px;"><?php echo esc_textarea(get_option('geogrow_ai_acf_exclude_fields', '')); ?></textarea>
			<p>Specify ACF fields to ignore during export, separated by commas (e.g., "field1, field2, field3").</p>

			<h3>Automatic Export Schedule</h3>
			<label for="geogrow_ai_export_cron_frequency">How often should the datalake be automatically updated?</label>
			<br>
			<select id="geogrow_ai_export_cron_frequency" name="geogrow_ai_export_cron_frequency" style="width: 100%; max-width: 400px;">
				<?php
				$frequency = get_option('geogrow_ai_export_cron_frequency', 'never');
				$frequencies = array(
					'never' => 'Never (Manual Only)',
					'daily' => 'Daily',
					'weekly' => 'Weekly',
					'monthly' => 'Monthly'
				);
				foreach ($frequencies as $value => $label) {
					$selected = ($frequency === $value) ? 'selected' : '';
					echo '<option value="' . esc_attr($value) . '" ' . $selected . '>' . esc_html($label) . '</option>';
				}
				?>
			</select>
			<p>Select how often the datalake files should be automatically regenerated. WordPress cron will handle the scheduling.</p>
			<?php
			$next_run = wp_next_scheduled('geogrow_ai_export_datalake');
			if ($next_run) {
				echo '<p><strong>Next scheduled export:</strong> ' . date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $next_run) . '</p>';
			} elseif ($frequency && $frequency !== 'never') {
				echo '<p><em>Schedule will be set after saving settings.</em></p>';
			}
			?>

			<?php submit_button(); ?>
		</form>
		<?php
	}

	public function setup_page() {
		// Enqueue jQuery for this page
		wp_enqueue_script('jquery');
		
		// Display test result message if present
		$test_message = '';
		$test_type = '';
		$request_details = '';
		$response_details = '';
		$api_key_status = ''; // 'success', 'error', or ''
		
		if (isset($_GET['test_result'])) {
			$test_result = sanitize_text_field($_GET['test_result']);
			if ($test_result === 'success') {
				$test_message = 'API connection test successful!';
				$test_type = 'success';
				$api_key_status = 'success';
				// Store status in transient for 1 hour
				set_transient('geogrow_ai_api_key_status', 'success', HOUR_IN_SECONDS);
				if (isset($_GET['request_details'])) {
					$request_details = urldecode(sanitize_text_field($_GET['request_details']));
				}
				if (isset($_GET['response_details'])) {
					$response_details = urldecode(sanitize_text_field($_GET['response_details']));
				}
			} elseif ($test_result === 'error') {
				$test_message = isset($_GET['message']) ? urldecode(sanitize_text_field($_GET['message'])) : 'API connection test failed.';
				$test_type = 'error';
				$api_key_status = 'error';
				// Store status in transient for 1 hour
				set_transient('geogrow_ai_api_key_status', 'error', HOUR_IN_SECONDS);
				if (isset($_GET['request_details'])) {
					$request_details = urldecode(sanitize_text_field($_GET['request_details']));
				}
				if (isset($_GET['response_details'])) {
					$response_details = urldecode(sanitize_text_field($_GET['response_details']));
				}
			}
		} else {
			// Check if we have a stored status
			$stored_status = get_transient('geogrow_ai_api_key_status');
			if ($stored_status) {
				$api_key_status = $stored_status;
			}
		}
		?>
		<div class="wrap">
			<h1>GEOGrow AI Plugin Setup</h1>
			<p>This plugin allows GEOGrow to connect to your WordPress site.</p>
			
			<form method="post" action="options.php">
				<?php settings_fields('geogrow_ai_options_group'); ?>
				<table class="form-table">
					<tr>
						<th scope="row"><label for="geogrow_ai_is_local">Testing Mode</label></th>
						<td>
							<label>
								<input type="checkbox" name="geogrow_ai_is_local" id="geogrow_ai_is_local" value="1" 
									<?php checked(get_option('geogrow_ai_is_local', '0'), '1'); ?> />
								Use localhost:3000 for testing
							</label>
							<p class="description">When enabled, connects to localhost:3000 instead of api.geogrow.ai</p>
						</td>
					</tr>
					<tr>
						<th scope="row">API Base URL</th>
						<td>
							<code><?php 
								$is_local = get_option('geogrow_ai_is_local', '0') === '1';
								echo $is_local ? 'localhost:3000' : 'api.geogrow.ai';
							?></code>
							<p class="description">Current API endpoint (automatically set based on testing mode)</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="geogrow_ai_geogrow_api_key">GEOGrow API Key</label></th>
						<td>
							<div style="display: flex; align-items: center; gap: 8px;">
								<?php if ($api_key_status === 'success'): ?>
									<span style="display: inline-block; width: 12px; height: 12px; background-color: #00a32a; border-radius: 50%;" title="API key is valid"></span>
								<?php elseif ($api_key_status === 'error'): ?>
									<span style="display: inline-block; width: 12px; height: 12px; background-color: #d63638; border-radius: 50%;" title="API key test failed"></span>
								<?php else: ?>
									<span style="display: inline-block; width: 12px; height: 12px; background-color: #ccc; border-radius: 50%;" title="API key not tested"></span>
								<?php endif; ?>
								<input type="text" name="geogrow_ai_geogrow_api_key" id="geogrow_ai_geogrow_api_key" class="regular-text"
									value="<?php echo esc_attr(get_option('geogrow_ai_geogrow_api_key', '')); ?>" style="flex: 1;" />
							</div>
							<p class="description">Your GEOGrow API key for authentication</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Brand ID</th>
						<td>
							<div style="display: flex; align-items: center; gap: 8px;">
								<?php 
								$current_brand_id = get_option('geogrow_ai_current_brand_id', '');
								if ($current_brand_id): 
								?>
									<span style="display: inline-block; width: 12px; height: 12px; background-color: #00a32a; border-radius: 50%;" title="Brand ID is set"></span>
									<code style="font-size: 13px; padding: 5px 10px; background: #f0f0f1; border-radius: 3px;"><?php echo esc_html($current_brand_id); ?></code>
								<?php else: ?>
									<span style="display: inline-block; width: 12px; height: 12px; background-color: #ccc; border-radius: 50%;" title="Brand ID not set"></span>
									<p style="color: #d63638; margin: 0;"><strong>Not set</strong> - Test your API connection to identify your brand ID.</p>
								<?php endif; ?>
							</div>
							<?php if ($current_brand_id): ?>
								<p class="description" style="margin-top: 5px;">Brand ID identified from your API key. This is used to fetch and sync schema data.</p>
							<?php else: ?>
								<p class="description" style="margin-top: 5px;">Click "Test API Connection" below to identify your brand ID from your API key.</p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label>Schema Editor Post Types</label></th>
						<td>
							<?php
							$selected_post_types = get_option('geogrow_ai_schema_editor_post_types', array('page', 'post'));
							$post_types = get_post_types(array('public' => true), 'objects');
							foreach ($post_types as $post_type):
								$checked = in_array($post_type->name, $selected_post_types) ? 'checked' : '';
							?>
								<label style="display: block; margin-bottom: 8px;">
									<input type="checkbox" name="geogrow_ai_schema_editor_post_types[]" value="<?php echo esc_attr($post_type->name); ?>" <?php echo $checked; ?> />
									<?php echo esc_html($post_type->label); ?> (<code><?php echo esc_html($post_type->name); ?></code>)
								</label>
							<?php endforeach; ?>
							<p class="description" style="margin-top: 10px; padding: 10px; background: #f0f6fc; border-left: 4px solid #2271b1; border-radius: 3px;">
								<strong>What this controls:</strong><br>
								• <strong>Schema Editor Visibility:</strong> The GEOGrow Schema Editor meta box will appear on the edit screen for these post types, allowing you to manage JSON-LD schema directly in WordPress.<br>
								• <strong>JSON Sync Scope:</strong> When using "Update All" on the JSON Sync page, only pages/posts of these selected post types will be synced from the GEOGrow API.
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row"><label>Remote Publishing Defaults</label></th>
						<td>
							<?php
							$default_author_id = absint(get_option('geogrow_ai_remote_publish_default_author_id', 0));
							$default_category_ids = get_option('geogrow_ai_remote_publish_default_categories', array());
							if (!is_array($default_category_ids)) $default_category_ids = array();
							$default_category_ids = array_map('absint', $default_category_ids);

							$author_users = get_users(array(
								'orderby' => 'display_name',
								'order'   => 'ASC',
								'who'     => 'authors',
							));

							$categories = get_terms(array(
								'taxonomy'   => 'category',
								'hide_empty' => false,
							));
							?>

							<p class="description" style="margin-top:0;">
								Choose defaults used by the remote publishing API when the app doesn’t send an author or categories.
							</p>

							<p style="margin: 12px 0 6px;"><strong>Default author</strong></p>
							<select name="geogrow_ai_remote_publish_default_author_id" style="width: 100%; max-width: 400px;">
								<option value="0" <?php selected($default_author_id, 0); ?>>Use WordPress default (fallback to admin)</option>
								<?php foreach ($author_users as $u): ?>
									<option value="<?php echo esc_attr($u->ID); ?>" <?php selected($default_author_id, $u->ID); ?>>
										<?php echo esc_html($u->display_name . ' (#' . $u->ID . ')'); ?>
									</option>
								<?php endforeach; ?>
							</select>

							<p style="margin: 12px 0 6px;"><strong>Default categories</strong></p>
							<?php if (is_wp_error($categories) || empty($categories)): ?>
								<p class="description">No categories found.</p>
							<?php else: ?>
								<div style="max-height: 220px; overflow: auto; border: 1px solid #ddd; padding: 10px; background: #fff; max-width: 600px;">
									<?php foreach ($categories as $cat): ?>
										<label style="display:block; margin-bottom: 6px;">
											<input type="checkbox"
												name="geogrow_ai_remote_publish_default_categories[]"
												value="<?php echo esc_attr($cat->term_id); ?>"
												<?php checked(in_array((int)$cat->term_id, $default_category_ids, true)); ?>
											/>
											<?php echo esc_html($cat->name); ?> (<code><?php echo esc_html($cat->slug); ?></code>)
										</label>
									<?php endforeach; ?>
								</div>
								<p class="description">If the app omits `taxonomy.category`, these will be applied.</p>
							<?php endif; ?>

							<?php
							$seo_plugin = get_option('geogrow_ai_remote_publish_seo_plugin', 'yoast');
							?>
							<p style="margin: 12px 0 6px;"><strong>SEO plugin mapping</strong></p>
							<select name="geogrow_ai_remote_publish_seo_plugin" style="width: 100%; max-width: 400px;">
								<option value="rank_math" <?php selected($seo_plugin, 'rank_math'); ?>>Rank Math</option>
								<option value="yoast" <?php selected($seo_plugin, 'yoast'); ?>>Yoast SEO</option>
								<option value="aioseo" <?php selected($seo_plugin, 'aioseo'); ?>>All in One SEO (AIOSEO)</option>
								<option value="seopress" <?php selected($seo_plugin, 'seopress'); ?>>SEOPress</option>
								<option value="seo_framework" <?php selected($seo_plugin, 'seo_framework'); ?>>The SEO Framework</option>
							</select>
							<p class="description" style="max-width: 650px;">
								When your app sends <code>seo_title</code>, <code>seo_description</code>, and <code>focus_keyword</code> in the remote publishing payload,
								GEOGrow maps them to the selected SEO plugin’s post meta keys.
							</p>
						</td>
					</tr>
				</table>

				<?php submit_button('Save Settings'); ?>
			</form>
			
			<hr>
			
			<h2>Test API Connection</h2>
			<p>Test your GEOGrow API configuration to ensure it's working correctly.</p>
			<form method="post" action="<?php echo admin_url('admin-post.php'); ?>" id="geogrow-test-api-form">
				<input type="hidden" name="action" value="geogrow_ai_test_api">
				<?php wp_nonce_field('geogrow_ai_test_api', 'geogrow_ai_test_nonce'); ?>
				<?php submit_button('Test API Connection', 'secondary', 'test_api', false); ?>
			</form>
			
			<?php if ($test_message): ?>
				<div id="geogrow-test-results" style="margin-top: 20px; padding-top: 20px; border-top: 1px solid #ddd;">
					<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
						<h3 style="margin: 0;">Test Results</h3>
						<button type="button" class="button button-small" id="geogrow-copy-results" style="margin-left: 10px;">
							Copy All Results
						</button>
					</div>
					
					<div class="notice notice-<?php echo esc_attr($test_type); ?> is-dismissible" style="margin-bottom: 15px;">
						<p><strong><?php echo esc_html($test_message); ?></strong></p>
					</div>
					
					<?php 
					// Parse request details if it's a JSON string
					$request_data = $request_details;
					if ($request_details && is_string($request_details)) {
						$decoded = json_decode($request_details, true);
						if (json_last_error() === JSON_ERROR_NONE) {
							$request_data = $decoded;
						}
					}
					
					// Parse response details if it's a JSON string
					$response_data = $response_details;
					if ($response_details && is_string($response_details)) {
						$decoded = json_decode($response_details, true);
						if (json_last_error() === JSON_ERROR_NONE) {
							$response_data = $decoded;
						}
					}
					?>
					
					<div id="geogrow-test-results-content">
						<?php if ($request_data): ?>
							<details style="margin-bottom: 15px;" open>
								<summary style="cursor: pointer; font-weight: bold; font-size: 14px; padding: 8px; background: #f0f0f1; border-radius: 3px;">Request Details</summary>
								<pre id="geogrow-request-details" style="background: #f5f5f5; padding: 15px; margin-top: 10px; overflow-x: auto; font-size: 12px; border: 1px solid #ddd; border-radius: 3px; max-height: 300px; overflow-y: auto;"><?php echo esc_html(is_array($request_data) ? json_encode($request_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : $request_data); ?></pre>
							</details>
						<?php endif; ?>
						
						<?php if ($response_data): ?>
							<details style="margin-bottom: 15px;" open>
								<summary style="cursor: pointer; font-weight: bold; font-size: 14px; padding: 8px; background: #f0f0f1; border-radius: 3px;">Response Details</summary>
								<pre id="geogrow-response-details" style="background: #f5f5f5; padding: 15px; margin-top: 10px; overflow-x: auto; font-size: 12px; border: 1px solid #ddd; border-radius: 3px; max-height: 300px; overflow-y: auto;"><?php echo esc_html(is_array($response_data) ? json_encode($response_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : $response_data); ?></pre>
							</details>
						<?php endif; ?>
					</div>
				</div>
				
				<script type="text/javascript">
				jQuery(document).ready(function($) {
					// Scroll to results
					var resultsDiv = $('#geogrow-test-results');
					if (resultsDiv.length) {
						$('html, body').animate({
							scrollTop: resultsDiv.offset().top - 100
						}, 500);
					}
					
					// Copy all results
					$('#geogrow-copy-results').on('click', function() {
						var content = '';
						
						// Add test message
						content += 'Test Result: <?php echo esc_js($test_message); ?>\n';
						content += 'Status: <?php echo esc_js(strtoupper($test_type)); ?>\n\n';
						
						// Add request details
						var requestText = $('#geogrow-request-details').text();
						if (requestText) {
							content += '=== REQUEST DETAILS ===\n';
							content += requestText + '\n\n';
						}
						
						// Add response details
						var responseText = $('#geogrow-response-details').text();
						if (responseText) {
							content += '=== RESPONSE DETAILS ===\n';
							content += responseText + '\n';
						}
						
						// Copy to clipboard
						var tempTextarea = $('<textarea>');
						$('body').append(tempTextarea);
						tempTextarea.val(content).select();
						document.execCommand('copy');
						tempTextarea.remove();
						
						// Show feedback
						var btn = $(this);
						var originalText = btn.text();
						btn.text('Copied!').prop('disabled', true);
						setTimeout(function() {
							btn.text(originalText).prop('disabled', false);
						}, 2000);
					});
				});
				</script>
			<?php endif; ?>
		</div>
		<?php
	}

	public function test_api_connection() {
		// Verify nonce
		if (!isset($_POST['geogrow_ai_test_nonce']) || !wp_verify_nonce($_POST['geogrow_ai_test_nonce'], 'geogrow_ai_test_api')) {
			wp_die('Security check failed');
		}

		// Check permissions
		if (!current_user_can('manage_options')) {
			wp_die('Unauthorized');
		}

		$api_key = get_option('geogrow_ai_geogrow_api_key', '');
		$is_local = get_option('geogrow_ai_is_local', '0') === '1';
		
		if (empty($api_key)) {
			wp_redirect(admin_url('admin.php?page=geogrow-ai&subpage=setup&test_result=error&message=' . urlencode('API key is not configured.')));
			exit;
		}

		// Determine API base URL
		$base_url = $is_local ? 'http://localhost:3000/api/v1' : 'https://api.geogrow.ai/api/v1';
		
		// Test endpoint: GET /brands?test_auth=true
		$test_url = $base_url . '/brands?test_auth=true';
		
		// Request details
		$request_method = 'GET';
		$request_headers = array(
			'X-API-Key' => $api_key,
			'Accept' => 'application/json',
		);
		$request_body = null; // GET request, no body
		
		// Store request details for display
		$request_details = array(
			'method' => $request_method,
			'url' => $test_url,
			'headers' => $request_headers,
			'body' => $request_body,
		);
		
		$response = wp_remote_get($test_url, array(
			'timeout' => 10,
			'headers' => $request_headers,
		));

		if (is_wp_error($response)) {
			$error_message = $response->get_error_message();
			$details_json = json_encode($request_details, JSON_PRETTY_PRINT);
			wp_redirect(admin_url('admin.php?page=geogrow-ai&subpage=setup&test_result=error&message=' . urlencode('Connection failed: ' . $error_message) . '&request_details=' . urlencode($details_json)));
			exit;
		}

		$code = wp_remote_retrieve_response_code($response);
		$body = wp_remote_retrieve_body($response);
		$response_body = json_decode($body, true);

		if ($code === 200 || $code === 201) {
			// Store brand_id if present in response
			if (isset($response_body['brand_id'])) {
				update_option('geogrow_ai_current_brand_id', $response_body['brand_id']);
			}
			
			$details_json = json_encode($request_details, JSON_PRETTY_PRINT);
			$response_json = json_encode($response_body, JSON_PRETTY_PRINT);
			wp_redirect(admin_url('admin.php?page=geogrow-ai&subpage=setup&test_result=success&request_details=' . urlencode($details_json) . '&response_details=' . urlencode($response_json)));
			exit;
		} else {
			$error_msg = 'HTTP ' . $code;
			if (!empty($body)) {
				$json = json_decode($body, true);
				if ($json && isset($json['error'])) {
					$error_msg .= ': ' . $json['error'];
				} elseif ($json && isset($json['message'])) {
					$error_msg .= ': ' . $json['message'];
				} else {
					$error_msg .= ': ' . substr($body, 0, 100);
				}
			}
			$details_json = json_encode($request_details, JSON_PRETTY_PRINT);
			$response_json = json_encode($response_body, JSON_PRETTY_PRINT);
			wp_redirect(admin_url('admin.php?page=geogrow-ai&subpage=setup&test_result=error&message=' . urlencode($error_msg) . '&request_details=' . urlencode($details_json) . '&response_details=' . urlencode($response_json)));
			exit;
		}
	}
}

new GEOGrow_AI_Settings();

