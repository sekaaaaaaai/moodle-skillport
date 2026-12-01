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
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        require_once($CFG->dirroot . '/course/format/lib.php');
    }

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

    public function test_site_home_shortname_can_be_cleared_and_restored(): void {
        global $PAGE;

        $this->resetAfterTest(true);
        $this->setAdminUser();
        $shortname = new sitesettext('shortname', get_string('shortsitename'), '', null);
        $fullname = new sitesettext('fullname', get_string('fullsitename'), '', null);
        $portalname = '学習ブランド';
        $academyname = '設計研修';
        $coursename = '設計の基礎';
        $renderer = $PAGE->get_renderer('core');

        $this->assertSame('', $shortname->write_setting($portalname));
        $this->assertSame('', $fullname->write_setting($academyname));
        $this->assertSame(get_string('required'), $fullname->write_setting(''));
        $this->assertSame('', $shortname->write_setting(''));
        $this->assertSame('', get_site()->shortname);
        $this->assertSame('', $shortname->get_setting());
        $names = branding::names();
        $this->assertSame('', $names['portalname']);
        $this->assertSame($academyname, $names['academyname']);
        $this->assertFalse($names['hasportalname']);
        $this->assertSame($academyname, $names['displayname']);

        $portalhtml = $renderer->render_from_template('local_skillport/portal', $names + [
            'cards' => [['title' => $coursename]],
        ]);
        $this->assertSame(1, substr_count($portalhtml, $academyname));
        $this->assertStringContainsString($coursename, $portalhtml);
        $this->assertStringNotContainsString($portalname, $portalhtml);
        $this->assertStringNotContainsString('sp-divider', $portalhtml);

        $certificatehtml = $renderer->render_from_template('local_skillport/certificate', $names + ['course' => $coursename]);
        $this->assertStringContainsString('<p>' . $academyname . '</p>', $certificatehtml);
        $this->assertStringContainsString('<h2>' . $coursename . '</h2>', $certificatehtml);
        $this->assertStringNotContainsString($portalname, $certificatehtml);
        $this->assertStringNotContainsString('sp-diploma-brand', $certificatehtml);

        $this->assertSame('', $shortname->write_setting($portalname));
        $names = branding::names();
        $this->assertSame($portalname, $names['portalname']);
        $this->assertSame($academyname, $names['academyname']);
        $this->assertTrue($names['hasportalname']);
        $this->assertSame($portalname, $names['displayname']);
        $portalhtml = $renderer->render_from_template('local_skillport/portal', $names);
        $this->assertStringContainsString($portalname, $portalhtml);
        $this->assertStringContainsString('sp-divider', $portalhtml);
        $certificatehtml = $renderer->render_from_template('local_skillport/certificate', $names);
        $this->assertStringContainsString('<p>' . $portalname . ' ' . $academyname . '</p>', $certificatehtml);
        $this->assertStringContainsString('sp-diploma-brand', $certificatehtml);
    }
}
