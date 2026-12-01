<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify it under the
// terms of the GNU General Public License, version 3 or later.

/**
 * Read the current learner's catalogue and progress from Moodle.
 *
 * @package    local_skillport
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
namespace local_skillport\local;

use completion_info;
use context_course;
use context_system;
use context_user;
use core_course_category;
use core_course\external\course_summary_exporter;
use core_favourites\service_factory;
use core_completion\progress;
use moodle_url;

defined('MOODLE_INTERNAL') || die();

final class portal {
    /** Presentation metadata for the optional SkillPort training collection. */
    private const COLLECTION = [
        'SP-PLC' => ['plc-basics', 22],
        'SP-QUALITY' => ['quality-control', 19],
        'SP-DRAWING' => ['drawings', 19],
        'SP-DATA' => ['data-literacy', 18],
        'SP-KAIZEN' => ['kaizen', 17],
        'SP-COMMS' => ['workplace-comms', 17],
    ];

    /**
     * Core's catalogue API limits the rows to courses the current user can discover.
     * Retain active enrolments in categories where the learner cannot browse.
     *
     * @return array Course cards, current name, and report capability.
     */
    public static function dashboard(): array {
        global $CFG, $DB, $OUTPUT, $USER;
        require_once($CFG->libdir . '/completionlib.php');
        require_once($CFG->dirroot . '/course/lib.php');

        $favourites = [];
        $favouritesservice = service_factory::get_service_for_user_context(context_user::instance($USER->id));
        foreach ($favouritesservice->find_favourites_by_type('core_course', 'courses') as $favourite) {
            $favourites[(int)$favourite->itemid] = true;
        }

        $listed = core_course_category::top()->get_courses(['recursive' => true, 'summary' => true]);
        $enrolled = enrol_get_users_courses($USER->id, true, '*');
        foreach ($enrolled as $id => $record) {
            if (!isset($listed[$id]) && can_access_course($record, $USER, '', true)) {
                $listed[$id] = $record;
            }
        }

        $lastaccess = $DB->get_records_menu('user_lastaccess', ['userid' => $USER->id], '', 'courseid, timeaccess');
        $courses = [];
        foreach ($listed as $id => $source) {
            $record = $source instanceof \core_course_list_element ? (object)iterator_to_array($source) : $source;
            if ($record->id == SITEID) {
                continue;
            }
            $context = context_course::instance($id);
            $isenrolled = isset($enrolled[$id]);
            $category = core_course_category::get($record->category, IGNORE_MISSING);
            $cataloguevisible = $category && core_course_category::can_view_course_info($record);
            if (!$cataloguevisible && !($isenrolled && can_access_course($record, $USER, '', true))) {
                continue;
            }
            $metadata = self::COLLECTION[$record->shortname] ?? null;
            $image = course_summary_exporter::get_course_image($record);
            if ($image) {
                $image = html_entity_decode($image, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            } else if ($metadata) {
                $image = (new moodle_url('/local/skillport/pix/' . $metadata[0] . '.webp'))->out(false);
            } else {
                $image = $OUTPUT->get_generated_url_for_course($context);
            }
            $url = (new moodle_url('/course/view.php', ['id' => $id]))->out(false);
            $resumeurl = $url;
            $percentage = null;
            $complete = false;
            if ($isenrolled && !empty($CFG->enablecompletion)) {
                $enrolledcourse = $enrolled[$id];
                $completion = new completion_info($enrolledcourse);
                if ($completion->is_enabled()) {
                    $percentage = progress::get_course_progress_percentage($enrolledcourse, $USER->id);
                    $complete = $completion->is_course_complete($USER->id);
                    if (!$complete && $percentage !== null) {
                        $resumeurl = self::next_activity_url($completion, $USER->id) ?? $url;
                    }
                }
            }
            // Core formatters return escaped display text. Templates escape the plain strings again.
            $title = self::plain(format_string($record->fullname, true, ['context' => $context]));
            $summaryhtml = format_text($record->summary ?? '', $record->summaryformat ?? FORMAT_HTML, [
                'context' => $context,
                'para' => false,
            ]);
            $summary = self::plain($summaryhtml);
            $paragraph = preg_split('~</(?:p|div|li)>|<br\s*/?>~i', $summaryhtml, 2)[0];
            $courses[] = [
                'id' => (int)$id,
                'title' => $title,
                'category' => $category ? self::plain($category->get_formatted_name()) : '',
                'summary' => $summary,
                'teaser' => self::plain($paragraph) ?: $summary,
                'minutes' => $metadata[1] ?? null,
                'image' => (string)$image,
                'progress' => $percentage === null ? null : (int)floor($percentage),
                'enrolled' => $isenrolled,
                'completed' => (bool)$complete,
                'url' => $url,
                'resumeurl' => $resumeurl,
                'lastaccess' => $isenrolled ? (int)($lastaccess[$id] ?? 0) : 0,
                'featured' => $record->shortname === 'SP-PLC',
                'bookmarked' => isset($favourites[$id]),
            ];
        }
        return [
            'courses' => $courses,
            'userfirstname' => $USER->firstname,
            'admin' => has_capability('local/skillport:viewreports', context_system::instance()),
        ];
    }

    /** Select the first available, unfinished activity in the teacher's configured course order. */
    private static function next_activity_url(completion_info $completion, int $userid): ?string {
        foreach ($completion->get_activities() as $cm) {
            if (!$cm->uservisible || !$cm->is_visible_on_course_page() || !$cm->url) {
                continue;
            }
            $state = (int)$completion->get_data($cm, true, $userid)->completionstate;
            if (!in_array($state, [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS], true)) {
                return $cm->url->out(false);
            }
        }
        return null;
    }

    /**
     * Change a Moodle course favourite for the signed-in user. Unenrolled users
     * can save visible catalogue courses before starting them.
     */
    public static function set_bookmark(int $courseid, bool $value): void {
        global $USER;

        $course = get_course($courseid);
        $context = context_course::instance($courseid);
        $cataloguevisible = $courseid != SITEID && core_course_category::get($course->category, IGNORE_MISSING)
            && core_course_category::can_view_course_info($course);
        $canopen = $courseid != SITEID && is_enrolled($context, $USER, '', true) && can_access_course($course, $USER, '', true);
        if (!$cataloguevisible && !$canopen) {
            throw new \core\exception\moodle_exception('invalidcourseid', 'error');
        }
        $service = service_factory::get_service_for_user_context(context_user::instance($USER->id));
        $exists = $service->favourite_exists('core_course', 'courses', $courseid, $context);
        if ($value && !$exists) {
            $service->create_favourite('core_course', 'courses', $courseid, $context);
        } else if (!$value && $exists) {
            $service->delete_favourite('core_course', 'courses', $courseid, $context);
        }
    }

    /** Convert display HTML into plain, unescaped template content. */
    public static function plain(string $value): string {
        $separated = preg_replace('~</(?:p|div|li|h[1-6])>|<br\s*/?>~i', ' ', $value);
        return trim(html_entity_decode(strip_tags($separated), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
