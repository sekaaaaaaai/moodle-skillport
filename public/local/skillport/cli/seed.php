<?php
// SPDX-License-Identifier: GPL-3.0-or-later

/**
 * Install original SkillPort courses through the Moodle course, question and completion APIs.
 *
 * @package local_skillport
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
define('CLI_SCRIPT', true);

require(dirname(__DIR__, 3) . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once(__DIR__ . '/seedlib.php');

[$options, $extra] = cli_get_params(['help' => false, 'dry-run' => false], ['h' => 'help']);
if ($extra) {
    cli_error('不明な引数: ' . implode(' ', $extra));
}
if ($options['help']) {
    cli_writeln("SkillPort の日本語教材6コースを作成します。既存のコースは変更しません。\n"
        . "  php public/local/skillport/cli/seed.php [--dry-run]\n");
    exit;
}

$catalog = require(__DIR__ . '/courses.php');
\core\session\manager::set_user(get_admin());
$PAGE->set_context(\core\context\system::instance());
if (!$options['dry-run'] && (empty($CFG->enablecompletion) || empty($CFG->enableavailability) || !enrol_is_enabled('self'))) {
    cli_error('サイト管理で「完了トラッキング」「利用制限」「自己登録」を有効にしてから実行してください。');
}

$lock = \core\lock\lock_config::get_lock_factory('local_skillport')->get_lock('seed', 30);
if (!$lock) {
    cli_error('別の教材セットアップが実行中です。完了後に再実行してください。');
}
try {
    foreach ($catalog as $data) {
        if ($DB->record_exists('course', ['shortname' => $data['shortname']]) ||
                $DB->record_exists('course', ['idnumber' => 'skillport:' . $data['id']])) {
            cli_writeln('既存のためスキップ: ' . $data['shortname']);
            continue;
        }
        if ($options['dry-run']) {
            cli_writeln('作成予定: ' . $data['shortname'] . ' ' . $data['title']);
            continue;
        }
        $transaction = $DB->start_delegated_transaction();
        try {
            $course = skillport_course($data);
            $transaction->allow_commit();
        } catch (Throwable $error) {
            $transaction->rollback($error);
            throw $error;
        }
        cli_writeln('作成: ' . $course->shortname . ' ' . $course->fullname);
    }
} finally {
    $lock->release();
}
