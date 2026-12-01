<?php
// SPDX-License-Identifier: GPL-3.0-or-later

use core\context\course as course_context;
use core\context\module as module_context;
use core_courseformat\formatactions;
use mod_quiz\quiz_settings;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/completion/criteria/completion_criteria_activity.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

/** Format plain text as escaped paragraphs, ready for Moodle's HTML fields. */
function skillport_paragraphs(string $body): string {
    $text = array_map(static fn($value) => html_writer::tag('p', s($value)), explode("\n\n", $body));
    return implode("\n", $text);
}

/** Supply the structure expected by activity and question editors. */
function skillport_editor(string $html): array {
    return ['text' => $html, 'format' => FORMAT_HTML, 'itemid' => 0];
}

/** Resolve a category owned by this starter or create it for the first course in that category. */
function skillport_category(string $code, string $name, int $parent = 0): int {
    global $DB;
    $existing = $DB->get_field('course_categories', 'id', ['idnumber' => $code]);
    if ($existing) {
        return (int) $existing;
    }
    return (int) core_course_category::create([
        'name' => $name, 'idnumber' => $code, 'parent' => $parent, 'visible' => 1,
    ])->id;
}

/** Ensure learners can self-enrol with the student role on this newly created course. */
function skillport_enrol(stdClass $course): void {
    $plugin = enrol_get_plugin('self');
    $role = array_values(get_archetype_roles('student'))[0];
    $fields = ['roleid' => $role->id, 'customint6' => 1, 'status' => ENROL_INSTANCE_ENABLED,
        'password' => '', 'enrolperiod' => 0, 'expirynotify' => 0];
    foreach (enrol_get_instances($course->id, false) as $instance) {
        if ($instance->enrol === 'self') {
            $plugin->update_instance($instance, (object) array_merge((array) $instance, $fields));
            return;
        }
    }
    $plugin->add_instance($course, $fields);
}

/**
 * Keep worked examples accessible with table captions and scoped headers.
 * The answer can be revealed after attempting the exercise with the keyboard or pointer.
 */
function skillport_example(array $example): string {
    $headers = array_map(static fn($v) => html_writer::tag('th', s($v), ['scope' => 'col']), $example['columns']);
    $rows = [];
    foreach ($example['rows'] as $row) {
        $cells = array_map(static fn($v) => html_writer::tag('td', s($v)), $row);
        $rows[] = html_writer::tag('tr', implode('', $cells));
    }
    $table = html_writer::tag('caption', s($example['caption'])) .
        html_writer::tag('thead', html_writer::tag('tr', implode('', $headers))) .
        html_writer::tag('tbody', implode('', $rows));
    $practice = skillport_paragraphs($example['exercise']);
    $answer = html_writer::tag('summary', '考え方を確認する') . skillport_paragraphs($example['solution']);
    return html_writer::div(html_writer::tag('table', $table, ['class' => 'generaltable table']), 'table-responsive') .
        $practice . html_writer::tag('details', $answer);
}

/** Add a native page. Viewing it is the activity's automatic completion criterion. */
function skillport_page(stdClass $course, array $lesson): int {
    $content = skillport_paragraphs($lesson['body']);
    if (isset($lesson['example'])) {
        $content .= skillport_example($lesson['example']);
    }
    $activity = create_module((object) [
        'course' => $course->id, 'modulename' => 'page', 'section' => 1, 'visible' => 1,
        'name' => $lesson['title'], 'cmidnumber' => $course->shortname . '-' . $lesson['id'],
        'introeditor' => skillport_editor(skillport_paragraphs('学習時間の目安：約' . $lesson['minutes'] . '分')),
        'contentformat' => FORMAT_HTML,
        'content' => $content, 'display' => 0,
        'printintro' => 1, 'printlastmodified' => 0,
        'completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionview' => 1,
    ]);
    return (int) $activity->coursemodule;
}

/** Create one question in the quiz's module-context question bank, then attach it to the quiz. */
function skillport_question(stdClass $quiz, stdClass $category, array $item): void {
    $form = (object) [
        'category' => (string) $category->id, 'name' => $item['prompt'],
        'idnumber' => $item['id'], 'defaultmark' => 1, 'penalty' => 0,
        'questiontext' => skillport_editor(skillport_paragraphs($item['prompt'])),
        'generalfeedback' => skillport_editor(skillport_paragraphs($item['explanation'])),
        'single' => 1, 'answernumbering' => 'abc', 'shuffleanswers' => 1,
        'correctfeedback' => skillport_editor(''), 'incorrectfeedback' => skillport_editor(''),
        'partiallycorrectfeedback' => skillport_editor(''), 'shownumcorrect' => 0,
        'answer' => [], 'fraction' => [], 'feedback' => [],
    ];
    foreach ($item['options'] as $index => $answer) {
        $form->answer[] = skillport_editor(s($answer));
        $form->fraction[] = (int) ($index === $item['correctIndex']);
        $form->feedback[] = skillport_editor('');
    }
    $saved = question_bank::get_qtype('multichoice')->save_question((object) ['qtype' => 'multichoice'], $form);
    if (empty($saved->id) || !empty($saved->errors) || quiz_add_quiz_question($saved->id, $quiz) === false) {
        throw new RuntimeException('設問を登録できません: ' . $item['prompt']);
    }
}

