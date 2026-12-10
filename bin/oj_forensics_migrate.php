<?php
// 提交过程证据：补齐 oj_problems / oj_submissions 字段
// 用法：php bin/oj_forensics_migrate.php

require __DIR__ . '/../vendor/autoload.php';

$app = new \think\App(__DIR__ . '/..');
$app->initialize();

\app\service\OjForensics::ensureSchema();

$prefix = config('database.connections.' . config('database.default') . '.prefix', 'cs_');
$subColumns = [];
foreach (\think\facade\Db::query('PRAGMA table_info(`' . $prefix . 'oj_submissions`)') as $row) {
    $subColumns[] = $row['name'];
}
$problemColumns = [];
foreach (\think\facade\Db::query('PRAGMA table_info(`' . $prefix . 'oj_problems`)') as $row) {
    $problemColumns[] = $row['name'];
}

$expect = ['paste_count', 'pasted_chars', 'typed_chars', 'edit_span', 'edit_active', 'watermark_ok', 'ua', 'session_token'];
$missing = array_values(array_diff($expect, $subColumns));
if ($missing || !in_array('watermark', $problemColumns, true)) {
    fwrite(STDERR, '缺列：' . implode(',', array_merge($missing, in_array('watermark', $problemColumns, true) ? [] : ['watermark'])) . PHP_EOL);
    exit(1);
}

echo 'OK oj_submissions=' . implode(',', $expect) . PHP_EOL;
echo 'OK oj_problems=watermark' . PHP_EOL;
