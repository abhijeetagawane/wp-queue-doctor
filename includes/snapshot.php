<?php
namespace WPQueueDoctor;

const SAMPLE_LIMIT = 1500;
const TABLE_SUFFIXES = ['actionscheduler_actions', 'actionscheduler_logs', 'actionscheduler_claims', 'actionscheduler_groups'];

/** Convert only valid, non-zero Action Scheduler UTC timestamps. */
function parse_utc(?string $date): ?int {
    if (!$date || $date === '0000-00-00 00:00:00') {
        return null;
    }
    $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $date, new \DateTimeZone('UTC'));
    if (!$parsed || $parsed->format('Y-m-d H:i:s') !== $date) {
        return null;
    }
    return $parsed->getTimestamp();
}

function summarize_actions(array $rows, int $now): array {
    $statuses = [];
    $hooks = [];
    $overdue = 0;
    $oldest = null;
    foreach ($rows as $row) {
        $status = (string) $row['status'];
        $hook = (string) $row['hook'];
        $statuses[$status] = ($statuses[$status] ?? 0) + 1;
        if (!isset($hooks[$hook])) {
            $hooks[$hook] = ['hook' => $hook, 'sampled' => 0, 'failed' => 0, 'overdue_pending' => 0];
        }
        $hooks[$hook]['sampled']++;
        if ($status === 'failed') {
            $hooks[$hook]['failed']++;
        }
        $due = parse_utc($row['scheduled_date_gmt'] ?? null);
        if ($status === 'pending' && $due !== null && $due < $now - 900) {
            $overdue++;
            $hooks[$hook]['overdue_pending']++;
            $oldest = $oldest === null ? $due : min($oldest, $due);
        }
    }
    ksort($statuses);
    $hooks = array_values($hooks);
    usort($hooks, function ($a, $b) {
        return ($b['failed'] <=> $a['failed'])
            ?: ($b['overdue_pending'] <=> $a['overdue_pending'])
            ?: ($b['sampled'] <=> $a['sampled'])
            ?: strcmp($a['hook'], $b['hook']);
    });
    return [
        'sampled' => count($rows),
        'statuses' => (object) $statuses,
        'overdue_pending' => $overdue,
        'oldest_sampled_overdue_utc' => $oldest === null ? null : gmdate('c', $oldest),
        'hooks' => array_slice($hooks, 0, 25),
    ];
}

function summarize_logs(array $rows): array {
    $counts = [];
    $missing = 0;
    foreach ($rows as $row) {
        if ($row['matched_action_id'] === null) {
            $missing++;
            continue;
        }
        $hook = (string) $row['hook'];
        $counts[$hook] = ($counts[$hook] ?? 0) + 1;
    }
    $hooks = [];
    foreach ($counts as $hook => $count) {
        $hooks[] = ['hook' => (string) $hook, 'sampled_logs' => $count];
    }
    usort($hooks, function ($a, $b) {
        return ($b['sampled_logs'] <=> $a['sampled_logs']) ?: strcmp($a['hook'], $b['hook']);
    });
    return ['sampled' => count($rows), 'missing_action' => $missing, 'hooks' => array_slice($hooks, 0, 25)];
}

/** All reads are explicitly bounded; no raw action arguments or log messages. */
function capture($db, int $now): array {
    $names = [];
    foreach (TABLE_SUFFIXES as $suffix) {
        $names[$suffix] = $db->prefix . $suffix;
    }
    $placeholders = implode(', ', array_fill(0, count($names), '%s'));
    $tables = [];
    $warnings = [];
    // Do not change the global wpdb error-display preference; restore it immediately.
    $previous = $db->suppress_errors(true);
    try {
        $meta = $db->get_results($db->prepare(
            "SHOW TABLE STATUS WHERE Name IN ($placeholders)",
            ...array_values($names)
        ), ARRAY_A);
        if ($db->last_error || !is_array($meta)) {
            $warnings[] = 'Table metadata unavailable. Ask your host about SHOW TABLE STATUS permissions.';
            $meta = [];
        }
        $by_name = [];
        foreach ($meta as $row) {
            $by_name[$row['Name']] = $row;
        }
        foreach ($names as $suffix => $full) {
            if (!isset($by_name[$full])) {
                $tables[$suffix] = null;
                continue;
            }
            $row = $by_name[$full];
            $tables[$suffix] = [
                'engine' => (string) ($row['Engine'] ?? ''),
                'estimated_rows' => isset($row['Rows']) ? (int) $row['Rows'] : null,
                'data_bytes' => isset($row['Data_length']) ? (int) $row['Data_length'] : null,
                'index_bytes' => isset($row['Index_length']) ? (int) $row['Index_length'] : null,
            ];
        }
        $actions = null;
        $logs = null;
        if ($tables['actionscheduler_actions'] === null) {
            $warnings[] = 'Custom Action Scheduler action table not found or not visible; legacy post storage is not supported.';
        } else {
            $rows = $db->get_results($db->prepare(
                'SELECT action_id, hook, status, scheduled_date_gmt FROM %i ORDER BY action_id DESC LIMIT %d',
                $names['actionscheduler_actions'], SAMPLE_LIMIT
            ), ARRAY_A);
            if ($db->last_error || !is_array($rows)) {
                $warnings[] = 'Action sample unavailable. Verify table schema and read permission.';
            } else {
                $actions = summarize_actions($rows, $now);
            }
            if ($tables['actionscheduler_logs'] !== null) {
                $rows = $db->get_results($db->prepare(
                    'SELECT a.action_id AS matched_action_id, a.hook FROM (SELECT log_id, action_id FROM %i ORDER BY log_id DESC LIMIT %d) AS recent LEFT JOIN %i AS a ON a.action_id = recent.action_id',
                    $names['actionscheduler_logs'], SAMPLE_LIMIT, $names['actionscheduler_actions']
                ), ARRAY_A);
                if ($db->last_error || !is_array($rows)) {
                    $warnings[] = 'Log sample unavailable. Verify table schema and read permission.';
                } else {
                    $logs = summarize_logs($rows);
                }
            } else {
                $warnings[] = 'Log table not found or not visible.';
            }
        }
        return [
            'format' => 'wp-queue-doctor/1',
            'captured_utc' => gmdate('c', $now),
            'sample_limit' => SAMPLE_LIMIT,
            'tables' => $tables,
            'actions' => $actions,
            'logs' => $logs,
            'warnings' => $warnings,
        ];
    } finally {
        $db->suppress_errors($previous);
    }
}
