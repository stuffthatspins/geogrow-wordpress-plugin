<?php
if (!defined('ABSPATH') || !is_admin()) {
	exit;
}

class GEOGrow_AI_Remote_Publish_Log_Admin {
	private function ensure_table_exists() {
		global $wpdb;
		$table = $wpdb->prefix . 'geogrow_ai_remote_publish_log';
		$exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table));
		if ($exists === $table) {
			return;
		}

		$charset_collate = $wpdb->get_charset_collate();
		$sql = "CREATE TABLE IF NOT EXISTS `$table` (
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

	public function display_page() {
		if (!current_user_can('manage_options')) {
			wp_die('Unauthorized');
		}

		$this->ensure_table_exists();

		global $wpdb;
		$table = $wpdb->prefix . 'geogrow_ai_remote_publish_log';

		$limit = isset($_GET['limit']) ? sanitize_text_field($_GET['limit']) : '50';
		if ($limit === 'all' || $limit === '') {
			$limit_num = 500;
		} else {
			$limit_num = absint($limit);
			if ($limit_num < 1) $limit_num = 1;
			if ($limit_num > 500) $limit_num = 500;
		}

		$post_id = isset($_GET['post_id']) ? absint($_GET['post_id']) : 0;

		$where = array();
		$args = array();

		if ($post_id) {
			$where[] = 'post_id = %d';
			$args[] = $post_id;
		}

		$sql = "SELECT id, action, external_id, post_id, post_type, status, success, message, request_ip, created_at
		        FROM {$table}";
		if (!empty($where)) {
			$sql .= ' WHERE ' . implode(' AND ', $where);
		}
		$sql .= ' ORDER BY id DESC LIMIT %d';
		$args[] = $limit_num;

		$rows = $wpdb->get_results($wpdb->prepare($sql, $args));

		?>
		<div class="wrap">
			<h2>Remote Publish Post Log</h2>
			<p class="description">Logs of remote publishing activity (create/update/status changes, scheduling, errors).</p>

			<form method="get" style="margin: 16px 0;">
				<input type="hidden" name="page" value="geogrow-ai" />
				<input type="hidden" name="subpage" value="post-log" />

				<div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
					<label style="margin: 0;">
						<strong>limit</strong>
						<select name="limit" style="margin-left: 6px;">
							<option value="all" <?php selected($limit, 'all'); ?>>All</option>
							<?php foreach ([25, 50, 100, 200] as $n): ?>
								<option value="<?php echo esc_attr($n); ?>" <?php selected($limit, (string) $n); ?>><?php echo esc_html($n); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<?php submit_button('Filter', 'primary', '', false); ?>
					<a class="button" href="<?php echo esc_url(admin_url('admin.php?page=geogrow-ai&subpage=post-log')); ?>">Reset</a>
				</div>
			</form>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th style="width: 70px;">ID</th>
						<th style="width: 110px;">Time</th>
						<th style="width: 110px;">Action</th>
						<th style="width: 90px;">Success</th>
						<th style="width: 140px;">external_id</th>
						<th style="width: 80px;">post_id</th>
						<th style="width: 90px;">type</th>
						<th style="width: 90px;">status</th>
						<th>Message</th>
						<th style="width: 140px;">IP</th>
						<th style="width: 120px;">Actions</th>
					</tr>
				</thead>
				<tbody>
					<?php if (empty($rows)): ?>
						<tr><td colspan="11">No log entries found.</td></tr>
					<?php else: ?>
						<?php foreach ($rows as $r): ?>
							<?php
							$edit_url = $r->post_id ? get_edit_post_link($r->post_id, 'raw') : null;
							$view_url = $r->post_id ? get_permalink($r->post_id) : null;
							?>
							<tr>
								<td><?php echo esc_html($r->id); ?></td>
								<td><?php echo esc_html($r->created_at); ?></td>
								<td><?php echo esc_html($r->action); ?></td>
								<td><?php echo $r->success ? '<span style="color:#00a32a;font-weight:600;">Yes</span>' : '<span style="color:#d63638;font-weight:600;">No</span>'; ?></td>
								<td><code><?php echo esc_html((string) $r->external_id); ?></code></td>
								<td><?php echo $r->post_id ? esc_html($r->post_id) : '—'; ?></td>
								<td><?php echo esc_html((string) $r->post_type); ?></td>
								<td><?php echo esc_html((string) $r->status); ?></td>
								<td><?php echo esc_html((string) $r->message); ?></td>
								<td><?php echo esc_html((string) $r->request_ip); ?></td>
								<td>
									<?php if ($edit_url): ?>
										<a href="<?php echo esc_url($edit_url); ?>" target="_blank" rel="noopener noreferrer" class="button button-small" style="margin-right: 4px;">
											Edit
										</a>
									<?php else: ?>
										<span class="button button-small" style="opacity: 0.5; cursor: not-allowed;" title="No post ID available">Edit</span>
									<?php endif; ?>
									<?php if ($view_url): ?>
										<a href="<?php echo esc_url($view_url); ?>" target="_blank" rel="noopener noreferrer" class="button button-small">
											View
										</a>
									<?php else: ?>
										<span class="button button-small" style="opacity: 0.5; cursor: not-allowed;" title="No post ID available">View</span>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}

