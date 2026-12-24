<?php
// Execute only with wp eval-file in a disposable CI installation.
if (getenv('WPQD_CI_DISPOSABLE') !== '1' || !defined('WP_CLI') || !WP_CLI || !defined('DB_NAME') || DB_NAME !== 'wpqd_test') {
    throw new RuntimeException('Refusing to run outside disposable wpqd_test.');
}
if (!function_exists('as_schedule_single_action')) {
    throw new RuntimeException('Action Scheduler not available');
}
global $wpdb;
$id = as_schedule_single_action(time() + 86400, 'wpqd_ci_probe', [], 'wpqd_ci');
if (!$id) {
    throw new RuntimeException('Unable to create fixture action');
}
$report = \WPQueueDoctor\capture($wpdb, time());
if ($report['tables']['actionscheduler_actions'] === null || $report['tables']['actionscheduler_logs'] === null || $report['actions'] === null || $report['logs'] === null) {
    throw new RuntimeException('Missing Action Scheduler metadata or data samples: ' . implode('; ', $report['warnings']));
}
$found = false;
foreach ($report['actions']['hooks'] as $row) {
    if ($row['hook'] === 'wpqd_ci_probe' && $row['sampled'] >= 1) {
        $found = true;
    }
}
if (!$found) {
    throw new RuntimeException('Fixture not in sampled actions');
}
$status = $wpdb->get_var($wpdb->prepare('SELECT status FROM %i WHERE action_id = %d', $wpdb->prefix . 'actionscheduler_actions', $id));
if ($status !== 'pending') {
    throw new RuntimeException('Read-only capture unexpectedly changed fixture status');
}
WP_CLI::success('Real WordPress and Action Scheduler database snapshot passed.');
