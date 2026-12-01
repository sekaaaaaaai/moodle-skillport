<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_skillport\local;

defined('MOODLE_INTERNAL') || die();

/** Names shared by the portal and its certificates, from Moodle's site home settings. */
final class branding {
    /** Return plain display text for Mustache and Moodle's page API. */
    public static function names(): array {
        $site = get_site();
        $options = ['context' => \context_course::instance(SITEID)];
        $portalname = portal::plain(format_string($site->shortname, true, $options));
        $academyname = portal::plain(format_string($site->fullname, true, $options));
        return [
            'portalname' => $portalname,
            'academyname' => $academyname,
            'hasportalname' => $portalname !== '',
            'displayname' => $portalname !== '' ? $portalname : $academyname,
        ];
    }
}
