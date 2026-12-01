<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify it under the
// terms of the GNU General Public License, version 3 or later.

/**
 * Displays active learners, completion and course grades for one course.
 *
 * @package    local_skillport
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/completionlib.php');

use core_completion\progress;
use core_question\local\bank\question_edit_contexts;
use local_skillport\local\portal;

require_login(null, false);
$system = context_system::instance();
require_capability('local/skillport:viewreports', $system);

$courseid = optional_param('courseid', 0, PARAM_INT);
$page = max(0, optional_param('page', 0, PARAM_INT));
$download = optional_param('download', false, PARAM_BOOL);
$perpage = 40;
$coursechoices = [];
foreach (core_course_category::top()->get_courses(['recursive' => true]) as $item) {
    $context = context_course::instance($item->id);
    $allgroupsvisible = $item->groupmode != SEPARATEGROUPS || has_capability('moodle/site:accessallgroups', $context);
    if ($allgroupsvisible && has_capability('report/completion:view', $context)
            && can_access_course((object)iterator_to_array($item), $USER, '', true)) {
        $coursechoices[$item->id] = portal::plain($item->get_formatted_fullname());
    }
}
if ($courseid && !array_key_exists($courseid, $coursechoices)) {
    throw new \core\exception\moodle_exception('invalidcourseid', 'error');
}
if (!$courseid && $coursechoices) {
    $courseid = (int)array_key_first($coursechoices);
}
$course = $courseid ? get_course($courseid) : null;
if ($course) {
    require_login($course, false);
}
$title = get_string('learnerreport', 'local_skillport');
$baseurl = new moodle_url('/local/skillport/report.php', $courseid ? ['courseid' => $courseid] : []);
$PAGE->set_url($baseurl);
$PAGE->set_context($course ? context_course::instance($courseid) : $system);
$PAGE->set_pagelayout('report');
$PAGE->set_title($title);
$PAGE->set_heading($title);
$PAGE->navbar->add(\local_skillport\local\branding::names()['displayname'], new moodle_url('/local/skillport/index.php'));
$PAGE->navbar->add($title);

if ($download) {
    require_sesskey();
}
if (!$courseid) {
    echo $OUTPUT->header(), $OUTPUT->notification(get_string('noreportcourses', 'local_skillport'), 'info'), $OUTPUT->footer();
    exit;
}

$coursecontext = context_course::instance($courseid);
// Requiring course-level permissions in addition to the system-level report capability
// lets role overrides restrict reports for a particular course.
require_capability('report/completion:view', $coursecontext);
if ($course->groupmode == SEPARATEGROUPS) {
    require_capability('moodle/site:accessallgroups', $coursecontext);
}
[$enrolledsql, $enrolledparams] = get_enrolled_sql($coursecontext, 'moodle/course:isincompletionreports', 0, true);
$namefields = 'u.' . implode(', u.', \core_user\fields::get_name_fields());
$base = "FROM {user} u JOIN ($enrolledsql) en ON en.id = u.id";
$where = 'WHERE u.deleted = 0 AND u.suspended = 0';
$total = $DB->count_records_sql("SELECT COUNT(1) $base $where", $enrolledparams);
$page = min($page, max(0, (int)ceil($total / $perpage) - 1));
$gradevisible = has_capability('moodle/grade:viewall', $coursecontext);
$components = $gradevisible
    ? "LEFT JOIN {grade_items} gi ON gi.courseid = :gradecourse AND gi.itemtype = 'course'
       LEFT JOIN {grade_grades} gg ON gg.itemid = gi.id AND gg.userid = u.id"
    : '';
$gradeselect = $gradevisible ? ', gg.finalgrade, gi.grademin, gi.grademax, gi.hidden AS itemhidden, gg.hidden AS gradehidden' : '';
$params = $enrolledparams + ['completioncourse' => $courseid];
if ($gradevisible) {
    $params['gradecourse'] = $courseid;
}
$sql = "SELECT u.id, $namefields, cc.timecompleted $gradeselect
          $base
     LEFT JOIN {course_completions} cc ON cc.course = :completioncourse AND cc.userid = u.id
          $components
          $where
      ORDER BY u.lastname, u.firstname, u.id";
$rows = $DB->get_recordset_sql($sql, $params, $download ? 0 : $page * $perpage, $download ? 0 : $perpage);
$headings = [
    get_string('fullnameuser'),
    get_string('course'),
    get_string('progress', 'core_completion'),
    get_string('gradenoun'),
    get_string('timecompleted', 'core_completion'),
];
$completion = new completion_info($course);
$canseehidden = $gradevisible && has_capability('moodle/grade:viewhidden', $coursecontext);
$values = static function (stdClass $row) use ($course, $completion, $coursechoices, $courseid, $canseehidden, $gradevisible): array {
    $pct = $completion->is_enabled() ? progress::get_course_progress_percentage($course, $row->id) : null;
    $grade = '—';
    $now = time();
    $hidden = static fn($v): bool => (int)$v === 1 || (int)$v > $now;
    if ($gradevisible && $row->finalgrade !== null && ($canseehidden || (!$hidden($row->itemhidden) && !$hidden($row->gradehidden)))) {
        $range = $row->grademax - $row->grademin;
        if ($range > 0) {
            $grade = format_float(100.0 * ($row->finalgrade - $row->grademin) / $range, 1) . '%';
        }
    }
    return [
        fullname($row),
        $coursechoices[$courseid],
        $pct === null ? '—' : (int)floor($pct) . '%',
        $grade,
        $row->timecompleted ? userdate($row->timecompleted, get_string('strftimedate', 'langconfig')) : '—',
    ];
};
if ($download) {
    \core\session\manager::write_close();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="skillport-course-' . $courseid . '.csv"');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    $output = fopen('php://output', 'wb');
    fwrite($output, "\xEF\xBB\xBF");
    fputcsv($output, $headings, ',', '"', '', "\r\n");
    foreach ($rows as $row) {
        // Spreadsheets may execute formulas even when a CSV field is quoted.
        $cells = array_map(static fn($value) => preg_match('/^\s*[=+\-@]|^[\t\r\n]/u', $value) ? "'" . $value : $value, $values($row));
        fputcsv($output, $cells, ',', '"', '', "\r\n");
    }
    $rows->close();
    fclose($output);
    exit;
}

echo $OUTPUT->header();
echo html_writer::start_div('mb-3 d-flex flex-wrap align-items-center gap-3');
echo html_writer::link(new moodle_url('/local/skillport/index.php'), get_string('portalhome', 'local_skillport'), ['class' => 'btn btn-secondary']);
echo html_writer::start_tag('form', ['action' => (new moodle_url('/local/skillport/report.php'))->out(false), 'method' => 'get', 'class' => 'd-flex flex-wrap align-items-center gap-2']);
echo html_writer::label(get_string('course'), 'skillport-report-course', false);
echo html_writer::select($coursechoices, 'courseid', $courseid, false, ['id' => 'skillport-report-course', 'class' => 'form-select']);
echo html_writer::tag('button', get_string('show'), ['type' => 'submit', 'class' => 'btn btn-primary']);
echo html_writer::end_tag('form');
$exporturl = new moodle_url($baseurl, ['download' => 1, 'sesskey' => sesskey()]);
echo html_writer::link($exporturl, get_string('exportcsv', 'local_skillport'), ['class' => 'btn btn-secondary']);
echo html_writer::end_div();

if (\core\plugininfo\qbank::is_plugin_enabled('qbank_exportquestions')) {
    $links = [];
    foreach (get_fast_modinfo($course)->get_instances_of('quiz') as $quizcm) {
        if (!$quizcm->uservisible) {
            continue;
        }
        $contexts = new question_edit_contexts(context_module::instance($quizcm->id));
        if (!$contexts->have_one_edit_tab_cap('export')) {
            continue;
        }
        $export = new moodle_url('/question/bank/exportquestions/export.php', ['cmid' => $quizcm->id]);
        $links[] = html_writer::link($export, $quizcm->get_formatted_name());
    }
    if ($links) {
        echo $OUTPUT->heading(get_string('exportquizbank', 'local_skillport'), 3);
        echo html_writer::tag('p', get_string('exportquizhelp', 'local_skillport'));
        echo html_writer::alist($links, ['class' => 'mb-4']);
    }
}

if (!$total) {
    echo $OUTPUT->notification(get_string('nolearners', 'local_skillport'), 'info');
} else {
    $table = new html_table();
    $table->head = $headings;
    $table->attributes['class'] = 'generaltable table table-striped';
    $table->caption = get_string('reportlearners', 'local_skillport', $total);
    foreach ($rows as $row) {
        $table->data[] = array_map('s', $values($row));
    }
    echo html_writer::div(html_writer::table($table), 'table-responsive');
    echo $OUTPUT->paging_bar($total, $page, $perpage, $baseurl);
}
$rows->close();
echo $OUTPUT->footer();
