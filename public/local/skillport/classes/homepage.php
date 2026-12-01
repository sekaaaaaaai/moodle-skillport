<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_skillport;

defined('MOODLE_INTERNAL') || die();

final class homepage {
    public static function register(\core_user\hook\extend_default_homepage $hook): void {
        $hook->add_option(new \core\url('/local/skillport/index.php'), get_string('portal', 'local_skillport'));
    }
}
