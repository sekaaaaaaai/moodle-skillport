<?php
// SPDX-License-Identifier: GPL-3.0-or-later
require_once(__DIR__ . '/../../config.php');

require_login(null, false);
$systemcontext = context_system::instance();
$url = new moodle_url('/local/skillport/index.php');
$view = optional_param('view', 'home', PARAM_ALPHA);
$labels = ['home' => '学習ホーム', 'catalog' => 'コースを探す', 'mine' => '受講中', 'saved' => '保存したコース', 'records' => '学習記録'];
if (!isset($labels[$view])) {
    $view = 'home';
}
$query = trim(optional_param('q', '', PARAM_TEXT));
$category = trim(optional_param('category', '', PARAM_TEXT));
$PAGE->set_context($systemcontext);
$PAGE->set_url($url, ['view' => $view, 'q' => $query, 'category' => $category]);
$PAGE->set_pagelayout('standard');
$branding = \local_skillport\local\branding::names();
$PAGE->set_title($labels[$view] . ' | ' . $branding['displayname'], false);
$PAGE->set_heading($branding['displayname']);
$data = \local_skillport\local\portal::dashboard();
$courses = $data['courses'];
$ongoing = array_values(array_filter($courses, fn($c) => $c['enrolled'] && !$c['completed']));
usort($ongoing, static fn($a, $b) => ($b['lastaccess'] ?? 0) <=> ($a['lastaccess'] ?? 0));
$completed = array_values(array_filter($courses, fn($c) => $c['enrolled'] && $c['completed']));
$saved = array_values(array_filter($courses, fn($c) => $c['bookmarked']));
$categories = array_values(array_unique(array_column($courses, 'category')));
$firstfeatured = array_values(array_filter($courses, fn($c) => $c['featured']));
$hero = $ongoing[0] ?? $firstfeatured[0] ?? $courses[0] ?? null;
$items = match ($view) {
    'mine' => $ongoing,
    'saved' => $saved,
    'records' => $completed,
    default => $courses,
};
if ($view === 'home' && $hero) {
    $items = array_values(array_filter($items, fn($c) => $c['id'] !== $hero['id']));
    $items = array_slice($items, 0, 3);
}
if ($view === 'catalog') {
    $items = array_values(array_filter($items, static function ($c) use ($query, $category) {
        return ($category === '' || $category === $c['category']) && ($query === '' ||
            mb_stripos($c['title'] . ' ' . $c['summary'] . ' ' . $c['category'], $query) !== false);
    }));
}
$itemcount = count($items);
$paging = '';
if ($view !== 'home' && $itemcount > 12) {
    $page = min(max(0, optional_param('page', 0, PARAM_INT)), (int)ceil($itemcount / 12) - 1);
    $items = array_slice($items, $page * 12, 12);
    $paging = $OUTPUT->paging_bar($itemcount, $page, 12, $PAGE->url);
}
$viewurl = static fn($v) => (new moodle_url($url, ['view' => $v]))->out(false);
$makecard = static function ($c) use ($view, $query, $category) {
    $c['hasprogress'] = $c['enrolled'] && $c['progress'] !== null;
    $c['progress'] = (int)($c['progress'] ?? 0);
    $c['bookmarkurl'] = (new moodle_url('/local/skillport/bookmark.php'))->out(false);
    $c['bookmarklabel'] = $c['bookmarked'] ? '保存を解除' : 'コースを保存';
    $c['bookmarkvalue'] = $c['bookmarked'] ? 0 : 1;
    $c['bookmarkpressed'] = $c['bookmarked'] ? 'true' : 'false';
    $c['returnview'] = $view;
    $c['q'] = $query;
    $c['filtercategory'] = $category;
    $c['sesskey'] = sesskey();
    $c['certificateurl'] = (new moodle_url('/local/skillport/certificate.php', ['id' => $c['id']]))->out(false);
    return $c;
};
$empty = match ($view) {
    'mine' => '受講中のコースはまだありません。',
    'saved' => '保存したコースはまだありません。',
    'records' => '修了したコースは、ここに記録されます。',
    default => '該当するコースがありません。',
};
$categoriesmenu = [];
foreach ($categories as $cat) {
    $categoriesmenu[] = ['label' => $cat, 'selected' => $category === $cat];
}
$menu = [];
foreach ($labels as $key => $label) {
    $menu[] = ['label' => $label, 'url' => $viewurl($key), 'active' => $view === $key];
}
$heroimage = $hero && $hero['featured'] ? (new moodle_url('/local/skillport/pix/hero.webp'))->out(false) : ($hero['image'] ?? '');
$template = $branding + [
    'viewtitle' => $labels[$view], 'menu' => $menu, 'home' => $view === 'home', 'catalog' => $view === 'catalog',
    'hero' => $hero ? array_merge($makecard($hero), ['heroimage' => $heroimage, 'herourl' => $ongoing ? ($hero['resumeurl'] ?? $hero['url']) : $hero['url'], 'resume' => !empty($ongoing)]) : null,
    'searchurl' => $url->out(false), 'catalogurl' => $viewurl('catalog'), 'categories' => $categoriesmenu,
    'q' => $query, 'filtercategory' => $category, 'hasfilter' => $category !== '' || $query !== '',
    'cards' => array_map($makecard, $items), 'empty' => $empty, 'isempty' => empty($items),
    'total' => $itemcount, 'paging' => $paging, 'ongoingcount' => count($ongoing), 'completecount' => count($completed), 'savedcount' => count($saved),
    'mineurl' => $viewurl('mine'), 'recordsurl' => $viewurl('records'), 'savedurl' => $viewurl('saved'),
    'admin' => $data['admin'], 'reporturl' => (new moodle_url('/local/skillport/report.php'))->out(false),
    'canmanage' => has_capability('moodle/category:manage', $systemcontext) || has_capability('moodle/course:create', $systemcontext),
    'canrename' => has_capability('moodle/course:update', context_course::instance(SITEID)),
    'nameconfigurl' => (new moodle_url('/admin/settings.php', ['section' => 'frontpagesettings']))->out(false),
    'manageurl' => (new moodle_url('/course/management.php'))->out(false),
    'date' => userdate(time(), '%Y年%m月%d日'), 'catalogcount' => count($courses),
];
$template['showmanagement'] = $template['canmanage'] || $template['canrename'];
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_skillport/portal', $template);
echo $OUTPUT->footer();
