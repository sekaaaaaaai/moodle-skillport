<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_skillport\privacy;

defined('MOODLE_INTERNAL') || die();

/** All learner records are held in core enrolment, completion and favourite stores. */
final class provider implements \core_privacy\local\metadata\null_provider {
    public static function get_reason(): string {
        return 'privacy:metadata';
    }
}
