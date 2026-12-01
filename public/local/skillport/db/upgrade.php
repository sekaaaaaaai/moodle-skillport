<?php
// SPDX-License-Identifier: GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();

/** Upgrade the SkillPort learning portal. */
function xmldb_local_skillport_upgrade(int $oldversion): bool {
    global $DB;

    if ($oldversion < 2026120200) {
        // The original installer stored both labels in the full site name.
        $DB->set_field('course', 'fullname', '製造技術アカデミー', [
            'id' => SITEID,
            'shortname' => 'SkillPort',
            'fullname' => 'SkillPort 製造技術アカデミー',
        ]);
        upgrade_plugin_savepoint(true, 2026120200, 'local', 'skillport');
    }
    return true;
}
