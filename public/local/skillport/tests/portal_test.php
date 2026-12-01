<?php
// SPDX-License-Identifier: GPL-3.0-or-later

namespace local_skillport;

use local_skillport\local\portal;

/**
 * Course discovery, learner-specific favourites and next-activity selection.
 *
 * @package local_skillport
 */
#[\PHPUnit\Framework\Attributes\CoversClass(portal::class)]
final class portal_test extends \advanced_testcase {
    public function test_visible_catalogue_and_private_favourites(): void {
        $this->resetAfterTest(true);
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $public = $generator->create_course();
        $hidden = $generator->create_course(['visible' => 0]);
        $first = $generator->create_user();
        $second = $generator->create_user();

        $this->setUser($first);
        $dashboard = portal::dashboard();
        $courses = array_column($dashboard['courses'], null, 'id');
        $this->assertFalse($dashboard['admin']);
        $this->assertArrayHasKey($public->id, $courses);
        $this->assertArrayNotHasKey($hidden->id, $courses);
        $this->assertSame($courses[$public->id]['url'], $courses[$public->id]['resumeurl']);
        portal::set_bookmark($public->id, true);
        portal::set_bookmark($public->id, true);
        $firstsaved = array_column(portal::dashboard()['courses'], 'bookmarked', 'id');
        $this->assertTrue($firstsaved[$public->id]);

        $this->setUser($second);
        $secondsaved = array_column(portal::dashboard()['courses'], 'bookmarked', 'id');
        $this->assertFalse($secondsaved[$public->id]);
        $this->expectException(\core\exception\moodle_exception::class);
        portal::set_bookmark($hidden->id, true);
    }

    public function test_resume_follows_available_unfinished_activities(): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $this->resetAfterTest(true);
        $this->setAdminUser();
        set_config('enablecompletion', 1);
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => 1]);
        $options = ['course' => $course->id, 'completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionview' => 1];
        $generator->create_module('page', $options + ['visible' => 0]);
        $first = $generator->create_module('page', $options);
        $second = $generator->create_module('page', $options);
        $learner = $generator->create_user();
        $generator->enrol_user($learner->id, $course->id, 'student');
        $this->setUser($learner);
        $modinfo = get_fast_modinfo($course);
        $firstcm = $modinfo->get_cm($first->cmid);
        $secondcm = $modinfo->get_cm($second->cmid);
        $card = static fn() => array_column(portal::dashboard()['courses'], null, 'id')[$course->id];
        $this->assertSame($firstcm->url->out(false), $card()['resumeurl']);
        $completion = new \completion_info($course);
        $completion->set_module_viewed($firstcm, $learner->id);
        $this->assertSame($secondcm->url->out(false), $card()['resumeurl']);
        $this->assertSame(50, $card()['progress']);
        $completion->set_module_viewed($secondcm, $learner->id);
        $final = $card();
        $this->assertSame(100, $final['progress']);
        $this->assertSame($final['url'], $final['resumeurl']);
    }
}
