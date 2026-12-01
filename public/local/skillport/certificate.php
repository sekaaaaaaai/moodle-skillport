<?php
// SPDX-License-Identifier: GPL-3.0-or-later
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/completionlib.php');

$id = required_param('id', PARAM_INT);
$course = get_course($id);
require_login($course, false);
$context = context_course::instance($id);
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/skillport/certificate.php', ['id' => $id]));
$PAGE->set_pagelayout('standard');
if (!is_enrolled($context, $USER, '', true)) {
    throw new \core\exception\required_capability_exception($context, 'moodle/course:view', 'nopermissions', '');
}
$certificate = $DB->get_record_select('course_completions', 'course = ? AND userid = ? AND timecompleted > 0', [$id, $USER->id]);
if (!$certificate) {
    redirect(new moodle_url('/local/skillport/index.php', ['view' => 'records']), '修了判定が確定したコースで修了証を表示できます。', null, \core\output\notification::NOTIFY_INFO);
}
$branding = \local_skillport\local\branding::names();
$PAGE->set_title('修了証 | ' . $branding['displayname'], false);
$PAGE->set_heading('修了証');
$PAGE->requires->js(new moodle_url('/local/skillport/print.js'));
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_skillport/certificate', $branding + [
    'course' => \local_skillport\local\portal::plain(format_string($course->fullname, true, ['context' => $context])),
    'name' => fullname($USER),
    'date' => userdate($certificate->timecompleted, '%Y年%m月%d日'),
    'recordsurl' => (new moodle_url('/local/skillport/index.php', ['view' => 'records']))->out(false),
]);
echo $OUTPUT->footer();
