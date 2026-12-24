<?php
require_once __DIR__ . '/../includes/snapshot.php';
use function WPQueueDoctor\capture;
use function WPQueueDoctor\parse_utc;
use function WPQueueDoctor\summarize_actions;
use function WPQueueDoctor\summarize_logs;

function eq($actual, $expected, $message) {
    if ($actual !== $expected) {
        throw new RuntimeException($message . ': expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
    $GLOBALS['checks'] = ($GLOBALS['checks'] ?? 0) + 1;
}

$now = strtotime('2026-12-24 12:00:00 UTC');
eq(parse_utc('2026-12-24 11:00:00'), $now - 3600, 'UTC parse');
eq(parse_utc('0000-00-00 00:00:00'), null, 'zero date');
eq(parse_utc('2026-02-31 00:00:00'), null, 'invalid date');
eq(parse_utc(null), null, 'null date');

$actions = [
    ['hook' => 'sync', 'status' => 'failed', 'scheduled_date_gmt' => '2026-12-24 11:00:00'],
    ['hook' => 'sync', 'status' => 'pending', 'scheduled_date_gmt' => '2026-12-24 11:00:00'],
    ['hook' => 'future', 'status' => 'pending', 'scheduled_date_gmt' => '2026-12-24 13:00:00'],
    ['hook' => '<html>', 'status' => 'complete', 'scheduled_date_gmt' => '2026-12-24 09:00:00'],
    ['hook' => 'recent', 'status' => 'pending', 'scheduled_date_gmt' => '2026-12-24 11:46:00'],
    ['hook' => 'unknown', 'status' => 'pending', 'scheduled_date_gmt' => null],
];
$r = summarize_actions($actions, $now);
eq($r['sampled'], 6, 'sample count');
eq($r['overdue_pending'], 1, 'only overdue pending');
eq($r['hooks'][0]['hook'], 'sync', 'sort failed and overdue');
eq($r['hooks'][0]['failed'], 1, 'failed count');
eq($r['oldest_sampled_overdue_utc'], gmdate('c', $now - 3600), 'oldest');
eq($r['statuses']->pending, 4, 'pending count');
eq(summarize_actions([], $now)['oldest_sampled_overdue_utc'], null, 'empty no date');
$logs = [
    ['matched_action_id' => '1', 'hook' => 'sync'],
    ['matched_action_id' => '1', 'hook' => 'sync'],
    ['matched_action_id' => null, 'hook' => null],
    ['matched_action_id' => '2', 'hook' => 'other'],
];
$l = summarize_logs($logs);
eq($l['sampled'], 4, 'log count');
eq($l['missing_action'], 1, 'missing action');
eq($l['hooks'][0]['sampled_logs'], 2, 'log attribution');

define('ARRAY_A', 'ARRAY_A');
class FakeDB {
    public $prefix = 'example_';
    public $last_error = '';
    public $queries = [];
    public $args = [];
    public $suppressed = false;
    public $responses = [];
    public function suppress_errors($value) {
        $prior = $this->suppressed;
        $this->suppressed = $value;
        return $prior;
    }
    public function prepare($sql, ...$args) {
        $this->queries[] = $sql;
        $this->args[] = $args;
        return $sql;
    }
    public function get_results($sql, $mode) {
        $res = array_shift($this->responses);
        if ($res instanceof Throwable) throw $res;
        $this->last_error = $res['error'] ?? '';
        return $res['rows'] ?? null;
    }
}
$db = new FakeDB;
$db->responses = [
    ['rows' => [
        ['Name' => 'example_actionscheduler_actions', 'Rows' => 100, 'Engine' => 'InnoDB', 'Data_length' => 1024, 'Index_length' => 512],
        ['Name' => 'example_actionscheduler_logs', 'Rows' => 500, 'Engine' => 'InnoDB', 'Data_length' => 2048, 'Index_length' => null]
    ]],
    ['rows' => $actions], ['rows' => $logs],
];
$r = capture($db, $now);
eq($r['format'], 'wp-queue-doctor/1', 'format');
eq($r['tables']['actionscheduler_actions']['estimated_rows'], 100, 'metadata rows');
eq($r['tables']['actionscheduler_logs']['index_bytes'], null, 'unknown index');
eq($r['tables']['actionscheduler_claims'], null, 'absent claims');
eq($r['actions']['sampled'], 6, 'action sampling');
eq($r['logs']['sampled'], 4, 'log sampling');
eq(count($db->queries), 3, 'three reads');
eq($db->args[1], ['example_actionscheduler_actions', 1500], 'custom prefix bounded action sample');
eq($db->args[2][1], 1500, 'bounded log sample');
eq($db->suppressed, false, 'error preference restored');
foreach ($db->queries as $query) {
    eq((bool) preg_match('/^(SELECT|SHOW)\b/i', $query), true, 'read-only SQL');
}
eq(strpos($db->queries[1], 'args'), false, 'no action arguments');
eq(strpos($db->queries[2], 'message'), false, 'no log messages');
$db = new FakeDB;
$db->responses = [['rows' => [], 'error' => 'Permission denied']];
$r = capture($db, $now);
eq($r['actions'], null, 'action unavailable not zero');
eq(count($r['warnings']), 2, 'metadata and action warning');
eq(count($db->queries), 1, 'no sampling without table metadata');
$db = new FakeDB;
$db->suppressed = true;
$db->responses = [new RuntimeException('unexpected')];
try { capture($db, $now); throw new LogicException('exception expected'); } catch (RuntimeException $e) {
    eq($e->getMessage(), 'unexpected', 'exception propagated');
    eq($db->suppressed, true, 'prior suppression restored on exception');
}
echo 'PHP assertions passed: ' . $GLOBALS['checks'] . PHP_EOL;
