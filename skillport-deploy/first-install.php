<?php
// Send the generated password over stdin, keeping it out of OS process listings.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$password = trim(stream_get_contents(STDIN));
if ($password === '') {
    fwrite(STDERR, "初期管理者パスワードが空です。\n");
    exit(1);
}
$email = getenv('SKILLPORT_ADMIN_EMAIL');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "管理者のメールアドレスを確認してください。\n");
    exit(1);
}
$installer = dirname(__DIR__) . '/admin/cli/install_database.php';
$_SERVER['argv'] = [
    $installer, '--agree-license', '--lang=en',
    '--adminuser=admin', '--adminpass=' . $password,
    '--adminemail=' . $email, '--supportemail=' . $email,
    '--fullname=SkillPort 製造技術アカデミー', '--shortname=SkillPort',
];
require $installer;
