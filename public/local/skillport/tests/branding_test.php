<?php
// SPDX-License-Identifier: GPL-3.0-or-later

namespace local_skillport;

use core_admin\setting\setting\sitesettext;
use local_skillport\local\branding;

/**
 * Tests for configurable brand names in learner-facing templates.
 *
 * @package local_skillport
 */
#[\PHPUnit\Framework\Attributes\CoversClass(branding::class)]
final class branding_test extends \advanced_testcase {
    public function test_site_home_names_are_escaped_in_both_templates(): void {
        global $PAGE;

        $this->resetAfterTest(true);
        $this->setAdminUser();
        $shortname = new sitesettext('shortname', get_string('shortsitename'), '', null);
        $fullname = new sitesettext('fullname', get_string('fullsitename'), '', null);
        $portalname = '学習 & 実習ポータル';
        $academyname = '設計 & 製造アカデミー';
        $originalfullname = get_site()->fullname;

        $this->assertSame('', $shortname->write_setting($portalname));
        $names = branding::names();
        $this->assertSame($portalname, $names['portalname']);
        $this->assertSame($originalfullname, $names['academyname']);

        $this->assertSame('', $fullname->write_setting($academyname));
        $names = branding::names();
        $this->assertSame($portalname, $names['portalname']);
        $this->assertSame($academyname, $names['academyname']);

        $renderer = $PAGE->get_renderer('core');
        foreach (['local_skillport/portal', 'local_skillport/certificate'] as $template) {
            $html = $renderer->render_from_template($template, $names);
            $this->assertStringContainsString('学習 &amp; 実習ポータル', $html, $template);
            $this->assertStringContainsString('設計 &amp; 製造アカデミー', $html, $template);
            $this->assertStringNotContainsString($portalname, $html, $template);
            $this->assertStringNotContainsString($academyname, $html, $template);
        }
    }
}