/** Build a five-question test with post-attempt feedback and a graded completion requirement. */
function skillport_quiz(stdClass $course, array $data, array $lessonids): int {
    global $DB;
    $input = (object) [
        'course' => $course->id, 'section' => 2, 'modulename' => 'quiz', 'visible' => 1,
        'name' => '理解度確認テスト', 'cmidnumber' => $course->shortname . '-quiz',
        'introeditor' => skillport_editor(skillport_paragraphs('全5問。各問20点、80点以上で合格です。送信後に解説を確認でき、何度でも受験できます。')),
        'grade' => 100, 'gradepass' => $data['passPercent'], 'grademethod' => QUIZ_GRADEHIGHEST,
        'completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionusegrade' => 1,
        'completiongradeitemnumber' => 0, 'completionpassgrade' => 1, 'completionview' => 0,
        'preferredbehaviour' => 'deferredfeedback', 'questionsperpage' => 1, 'attempts' => 0,
        'attemptonlast' => 0, 'shuffleanswers' => 1, 'navmethod' => QUIZ_NAVMETHOD_FREE,
        'timeopen' => 0, 'timeclose' => 0, 'duedate' => 0, 'timelimit' => 0,
        'graceperiod' => 0, 'overduehandling' => 'autosubmit', 'sumgrades' => 0,
        'decimalpoints' => 0, 'questiondecimalpoints' => -1, 'quizpassword' => '',
        'subnet' => '', 'browsersecurity' => '', 'delay1' => 0, 'delay2' => 0,
        'showblocks' => 0, 'showuserpicture' => 0,
        'availability' => json_encode([
            'op' => '&',
            'c' => array_map(static fn($id) => ['type' => 'completion', 'cm' => $id, 'e' => COMPLETION_COMPLETE], $lessonids),
            'showc' => array_fill(0, count($lessonids), true),
        ], JSON_THROW_ON_ERROR),
    ];
    foreach (['immediately', 'open', 'closed'] as $when) {
        foreach (['attempt', 'correctness', 'maxmarks', 'marks', 'rightanswer', 'generalfeedback'] as $option) {
            $input->{$option . $when} = 1;
        }
    }
    $activity = create_module($input);
    $quiz = $DB->get_record('quiz', ['id' => $activity->instance], '*', MUST_EXIST);
    $quiz->cmid = $activity->coursemodule;
    $category = question_get_default_category(module_context::instance($quiz->cmid)->id, true);
    foreach ($data['quiz'] as $item) {
        skillport_question($quiz, $category, $item);
    }
    quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
    return (int) $quiz->cmid;
}

/** Attach the course cover as a normal Moodle overview file when present. */
function skillport_cover(stdClass $course, string $slug): void {
    foreach (['webp', 'jpg', 'png'] as $ext) {
        $filename = $slug . '.' . $ext;
        $path = dirname(__DIR__) . '/pix/' . $filename;
        if (is_file($path)) {
            get_file_storage()->create_file_from_pathname([
                'contextid' => course_context::instance($course->id)->id,
                'component' => 'course', 'filearea' => 'overviewfiles', 'itemid' => 0,
                'filepath' => '/', 'filename' => $filename,
            ], $path);
            return;
        }
    }
}

/** Create a complete course inside the caller's transaction. */
function skillport_course(array $data): stdClass {
    $academy = skillport_category('SP-ACADEMY', 'SkillPort アカデミー');
    $categorycodes = ['制御・設計' => 'ENGINEERING', '品質・改善' => 'QUALITY', 'データ活用' => 'DATA', 'チームスキル' => 'TEAM'];
    $category = skillport_category('SP-CAT-' . $categorycodes[$data['category']], $data['category'], $academy);
    $course = create_course((object) [
        'fullname' => $data['title'], 'shortname' => $data['shortname'], 'idnumber' => 'skillport:' . $data['id'],
        'category' => $category, 'format' => 'topics', 'numsections' => 2, 'visible' => 1,
        'startdate' => usergetmidnight(time()), 'enddate' => 0, 'enablecompletion' => 1,
        'showcompletionconditions' => 1, 'showgrades' => 1, 'newsitems' => 0,
        'summary' => skillport_paragraphs($data['description'] . "\n\n" . '学習時間の目安：約' . $data['minutes'] . '分（演習・確認テストを含む）'),
        'summaryformat' => FORMAT_HTML,
    ]);
    $sections = formatactions::section($course);
    $sections->create_if_missing([1, 2]);
    foreach ([1 => '学習レッスン', 2 => '理解度を確認する'] as $number => $title) {
        $section = get_fast_modinfo($course)->get_section_info($number, MUST_EXIST);
        $sections->update($section, (object) ['name' => $title]);
    }
    skillport_cover($course, $data['id']);
    skillport_enrol($course);
    $activities = [];
    foreach ($data['lessons'] as $lesson) {
        $activities[] = skillport_page($course, $lesson);
    }
    $activities[] = skillport_quiz($course, $data, $activities);
    $criteria = (object) ['id' => $course->id, 'criteria_activity' => array_fill_keys($activities, 1)];
    (new completion_criteria_activity())->update_config($criteria);
    rebuild_course_cache($course->id, true);
    return $course;
}
