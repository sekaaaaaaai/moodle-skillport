<?php
// SPDX-License-Identifier: GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();

$callbacks = [
    [
        'hook' => \core_user\hook\extend_default_homepage::class,
        'callback' => [\local_skillport\homepage::class, 'register'],
    ],
];
