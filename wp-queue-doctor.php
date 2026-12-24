<?php
/**
 * Plugin Name: WP Queue Doctor
 * Description: Read-only Action Scheduler storage and recent-job diagnostics with private JSON snapshots.
 * Version: 0.1.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Queue Doctor contributors
 * License: GPL-2.0-or-later
 * Text Domain: wp-queue-doctor
 */
namespace WPQueueDoctor;

if (!defined('ABSPATH')) {
    exit;
}
require_once __DIR__ . '/includes/snapshot.php';

function register_page(): void {
    add_management_page('WP Queue Doctor', 'Queue Doctor', 'manage_options', 'wp-queue-doctor', __NAMESPACE__ . '\\render_page');
}
add_action('admin_menu', __NAMESPACE__ . '\\register_page');
add_action('admin_post_wpqd_export', __NAMESPACE__ . '\\export_snapshot');

function current_snapshot(): array {
    global $wpdb;
    return capture($wpdb, time());
}

function format_bytes($bytes): string {
    return $bytes === null ? 'Unavailable' : size_format($bytes, 2);
}

function export_snapshot(): void {
    if (!current_user_can('manage_options')) {
        wp_die('Insufficient permissions.', '', ['response' => 403]);
    }
    check_admin_referer('wpqd_export');
    $json = wp_json_encode(current_snapshot(), JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) {
        wp_die('Snapshot encoding failed.', '', ['response' => 500]);
    }
    nocache_headers();
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="wp-queue-doctor-' . gmdate('Ymd-His') . '.json"');
    header('X-Content-Type-Options: nosniff');
    echo $json;
    exit;
}

function render_page(): void {
    if (!current_user_can('manage_options')) {
        wp_die('Insufficient permissions.', '', ['response' => 403]);
    }
    $r = current_snapshot();
    echo '<div class="wrap"><h1>WP Queue Doctor</h1>';
    echo '<p>Read-only diagnostic snapshot. No tasks are run, cancelled, repaired, deleted or rescheduled by this plugin. Table sizes and row estimates come from database metadata; samples are not whole-queue totals.</p>';
    echo '<p><strong>Captured (UTC):</strong> ' . esc_html($r['captured_utc']) . '</p>';
    foreach ($r['warnings'] as $warning) {
        echo '<div class="notice notice-warning inline"><p>' . esc_html($warning) . '</p></div>';
    }
    echo '<h2>Storage footprint</h2><table class="widefat striped"><thead><tr><th>Table</th><th>Engine</th><th>Estimated rows</th><th>Data</th><th>Indexes</th></tr></thead><tbody>';
    foreach ($r['tables'] as $name => $row) {
        echo '<tr><th scope="row">' . esc_html($name) . '</th>';
        if ($row === null) {
            echo '<td colspan="4">Unavailable</td></tr>';
            continue;
        }
        echo '<td>' . esc_html($row['engine']) . '</td><td>' . esc_html($row['estimated_rows'] === null ? 'Unavailable' : number_format_i18n($row['estimated_rows'])) . '</td><td>' . esc_html(format_bytes($row['data_bytes'])) . '</td><td>' . esc_html(format_bytes($row['index_bytes'])) . '</td></tr>';
    }
    echo '</tbody></table><h2>Recent actions</h2>';
    if ($r['actions'] !== null) {
        $a = $r['actions'];
        echo '<p>Newest ' . esc_html((string) $a['sampled']) . ' actions by ID. Pending more than 15 minutes past scheduled UTC time: <strong>' . esc_html((string) $a['overdue_pending']) . '</strong>. This is an advisory threshold, not an error verdict.</p><ul>';
        foreach ((array) $a['statuses'] as $status => $count) {
            echo '<li>' . esc_html((string) $status) . ': ' . esc_html((string) $count) . '</li>';
        }
        echo '</ul><table class="widefat striped"><thead><tr><th>Hook</th><th>Sampled</th><th>Failed</th><th>Overdue pending</th></tr></thead><tbody>';
        foreach ($a['hooks'] as $row) {
            echo '<tr><th scope="row"><code>' . esc_html($row['hook']) . '</code></th><td>' . esc_html((string) $row['sampled']) . '</td><td>' . esc_html((string) $row['failed']) . '</td><td>' . esc_html((string) $row['overdue_pending']) . '</td></tr>';
        }
        echo '</tbody></table>';
    } else {
        echo '<p>No action sample available.</p>';
    }
    echo '<h2>Recent log activity</h2>';
    if ($r['logs'] !== null) {
        echo '<p>Newest ' . esc_html((string) $r['logs']['sampled']) . ' log rows by ID. ' . esc_html((string) $r['logs']['missing_action']) . ' lack a matching action in this snapshot; these may be transient cleanup races. Log entries can have several rows per action.</p><table class="widefat striped"><thead><tr><th>Hook</th><th>Sampled log entries</th></tr></thead><tbody>';
        foreach ($r['logs']['hooks'] as $row) {
            echo '<tr><th scope="row"><code>' . esc_html($row['hook']) . '</code></th><td>' . esc_html((string) $row['sampled_logs']) . '</td></tr>';
        }
        echo '</tbody></table>';
    } else {
        echo '<p>No log sample available.</p>';
    }
    echo '<h2>Investigate before cleaning</h2><ol><li>Look up repeated failed or overdue hooks in your scheduled actions screen. Identify the plugin owning the hook; do not infer ownership from its name alone.</li><li>Check queue runner and WP-Cron health. Fix the cause before removing old data.</li><li>Take a verified backup before any destructive maintenance. Use the supported Action Scheduler tools and follow the plugin maintainer’s advice.</li><li>Capture this report again later to compare the storage footprint.</li></ol>';
    echo '<p>Exports omit site URL, credentials, action arguments, individual action IDs and log messages. Hook names may still disclose custom plugin details; inspect before sharing. No telemetry or scheduled collection.</p>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="wpqd_export">';
    wp_nonce_field('wpqd_export');
    submit_button('Download fresh JSON snapshot', 'secondary');
    echo '</form></div>';
}
