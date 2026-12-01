<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify it under the
// terms of the GNU General Public License, version 3 or later.

require_once(__DIR__ . '/../../config.php');
require_login(null, false);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || isguestuser()) {
    throw new \core\exception\moodle_exception('invalidrequest', 'error');
}
require_sesskey();
$courseid = required_param('courseid', PARAM_INT);
$value = required_param('value', PARAM_BOOL);
$view = optional_param('returnview', 'home', PARAM_ALPHA);
if (!in_array($view, ['home', 'catalog', 'mine', 'saved', 'records'], true)) {
    $view = 'home';
}
$params = ['view' => $view];
foreach (['q', 'category'] as $filter) {
    $term = optional_param($filter, '', PARAM_TEXT);
    if ($term !== '') {
        $params[$filter] = $term;
    }
}
\local_skillport\local\portal::set_bookmark($courseid, $value);
redirect(new moodle_url('/local/skillport/index.php', $params));
