<?php
if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly
}

class GEOGrow_AI_Editor_Meta_Box {

	public function __construct() {
		add_action('add_meta_boxes', array($this, 'add_meta_box'));
		add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
		add_action('wp_ajax_geogrow_get_page_schema', array($this, 'ajax_get_page_schema'));
		add_action('wp_ajax_geogrow_save_page_schema', array($this, 'ajax_save_page_schema'));
	}

	public function enqueue_scripts($hook) {
		// Only load on post edit screens
		if (!in_array($hook, array('post.php', 'post-new.php'))) {
			return;
		}
		
		$selected_post_types = get_option('geogrow_ai_schema_editor_post_types', array('page', 'post'));
		$current_post_type = '';
		
		// Get post type from query string or global
		if (isset($_GET['post'])) {
			$post_id = intval($_GET['post']);
			$current_post_type = get_post_type($post_id);
		} elseif (isset($_GET['post_type'])) {
			$current_post_type = sanitize_text_field($_GET['post_type']);
		}
		
		if (!$current_post_type || !in_array($current_post_type, $selected_post_types)) {
			return;
		}
		
		wp_enqueue_script('jquery');
		wp_add_inline_style('wp-admin', $this->get_inline_styles());
	}

	public function add_meta_box($post_type = null, $post = null) {
		// Get post type from parameter or global
		if (!$post_type && $post) {
			$post_type = get_post_type($post);
		} elseif (!$post_type) {
			$post_type = get_current_screen()->post_type ?? '';
		}
		
		$selected_post_types = get_option('geogrow_ai_schema_editor_post_types', array('page', 'post'));
		
		if (!in_array($post_type, $selected_post_types)) {
			return;
		}
		
		add_meta_box(
			'geogrow_schema_editor',
			'GEOGrow Schema',
			array($this, 'render_meta_box'),
			$post_type,
			'normal',
			'high'
		);
	}

