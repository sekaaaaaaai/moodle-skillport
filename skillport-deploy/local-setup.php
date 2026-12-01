<?php
// Japanese course defaults for new sites and an optional loopback-only demo learner.
define('CLI_SCRIPT', true);
require dirname(__DIR__) . '/config.php';
require_once($CFG->libdir . '/componentlib.class.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->libdir . '/enrollib.php');

if (($argv[1] ?? '') === '--prepare') {
    prepare_local_defaults();
    exit;
}

function prepare_local_defaults(): void {
    global $CFG;
    if (!file_exists($CFG->dataroot . '/lang/ja/langconfig.php')) {
        make_upload_directory('lang');
        $installer = new lang_installer('ja');
        $installer->run();
        if (!file_exists($CFG->dataroot . '/lang/ja/langconfig.php')) {
            throw new RuntimeException('日本語言語パックをインストールできませんでした。download.moodle.org への接続を確認して再実行してください。');
        }
        get_string_manager()->reset_caches();
    }
    if (!get_config('local_skillport', 'localdefaultsapplied')) {
        set_config('lang', 'ja');
        set_config('timezone', 'Asia/Tokyo');
        set_config('autolang', 0);
        $portalpath = '/local/skillport/index.php';
        set_config('defaulthomepage', $portalpath);
        $menu = (string) get_config('core', 'custommenuitems');
        $hasportal = false;
        foreach (preg_split('/\R/', $menu) as $item) {
            $fields = explode('|', $item);
            if (trim($fields[1] ?? '') === $portalpath) {
                $hasportal = true;
                break;
            }
        }
        if (!$hasportal) {
            set_config('custommenuitems', rtrim($menu) . ($menu === '' ? '' : "\n") . '学習ポータル|' . $portalpath);
        }
        set_config('enablecompletion', 1);
        set_config('enableavailability', 1);
        $enrolments = explode(',', (string) get_config('core', 'enrol_plugins_enabled'));
        foreach (['manual', 'self'] as $method) {
            if (!in_array($method, $enrolments, true)) {
                $enrolments[] = $method;
            }
        }
        set_config('enrol_plugins_enabled', implode(',', array_filter($enrolments)));
        $admin = get_admin();
        user_update_user((object) ['id' => $admin->id, 'lang' => 'ja'], false, false);
        set_config('localdefaultsapplied', 1, 'local_skillport');
    }
}

if (getenv('SKILLPORT_MODE') !== 'local') {
    throw new RuntimeException('試用受講者はローカルモードでのみ作成できます。');
}
$password = trim(stream_get_contents(STDIN));
if ($password === '') {
    throw new RuntimeException('試用受講者の初期パスワードが空です。');
}
$username = 'skillport.learner';
$learner = $DB->get_record('user', [
    'username' => $username, 'mnethostid' => $CFG->mnet_localhost_id, 'deleted' => 0,
]);
if (!$learner) {
    $learnerid = user_create_user((object) [
        'username' => $username, 'password' => $password, 'auth' => 'manual', 'confirmed' => 1,
        'mnethostid' => $CFG->mnet_localhost_id, 'firstname' => '受講者', 'lastname' => '試用',
        'email' => 'learner@example.invalid', 'idnumber' => 'skillport-local-learner',
        'lang' => 'ja', 'timezone' => 'Asia/Tokyo',
    ]);
} else if ($learner->idnumber === 'skillport-local-learner') {
    $learnerid = $learner->id;
} else {
    throw new RuntimeException('同名の既存ユーザーがいるため、試用受講者の作成を中断しました。');
}
if (!get_config('local_skillport', 'locallearnerenrolled')) {
    $course = $DB->get_record('course', ['idnumber' => 'skillport:plc-basics'], '*', MUST_EXIST);
    $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
    $manual = enrol_get_plugin('manual');
    foreach (enrol_get_instances($course->id, true) as $instance) {
        if ($instance->enrol === 'manual') {
            $manual->enrol_user($instance, $learnerid, $roleid);
            set_config('locallearnerenrolled', 1, 'local_skillport');
            break;
        }
    }
    if (!get_config('local_skillport', 'locallearnerenrolled')) {
        throw new RuntimeException('PLC講座の手動登録が無効です。');
    }
}
echo "日本語表示と試用受講者を確認しました。\n";
