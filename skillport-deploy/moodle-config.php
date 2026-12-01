<?php
unset($CFG);
global $CFG;
$CFG = new stdClass();
$CFG->dbtype = 'pgsql';
$CFG->dblibrary = 'native';
$CFG->dbhost = 'db';
$CFG->dbname = 'moodle';
$CFG->dbuser = 'moodle';
$CFG->dbpass = getenv('SKILLPORT_DBPASS');
$CFG->prefix = 'mdl_';
$CFG->dboptions = ['dbpersist' => false, 'dbport' => 5432, 'dbsocket' => false];
$CFG->dataroot = '/var/www/moodledata';
$CFG->directorypermissions = 02770;
$CFG->admin = 'admin';
$CFG->disableupdateautodeploy = true;
$mode = getenv('SKILLPORT_MODE');
if ($mode === 'production') {
    $url = getenv('SKILLPORT_PUBLIC_URL');
    if (!$url || !preg_match('~^https://[a-z0-9.-]+(?::[0-9]{1,5})?$~iD', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
        throw new RuntimeException('SKILLPORT_PUBLIC_URL に公開 HTTPS オリジンを指定してください。');
    }
    $CFG->wwwroot = $url;
    $CFG->sslproxy = true;
    $CFG->cookiesecure = true;
} else if ($mode === 'local') {
    $CFG->wwwroot = 'http://localhost:' . (getenv('SKILLPORT_PORT') ?: '8087');
    $CFG->noemailever = true;
} else {
    throw new RuntimeException('SKILLPORT_MODE に local または production を指定してください。');
}
$CFG->routerconfigured = false;
require_once dirname(__DIR__) . '/lib/setup.php';