	public function render_meta_box($post) {
		$post_id = $post->ID ?? 0;
		$post_type = get_post_type($post);
		
		// For new posts, use a placeholder path
		if ($post_id) {
			$permalink = get_permalink($post_id);
			$path = parse_url($permalink, PHP_URL_PATH);
		} else {
			$permalink = home_url('/');
			$path = '/';
		}
		
		// Normalize path (same logic as geogrow-schema plugin)
		$path = rtrim($path, '/');
		if ($path === '') {
			$path = '/';
		}
		if ($path[0] !== '/') {
			$path = '/' . $path;
		}
		
		$brand_id = get_option('geogrow_ai_current_brand_id', '');
		
		// Get current schema from cache (pass permalink for URL matching)
		$current_schema = $this->get_page_schema($path, $brand_id, $permalink);
		
		wp_nonce_field('geogrow_schema_editor', 'geogrow_schema_nonce');
		?>
		<div id="geogrow-schema-editor-container">
			<div style="margin-bottom: 15px;">
				<p><strong>Page Path:</strong> <code><?php echo esc_html($path); ?></code></p>
				<p><strong>Page URL:</strong> <a href="<?php echo esc_url($permalink); ?>" target="_blank"><?php echo esc_html($permalink); ?></a></p>
				<?php if ($brand_id): ?>
					<p><strong>Brand ID:</strong> <code><?php echo esc_html($brand_id); ?></code></p>
				<?php else: ?>
					<p style="color: #d63638;"><strong>Warning:</strong> Brand ID not set. Please configure your GEOGrow API key in <a href="<?php echo admin_url('admin.php?page=geogrow-ai&subpage=setup'); ?>">Setup</a>.</p>
				<?php endif; ?>
				<?php if (!$post_id): ?>
					<p style="color: #d63638;"><strong>Note:</strong> Save this post first to get the correct path and URL.</p>
				<?php endif; ?>
			</div>
			
			<div id="geogrow-schema-status" style="margin-bottom: 15px;">
				<?php if ($current_schema): ?>
					<p style="color: #00a32a;"><strong>✓ Schema Found</strong> - This page has schema that will be injected.</p>
				<?php else: ?>
					<p style="color: #d63638;"><strong>✗ No Schema</strong> - This page does not have schema yet. Create one below or it will use schema rules if configured.</p>
					<?php
					// Show debug info: list available cached paths
					$cached_core_pages = get_option('geogrow_ai_core_pages_cache', []);
					if (!empty($brand_id) && isset($cached_core_pages[$brand_id]['core_pages'])) {
						$available_paths = array();
						foreach ($cached_core_pages[$brand_id]['core_pages'] as $page) {
							if (!empty($page['jsonld'])) {
								$available_paths[] = ($page['path'] ?? 'N/A') . ' (' . ($page['url'] ?? 'N/A') . ')';
							}
						}
						if (!empty($available_paths)) {
							echo '<details style="margin-top: 10px;">';
							echo '<summary style="cursor: pointer; color: #666; font-size: 12px;">Debug: Available cached schema paths</summary>';
							echo '<ul style="margin: 5px 0; padding-left: 20px; font-size: 11px; color: #666;">';
							foreach ($available_paths as $available_path) {
								echo '<li><code>' . esc_html($available_path) . '</code></li>';
							}
							echo '</ul>';
							echo '<p style="font-size: 11px; color: #666; margin-top: 5px;">Current page path: <code>' . esc_html($path) . '</code></p>';
							echo '<p style="font-size: 11px; color: #666;">Current page URL: <code>' . esc_html($permalink) . '</code></p>';
							echo '</details>';
						}
					}
					?>
				<?php endif; ?>
			</div>
			
			<div style="margin-bottom: 15px;">
				<button type="button" class="button button-primary" id="geogrow-edit-schema-btn">
					<?php echo $current_schema ? 'Edit Schema' : 'Create Schema'; ?>
				</button>
				<div style="display: inline-flex; gap: 4px; margin-left: 5px; align-items: center;">
					<select id="geogrow-request-schema-type" style="margin-right: 4px; min-width: 140px;">
						<?php
						// Set default schema type based on post type
						$default_type = 'WebPage';
						if ($post_id) {
							$post_type = get_post_type($post_id);
							if ($post_type === 'post') {
								$default_type = 'BlogPosting';
							} elseif ($post_type === 'page') {
								// Try to detect page type from slug or title
								$slug = get_post_field('post_name', $post_id);
								$title = strtolower(get_the_title($post_id));
								if (stripos($slug, 'about') !== false || stripos($title, 'about') !== false) {
									$default_type = 'AboutPage';
								} elseif (stripos($slug, 'faq') !== false || stripos($title, 'faq') !== false || stripos($title, 'question') !== false) {
									$default_type = 'FAQPage';
								} elseif (stripos($slug, 'contact') !== false || stripos($title, 'contact') !== false) {
									$default_type = 'ContactPage';
								} elseif (stripos($slug, 'service') !== false || stripos($title, 'service') !== false) {
									$default_type = 'ServicePage';
								} elseif (stripos($slug, 'review') !== false || stripos($title, 'review') !== false) {
									$default_type = 'ReviewPage';
								}
							}
						}
						?>
						<option value="WebPage" <?php selected($default_type, 'WebPage'); ?>>WebPage</option>
						<option value="AboutPage" <?php selected($default_type, 'AboutPage'); ?>>AboutPage</option>
						<option value="FAQPage" <?php selected($default_type, 'FAQPage'); ?>>FAQPage</option>
						<option value="BlogPosting" <?php selected($default_type, 'BlogPosting'); ?>>BlogPosting</option>
						<option value="ServicePage" <?php selected($default_type, 'ServicePage'); ?>>ServicePage</option>
						<option value="ContactPage" <?php selected($default_type, 'ContactPage'); ?>>ContactPage</option>
						<option value="ReviewPage" <?php selected($default_type, 'ReviewPage'); ?>>ReviewPage</option>
						<option value="Product" <?php selected($default_type, 'Product'); ?>>Product</option>
						<option value="Service" <?php selected($default_type, 'Service'); ?>>Service</option>
					</select>
					<button type="button" class="button button-small geogrow-resolve-schema-btn" 
						data-page-url="<?php echo esc_attr($permalink); ?>"
						data-refresh="0"
						style="flex: 1; min-width: 80px;">
						<span class="dashicons dashicons-download" style="font-size: 16px; width: 16px; height: 16px; line-height: 1; vertical-align: middle; margin-right: 4px;"></span>
						<span class="btn-text">Request</span>
						<span class="spinner" style="float: none; margin: 0 0 0 5px; visibility: hidden;"></span>
					</button>
					<button type="button" class="button button-small geogrow-resolve-schema-btn" 
						data-page-url="<?php echo esc_attr($permalink); ?>"
						data-refresh="1"
						style="flex: 1; min-width: 80px;">
						<span class="dashicons dashicons-update" style="font-size: 16px; width: 16px; height: 16px; line-height: 1; vertical-align: middle; margin-right: 4px;"></span>
						<span class="btn-text">Refresh</span>
						<span class="spinner" style="float: none; margin: 0 0 0 5px; visibility: hidden;"></span>
					</button>
				</div>
				<a href="https://validator.schema.org/#url=<?php echo urlencode($permalink); ?>" 
					target="_blank" 
					rel="noopener noreferrer"
					class="button button-small"
					style="margin-left: 5px;"
					title="Validate schema on Schema.org validator">
					<span class="dashicons dashicons-yes-alt" style="font-size: 16px; width: 16px; height: 16px; line-height: 1; vertical-align: middle; margin-right: 4px;"></span>
					Validate Schema
				</a>
			</div>
			
			<?php if ($current_schema): ?>
				<details style="margin-top: 15px;">
					<summary style="cursor: pointer; font-weight: bold; margin-bottom: 10px;">View Current Schema JSON-LD</summary>
					<pre id="geogrow-current-schema-display" style="background: #f5f5f5; padding: 15px; overflow-x: auto; max-height: 400px; font-size: 12px; white-space: pre-wrap;"><?php echo esc_html(json_encode($current_schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)); ?></pre>
				</details>
			<?php endif; ?>
		</div>
		
		<!-- Confirm Overwrite Schema Modal -->
		<div id="geogrow-confirm-overwrite-modal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.7); z-index: 100003;">
			<div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); background: white; padding: 0; border-radius: 4px; max-width: 500px; width: 90%; box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);">
				<div style="padding: 20px; border-bottom: 1px solid #ddd;">
					<h2 style="margin: 0; color: #d63638;">⚠️ Warning: Overwrite Schema</h2>
				</div>
				<div style="padding: 20px;">
					<p style="margin: 0 0 15px 0; font-size: 14px; line-height: 1.6;">
						This action will <strong>overwrite any existing schema</strong> for this page with new schema from the API.
					</p>
					<p style="margin: 0; font-size: 13px; color: #666;">
						<span id="geogrow-confirm-action-text-meta"></span>
					</p>
				</div>
				<div style="padding: 15px 20px; border-top: 1px solid #ddd; text-align: right;">
					<button type="button" class="button" id="geogrow-confirm-cancel-btn-meta" style="margin-right: 10px;">Cancel</button>
					<button type="button" class="button button-primary" id="geogrow-confirm-proceed-btn-meta">Proceed</button>
				</div>
			</div>
		</div>

		<!-- Schema Editor Modal (reuse from JSON Sync page) -->
		<div id="geogrow-schema-modal" style="display: none;">
			<div class="geogrow-modal-overlay"></div>
			<div class="geogrow-modal-content">
				<div class="geogrow-modal-header">
					<h2 id="geogrow-modal-title"><?php echo $current_schema ? 'Edit Schema' : 'Create Schema'; ?></h2>
					<button type="button" class="geogrow-modal-close" aria-label="Close">&times;</button>
				</div>
				<div class="geogrow-modal-body">
					<div style="margin-bottom: 15px;">
						<label><strong>Schema Type:</strong></label>
						<select id="geogrow-schema-type" style="width: 100%; margin-top: 5px;">
							<option value="WebPage">WebPage</option>
							<option value="AboutPage">AboutPage</option>
							<option value="FAQPage">FAQPage</option>
							<option value="BlogPosting">BlogPosting</option>
							<option value="ServicePage">ServicePage</option>
							<option value="ContactPage">ContactPage</option>
							<option value="custom">Custom JSON-LD</option>
						</select>
					</div>
					<div style="margin-bottom: 15px;">
						<label><strong>JSON-LD Schema:</strong></label>
						<div style="position: relative;">
							<textarea id="geogrow-schema-json" rows="20" style="width: 100%; font-family: monospace; font-size: 12px; margin-top: 5px; padding-right: 80px;"></textarea>
							<button type="button" class="button button-small" id="geogrow-schema-copy-btn" style="position: absolute; top: 10px; right: 5px; z-index: 10;">
								<span class="dashicons dashicons-clipboard" style="font-size: 16px; width: 16px; height: 16px; line-height: 1; vertical-align: middle; margin-right: 4px;"></span>
								<span class="copy-btn-text">Copy</span>
							</button>
						</div>
						<p class="description" style="margin-top: 5px;">Enter valid JSON-LD schema. Use the schema type dropdown above to generate a template.</p>
					</div>
					<div id="geogrow-schema-json-error" style="display: none; color: #d63638; margin-bottom: 15px;"></div>
				</div>
				<div class="geogrow-modal-footer">
					<button type="button" class="button" id="geogrow-modal-cancel">Cancel</button>
					<button type="button" class="button button-primary" id="geogrow-modal-save">Save + Push to GEOGrow</button>
				</div>
			</div>
		</div>
		
		<script type="text/javascript">
		if (typeof jQuery === 'undefined') {
			console.error('[GEOGrow Meta Box] jQuery is not loaded!');
		} else {
			(function($) {
				'use strict';
				
				var ajaxurl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';
				
				$(document).ready(function() {
					console.log('[GEOGrow Meta Box] Script loaded');
					
					var currentPath = <?php echo json_encode($path); ?>;
					var currentSchema = <?php echo json_encode($current_schema); ?>;
					var postId = <?php echo intval($post_id); ?>;
					var currentPermalink = <?php echo json_encode($permalink); ?>;
					
					console.log('[GEOGrow Meta Box] Initialized', {
						currentPath: currentPath,
						hasSchema: !!currentSchema,
						postId: postId,
						permalink: currentPermalink
					});
					
					// Check if buttons exist
					var $editBtn = $('#geogrow-edit-schema-btn');
					var $requestBtns = $('.geogrow-resolve-schema-btn');
					var $schemaType = $('#geogrow-schema-type');
					
					console.log('[GEOGrow Meta Box] Button check:', {
						editBtn: $editBtn.length,
						requestBtns: $requestBtns.length,
						schemaType: $schemaType.length
					});
					
					if ($editBtn.length === 0) {
						console.error('[GEOGrow Meta Box] Edit Schema button not found!');
					}
					if ($requestBtns.length === 0) {
						console.error('[GEOGrow Meta Box] Request/Refresh buttons not found!');
					}
					
					// Store initial schema
					if (currentSchema) {
						$('#geogrow-schema-json').val(JSON.stringify(currentSchema, null, 2));
					}
					
					// Open modal
					$editBtn.on('click', function(e) {
						e.preventDefault();
						console.log('[GEOGrow Meta Box] Edit Schema button clicked');
						$('#geogrow-schema-modal').show();
						if (!currentSchema) {
							generateSchemaTemplate();
						}
					});
					
					// Close modal
					$('.geogrow-modal-close, #geogrow-modal-cancel, .geogrow-modal-overlay').on('click', function() {
						$('#geogrow-schema-modal').hide();
					});
					
					// Schema type change
					$schemaType.on('change', function() {
						console.log('[GEOGrow Meta Box] Schema type changed to:', $(this).val());
						if ($(this).val() !== 'custom') {
							generateSchemaTemplate();
						}
					});
					
					// Generate template
					function generateSchemaTemplate() {
						var type = $('#geogrow-schema-type').val();
						var url = <?php echo json_encode($permalink); ?>;
						var title = <?php echo json_encode(get_the_title($post_id)); ?>;
						var description = <?php echo json_encode(wp_strip_all_tags(get_the_excerpt($post_id) ?: get_bloginfo('description'))); ?>;
						
						var template = {
							"@context": "https://schema.org",
							"@type": type,
							"@id": url + "#" + type.toLowerCase(),
							"url": url,
							"name": title || "Page",
							"description": description || ""
						};
						
						if (type === 'BlogPosting' && <?php echo $post_type === 'post' ? 'true' : 'false'; ?>) {
							template.datePublished = <?php echo json_encode(get_the_date('c', $post_id)); ?>;
							template.dateModified = <?php echo json_encode(get_the_modified_date('c', $post_id)); ?>;
							<?php
							$author = get_userdata($post->post_author);
							if ($author):
							?>
							template.author = {
								"@type": "Person",
								"name": <?php echo json_encode($author->display_name); ?>
							};
							<?php endif; ?>
						}
						
						$('#geogrow-schema-json').val(JSON.stringify(template, null, 2));
						validateJSON();
					}
					
					// Validate JSON
					function validateJSON() {
						var jsonText = $('#geogrow-schema-json').val();
						var errorDiv = $('#geogrow-schema-json-error');
						
						try {
							var parsed = JSON.parse(jsonText);
							errorDiv.hide();
							return true;
						} catch (e) {
							errorDiv.text('Invalid JSON: ' + e.message).show();
							return false;
						}
					}
					
							$('#geogrow-schema-json').on('input', validateJSON);
					
					// Copy schema JSON to clipboard
					$('#geogrow-schema-copy-btn').on('click', function() {
						var $btn = $(this);
						var $btnText = $btn.find('.copy-btn-text');
						var schemaJson = $('#geogrow-schema-json').val();
						
						if (!schemaJson || schemaJson.trim() === '') {
							alert('No schema to copy. Please enter JSON-LD schema first.');
							return;
						}
						
						// Copy to clipboard
						var tempTextarea = $('<textarea>');
						$('body').append(tempTextarea);
						tempTextarea.val(schemaJson).select();
						document.execCommand('copy');
						tempTextarea.remove();
						
						// Show feedback
						var originalText = $btnText.text();
						$btnText.text('Copied!');
						$btn.addClass('button-primary');
						
						// Show toast notification
						var notice = $('<div style="position: fixed; top: 32px; right: 20px; background: #00a32a; color: white; padding: 12px 20px; border-radius: 3px; box-shadow: 0 2px 5px rgba(0,0,0,0.2); z-index: 100004; animation: slideIn 0.3s ease-out;"><strong>✓ Copied!</strong> Schema JSON copied to clipboard.</div>');
						$('body').append(notice);
						
						// Remove after 2 seconds
						setTimeout(function() {
							notice.fadeOut(300, function() {
								$(this).remove();
							});
							$btnText.text(originalText);
							$btn.removeClass('button-primary');
						}, 2000);
					});
					
					// Helper function to show toast notifications
					function showToast(message, type) {
						type = type || 'success'; // 'success' or 'error'
						var bgColor = type === 'success' ? '#00a32a' : '#d63638';
						var icon = type === 'success' ? '✓' : '✕';
						
						var toast = $('<div style="position: fixed; top: 32px; right: 20px; background: ' + bgColor + '; color: white; padding: 12px 20px; border-radius: 3px; box-shadow: 0 2px 5px rgba(0,0,0,0.2); z-index: 100005; animation: slideIn 0.3s ease-out; max-width: 400px;"><strong>' + icon + ' ' + message + '</strong></div>');
						$('body').append(toast);
						
						// Remove after 3 seconds
						setTimeout(function() {
							toast.fadeOut(300, function() {
								$(this).remove();
							});
						}, 3000);
					}
					
					// Save schema
					$('#geogrow-modal-save').on('click', function() {
						if (!validateJSON()) {
							return;
						}
						
						if (postId === 0) {
							showToast('Please save the post first before creating schema.', 'error');
							return;
						}
						
						var schemaJson = $('#geogrow-schema-json').val();
						var schemaData = JSON.parse(schemaJson);
						
						// Show loading state
						var $saveBtn = $('#geogrow-modal-save');
						var originalBtnText = $saveBtn.text();
						$saveBtn.prop('disabled', true).text('Saving...');
						
						$.ajax({
							url: <?php echo json_encode(admin_url('admin-ajax.php')); ?>,
							type: 'POST',
							data: {
								action: 'geogrow_save_page_schema',
								nonce: <?php echo json_encode(wp_create_nonce('geogrow_save_page_schema')); ?>,
								path: currentPath,
								schema: schemaData,
								post_id: postId
							},
							success: function(response) {
								$saveBtn.prop('disabled', false).text(originalBtnText);
								
								if (response.success) {
									showToast('Schema saved and pushed to GEOGrow successfully!', 'success');
									// Close modal
									$('#geogrow-schema-modal').hide();
									// Reload after a short delay to show the toast
									setTimeout(function() {
										location.reload();
									}, 1500);
								} else {
									var errorMsg = response.data && response.data.message ? response.data.message : 'Unknown error';
									showToast('Error: ' + errorMsg, 'error');
								}
							},
							error: function(xhr) {
								$saveBtn.prop('disabled', false).text(originalBtnText);
								var errorMsg = 'Error saving schema. Please try again.';
								if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
									errorMsg = xhr.responseJSON.data.message;
								}
								showToast(errorMsg, 'error');
							}
						});
					});
					
					// Request/Refresh schema from API (resolve endpoint)
					$requestBtns.on('click', function(e) {
						e.preventDefault();
						e.stopPropagation();
						console.log('[GEOGrow Meta Box] Request/Refresh button clicked');
						var pageUrl = $(this).data('page-url');
						var refresh = $(this).data('refresh') === 1 || $(this).data('refresh') === '1';
						var $btn = $(this);
						var $btnText = $btn.find('.btn-text');
						var $spinner = $btn.find('.spinner');
						var originalText = $btnText.length > 0 ? $btnText.text() : $btn.text();
						
						console.log('[GEOGrow Meta Box] Button data:', {
							pageUrl: pageUrl,
							refresh: refresh,
							hasBtnText: $btnText.length > 0,
							hasSpinner: $spinner.length > 0,
							buttonText: originalText
						});
						
						if (!pageUrl) {
							alert('Page URL is missing. Please save the post first.');
							return;
						}
						
						// Get schema type from dropdown (only for Request, not Refresh)
						var pageType = '';
						if (!refresh) {
							pageType = $('#geogrow-request-schema-type').val() || 'WebPage';
						}
						
						// Store the action details for the confirmation modal
						var actionDetails = {
							pageUrl: pageUrl,
							refresh: refresh,
							pageType: pageType,
							$btn: $btn,
							$btnText: $btnText,
							$spinner: $spinner,
							originalText: originalText
						};
						
						// Show confirmation modal
						var actionText = refresh ? 
							'<strong>Refresh</strong> will regenerate the schema from the page content, overwriting any existing schema.' :
							'<strong>Request</strong> will fetch or generate schema from the API (' + pageType + '), overwriting any existing schema.';
						$('#geogrow-confirm-action-text-meta').html(actionText);
						$('#geogrow-confirm-overwrite-modal').show();
						
						// Store action details on the proceed button
						$('#geogrow-confirm-proceed-btn-meta').off('click').on('click', function() {
							$('#geogrow-confirm-overwrite-modal').hide();
							executeResolveSchemaMeta(actionDetails);
						});
						
						// Cancel button
						$('#geogrow-confirm-cancel-btn-meta').off('click').on('click', function() {
							$('#geogrow-confirm-overwrite-modal').hide();
						});
						
						// Close on overlay click
						$('#geogrow-confirm-overwrite-modal').off('click').on('click', function(e) {
							if ($(e.target).attr('id') === 'geogrow-confirm-overwrite-modal') {
								$('#geogrow-confirm-overwrite-modal').hide();
							}
						});
					});
					
					// Execute the resolve schema action (after confirmation)
					function executeResolveSchemaMeta(actionDetails) {
						var pageUrl = actionDetails.pageUrl;
						var refresh = actionDetails.refresh;
						var pageType = actionDetails.pageType;
						var $btn = actionDetails.$btn;
						var $btnText = actionDetails.$btnText;
						var $spinner = actionDetails.$spinner;
						var originalText = actionDetails.originalText;
						
						// Disable all resolve buttons and show loading state
						$('.geogrow-resolve-schema-btn').prop('disabled', true);
						$('#geogrow-request-schema-type').prop('disabled', true);
						if ($btnText.length > 0) {
							$btnText.text(refresh ? 'Refreshing…' : 'Requesting…');
						}
						if ($spinner.length > 0) {
							$spinner.css('visibility', 'visible');
							$spinner.addClass('is-active');
						}
						
						var requestData = {
							action: 'geogrow_resolve_schema',
							nonce: '<?php echo wp_create_nonce("geogrow_resolve_schema"); ?>',
							brand_id: '<?php echo esc_js($brand_id); ?>',
							page_url: pageUrl,
							refresh: refresh ? '1' : '0'
						};
						
						// Add page_type for Request (not for Refresh)
						if (!refresh && pageType) {
							requestData.page_type = pageType;
						}
						
						$.ajax({
							url: ajaxurl,
							type: 'POST',
							data: requestData,
							timeout: 90000,
							success: function(response) {
								// Reset button state
								$('.geogrow-resolve-schema-btn').prop('disabled', false);
								$('#geogrow-request-schema-type').prop('disabled', false);
								if ($btnText.length > 0) {
									$btnText.text(originalText);
								}
								if ($spinner.length > 0) {
									$spinner.css('visibility', 'hidden');
									$spinner.removeClass('is-active');
								}
								
								if (response.success && response.data) {
									// Update the schema display
									if (response.data.jsonld) {
										currentSchema = response.data.jsonld;
										$('#geogrow-current-schema-display').text(JSON.stringify(response.data.jsonld, null, 2));
										$('#geogrow-schema-status').html('<p style="color: #00a32a;"><strong>✓ Schema Found</strong> - This page has schema that will be injected.</p>');
										$('#geogrow-edit-schema-btn').text('Edit Schema');
									}
									alert('Schema ' + (refresh ? 'refreshed' : 'requested') + ' successfully!');
									// Optionally reload to show updated data
									setTimeout(function() {
										location.reload();
									}, 1000);
								} else {
									var errorMsg = response.data && response.data.message ? response.data.message : 'Unknown error';
									alert('Error: ' + errorMsg);
								}
							},
							error: function(xhr, status, error) {
								// Reset button state
								$('.geogrow-resolve-schema-btn').prop('disabled', false);
								$('#geogrow-request-schema-type').prop('disabled', false);
								if ($btnText.length > 0) {
									$btnText.text(originalText);
								}
								if ($spinner.length > 0) {
									$spinner.css('visibility', 'hidden');
									$spinner.removeClass('is-active');
								}
								
								var errorMsg = 'Failed to resolve schema. ';
								if (status === 'timeout') {
									errorMsg += 'Request timed out (refresh can take up to 60s).';
								} else {
									var apiError = (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) ? xhr.responseJSON.data.message : (error || 'Unknown error.');
									errorMsg += apiError;
								}
								alert(errorMsg);
							}
						});
					}
					
					// GrowBot Recommend - open modal from JSON Sync page
					$('#geogrow-growbot-recommend-btn').on('click', function() {
						if (postId === 0) {
							alert('Please save the post first before generating schema.');
							return;
						}
						
						// Determine page type from post type
						var pageType = 'WebPage';
						<?php
						if ($post_id && get_post_type($post_id) === 'post') {
							echo "pageType = 'NewsArticle';";
						} else {
							echo "pageType = 'WebPage';";
						}
						?>
						
						// Trigger GrowBot modal from parent window (JSON Sync page)
						// Since we're in an iframe/meta box, we'll use AJAX directly
						$.ajax({
							url: <?php echo json_encode(admin_url('admin-ajax.php')); ?>,
							type: 'POST',
							data: {
								action: 'geogrow_generate_schema',
								nonce: <?php echo json_encode(wp_create_nonce('geogrow_generate_schema')); ?>,
								page_path: currentPath,
								page_type: pageType,
								write_to_db: false
							},
							timeout: 90000,
							beforeSend: function() {
								alert('🤖 GrowBot is analyzing your page and generating recommended JSON-LD schema...\n\nThis may take up to 60 seconds.');
							},
							success: function(response) {
								if (response.success && response.data) {
									var data = response.data;
									var generatedJson = data.generated_jsonld || data.jsonld || {};
									
									// Show results in a simple alert with option to use
									var completeness = data.metadata ? ((data.metadata.completeness * 100).toFixed(0)) : 'N/A';
									var message = 'GrowBot Analysis Complete!\n\n';
									message += 'Completeness: ' + completeness + '%\n';
									if (data.metadata && data.metadata.gaps && data.metadata.gaps.length > 0) {
										message += 'Gaps: ' + data.metadata.gaps.join(', ') + '\n\n';
									}
									message += 'Would you like to use this recommended schema?';
									
									if (confirm(message)) {
										// Use the schema - populate editor
										$('#geogrow-schema-json').val(JSON.stringify(generatedJson, null, 2));
										$('#geogrow-schema-type').val(data.page_type || pageType);
										$('#geogrow-schema-modal').show();
									}
								} else {
									alert('Error: ' + (response.data || 'Unknown error'));
								}
							},
							error: function(xhr, status, error) {
								var errorMsg = 'Failed to generate schema. ';
								if (status === 'timeout') {
									errorMsg += 'Request timed out. Please try again.';
								} else {
									errorMsg += error || 'Unknown error.';
								}
								alert(errorMsg);
							}
						});
					});
				});
			})(jQuery);
		}
		</script>
		<?php
	}

	private function get_page_schema($path, $brand_id, $permalink = null) {
		if (empty($brand_id)) {
			return null;
		}
		
		// Normalize path
		$normalized_path = $this->normalize_path($path);
		
		// Check geogrow-ai cache first
		$cached_core_pages = get_option('geogrow_ai_core_pages_cache', []);
		if (isset($cached_core_pages[$brand_id]) && isset($cached_core_pages[$brand_id]['core_pages'])) {
			foreach ($cached_core_pages[$brand_id]['core_pages'] as $page) {
				$page_path = $page['path'] ?? '';
				$page_url = $page['url'] ?? '';
				
				// Try matching by normalized path first
				if ($this->normalize_path($page_path) === $normalized_path && !empty($page['jsonld'])) {
					return $page['jsonld'];
				}
				
				// Also try matching by URL if permalink is provided
				if ($permalink && !empty($page_url)) {
					// Normalize URLs for comparison (remove trailing slashes, lowercase)
					$normalized_permalink = rtrim(strtolower($permalink), '/');
					$normalized_page_url = rtrim(strtolower($page_url), '/');
					
					if ($normalized_permalink === $normalized_page_url && !empty($page['jsonld'])) {
						return $page['jsonld'];
					}
					
					// Also try extracting path from page URL and comparing
					$page_url_path = parse_url($page_url, PHP_URL_PATH);
					if ($page_url_path && $this->normalize_path($page_url_path) === $normalized_path && !empty($page['jsonld'])) {
						return $page['jsonld'];
					}
				}
			}
		}
		
		return null;
	}

	private function normalize_path($path) {
		$path = trim($path, '/');
		return strtolower($path);
	}

	public function ajax_get_page_schema() {
		check_ajax_referer('geogrow_get_page_schema', 'nonce');
		
		if (!current_user_can('edit_posts')) {
			wp_send_json_error('Unauthorized');
			return;
		}
		
		$path = sanitize_text_field($_POST['path'] ?? '');
		$post_id = intval($_POST['post_id'] ?? 0);
		$brand_id = get_option('geogrow_ai_current_brand_id', '');
		
		// Get permalink if post ID is provided
		$permalink = null;
		if ($post_id) {
			$permalink = get_permalink($post_id);
		}
		
		$schema = $this->get_page_schema($path, $brand_id, $permalink);
		
		if ($schema) {
			wp_send_json_success($schema);
		} else {
			wp_send_json_success(null);
		}
	}

	public function ajax_save_page_schema() {
		check_ajax_referer('geogrow_save_page_schema', 'nonce');
		
		if (!current_user_can('edit_posts')) {
			wp_send_json_error('Unauthorized');
			return;
		}
		
		$path = sanitize_text_field($_POST['path'] ?? '');
		$schema = json_decode(stripslashes($_POST['schema'] ?? '{}'), true);
		$brand_id = get_option('geogrow_ai_current_brand_id', '');
		
		if (empty($brand_id)) {
			wp_send_json_error('Brand ID not configured');
			return;
		}
		
		if (empty($schema) || !is_array($schema)) {
			wp_send_json_error('Invalid schema data');
			return;
		}
		
		// Save to GEOGrow API using page-update endpoint
		$api_key = get_option('geogrow_ai_geogrow_api_key', '');
		$is_local = get_option('geogrow_ai_is_local', '0') === '1';
		$base_url = $is_local ? 'http://localhost:3000/api/v1' : 'https://api.geogrow.ai/api/v1';
		$save_url = $base_url . '/schema';
		
		$post_id = intval($_POST['post_id'] ?? 0);
		$permalink = $post_id ? get_permalink($post_id) : '';
		$page_type = $post_id ? get_post_type($post_id) : '';
		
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
				'path' => $path,
				'jsonld' => $schema,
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
					$schema = $api_data['jsonld']; // Use API response if available
				}
			}
		}
		
		// Normalize path
		$normalized_path = $this->normalize_path($path);
		
		// Get current cache
		$cached_core_pages = get_option('geogrow_ai_core_pages_cache', []);
		
		if (!isset($cached_core_pages[$brand_id])) {
			$cached_core_pages[$brand_id] = array('core_pages' => array());
		}
		
		// Find and update existing page or add new one
		$found = false;
		if (isset($cached_core_pages[$brand_id]['core_pages'])) {
			foreach ($cached_core_pages[$brand_id]['core_pages'] as &$page) {
				if ($this->normalize_path($page['path'] ?? '') === $normalized_path) {
					$page['jsonld'] = $schema;
					$page['has_schema'] = true;
					$found = true;
					break;
				}
			}
		}
		
		if (!$found) {
			// Add new page entry
			$cached_core_pages[$brand_id]['core_pages'][] = array(
				'path' => $path,
				'url' => $permalink,
				'page_type' => $page_type,
				'jsonld' => $schema,
				'has_schema' => true,
			);
		}
		
		// Save back to cache
		update_option('geogrow_ai_core_pages_cache', $cached_core_pages);
		
		if ($api_success) {
			wp_send_json_success('Schema saved successfully to GEOGrow API and local cache.');
		} else {
			wp_send_json_success('Schema saved to local cache. API sync may have failed - check your connection.');
		}
	}

	private function get_inline_script() {
		return '';
	}

	private function get_inline_styles() {
		return '
		#geogrow-schema-modal {
			position: fixed;
			top: 0;
			left: 0;
			width: 100%;
			height: 100%;
			z-index: 100000;
		}
		.geogrow-modal-overlay {
			position: absolute;
			top: 0;
			left: 0;
			width: 100%;
			height: 100%;
			background: rgba(0, 0, 0, 0.7);
		}
		.geogrow-modal-content {
			position: absolute;
			top: 50%;
			left: 50%;
			transform: translate(-50%, -50%);
			background: #fff;
			width: 90%;
			max-width: 800px;
			max-height: 90vh;
			display: flex;
			flex-direction: column;
			box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
		}
		.geogrow-modal-header {
			padding: 20px;
			border-bottom: 1px solid #ddd;
			display: flex;
			justify-content: space-between;
			align-items: center;
		}
		.geogrow-modal-header h2 {
			margin: 0;
		}
		.geogrow-modal-close {
			background: none;
			border: none;
			font-size: 24px;
			cursor: pointer;
			color: #666;
		}
		.geogrow-modal-body {
			padding: 20px;
			overflow-y: auto;
			flex: 1;
		}
		.geogrow-modal-footer {
			padding: 15px 20px;
			border-top: 1px solid #ddd;
			text-align: right;
		}
		.geogrow-modal-footer .button {
			margin-left: 10px;
		}
		.geogrow-resolve-schema-btn {
			position: relative;
			display: inline-flex;
			align-items: center;
			justify-content: center;
		}
		.geogrow-resolve-schema-btn .dashicons {
			display: inline-block;
		}
		.geogrow-resolve-schema-btn .spinner {
			display: inline-block;
			width: 16px;
			height: 16px;
			margin: 0;
			vertical-align: middle;
			border: 2px solid #f3f3f3;
			border-top: 2px solid #2271b1;
			border-radius: 50%;
		}
		.geogrow-resolve-schema-btn .spinner.is-active {
			animation: spin 0.8s linear infinite;
		}
		.geogrow-resolve-schema-btn:disabled {
			opacity: 0.6;
			cursor: not-allowed;
		}
		@keyframes spin {
			0% { transform: rotate(0deg); }
			100% { transform: rotate(360deg); }
		}
		@keyframes slideIn {
			from {
				transform: translateX(100%);
				opacity: 0;
			}
			to {
				transform: translateX(0);
				opacity: 1;
			}
		}
		';
	}
}

