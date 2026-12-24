<?php
// Seeds the development site: course AS101, teacher1, student1, student2. Safe to run again.
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->libdir . '/enrollib.php');

$password = getenv('MOODLE_TEST_PASSWORD');
if ($password === false || $password === '') {
    fwrite(STDERR, "MOODLE_TEST_PASSWORD is not set\n");
    exit(1);
}

$course = $DB->get_record('course', ['shortname' => 'AS101']);
if (!$course) {
    $course = create_course((object) [
        'fullname' => 'Assessment summary demo (AS101)',
        'shortname' => 'AS101',
        'category' => core_course_category::get_default()->id,
        'format' => 'topics',
        'numsections' => 4,
    ]);
    echo "created course AS101\n";
}

$users = ['teacher1' => 'editingteacher', 'student1' => 'student', 'student2' => 'student'];
$manual = enrol_get_plugin('manual');
$instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual']);
if (!$instance) {
    $manual->add_instance($course);
    $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
}
foreach ($users as $username => $rolename) {
    $user = $DB->get_record('user', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id]);
    if (!$user) {
        $id = user_create_user((object) [
            'username' => $username,
            'firstname' => ucfirst(preg_replace('/\d+$/', '', $username)),
            'lastname' => 'Test' . preg_replace('/\D+/', '', $username),
            'email' => $username . '@example.invalid',
            'auth' => 'manual',
            'confirmed' => 1,
            'mnethostid' => $CFG->mnet_localhost_id,
            'password' => $password,
        ]);
        $user = $DB->get_record('user', ['id' => $id], '*', MUST_EXIST);
        echo "created $username\n";
    }
    if (!validate_internal_user_password($user, $password)) {
        update_internal_user_password($user, $password);
    }
    $role = $DB->get_record('role', ['shortname' => $rolename], '*', MUST_EXIST);
    $manual->enrol_user($instance, $user->id, $role->id);
}
