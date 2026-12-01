<?php
// SPDX-License-Identifier: GPL-3.0-or-later

namespace local_skillport;

use core\context\module;
use mod_quiz\quiz_settings;

/**
 * Native Moodle course progression, quiz pass threshold, and retry coverage.
 *
 * @package local_skillport
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class seed_test extends \advanced_testcase {
    public function test_progression_and_retry_on_seeded_course(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/local/skillport/cli/seedlib.php');
        require_once($CFG->dirroot . '/mod/page/lib.php');
        $this->resetAfterTest(true);
        $this->setAdminUser();
        set_config('enablecompletion', 1);
        set_config('enableavailability', 1);

        $catalog = require($CFG->dirroot . '/local/skillport/cli/courses.php');
        $course = skillport_course($catalog[0]);
        $student = $this->getDataGenerator()->create_user();
        $enrolment = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'self'], '*', MUST_EXIST);
        $self = enrol_get_plugin('self');
        $this->setUser($student);
        $this->assertTrue($self->can_self_enrol($enrolment));
        $self->enrol_user($enrolment, $student->id, $enrolment->roleid);
        $info = get_fast_modinfo($course, $student->id);
        $pages = array_values($info->get_instances_of('page'));
        $quizcm = array_values($info->get_instances_of('quiz'))[0];
        $this->assertCount(3, $pages);
        $this->assertFalse($quizcm->available);
        foreach ($pages as $cm) {
            $page = $DB->get_record('page', ['id' => $cm->instance], '*', MUST_EXIST);
            page_view($page, $course, $cm, module::instance($cm->id));
        }

        get_fast_modinfo($course, -1, true);
        $info = get_fast_modinfo($course, $student->id);
        $this->assertTrue($info->get_cm($quizcm->id)->available);
        $completion = new \completion_info($course);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_quiz');
        $quiz = quiz_settings::create($quizcm->instance, $student->id)->get_quiz();
        $this->assertEquals(5, $quiz->sumgrades);
        $this->assertCount(4, $completion->get_criteria());
        foreach ([3 => 60, 4 => 80] as $numbercorrect => $expectedgrade) {
            $responses = [];
            foreach ($catalog[0]['quiz'] as $i => $question) {
                $choice = $question['correctIndex'];
                if ($i >= $numbercorrect) {
                    $choice = ($choice + 1) % count($question['options']);
                }
                $responses[$i + 1] = $question['options'][$choice];
            }
            $attempt = $generator->create_attempt($quiz->id, $student->id);
            $generator->submit_responses($attempt->id, $responses, false, true);
            $this->assertEquals($expectedgrade, quiz_get_best_grade($quiz, $student->id));
            $state = $completion->get_data($quizcm, false, $student->id)->completionstate;
            \core_completion\api::mark_course_completions_activity_criteria();
            $criteriauser = ['userid' => $student->id, 'course' => $course->id];
            $coursecompletionid = $DB->get_field('course_completions', 'id', $criteriauser, MUST_EXIST);
            aggregate_completions((int) $coursecompletionid);
            $finished = $DB->get_field('course_completions', 'timecompleted', $criteriauser, MUST_EXIST);
            $this->assertSame($expectedgrade === 80, (int) $finished > 0);
            if ($expectedgrade === 80) {
                $this->assertEquals(COMPLETION_COMPLETE_PASS, $state);
            } else {
                $this->assertNotEquals(COMPLETION_COMPLETE_PASS, $state);
            }
        }
    }
}
