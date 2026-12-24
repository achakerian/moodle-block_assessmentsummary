<?php
// Moodle configuration for the development site; every value comes from the environment.
unset($CFG);
global $CFG;
$CFG = new stdClass();

$CFG->dbtype    = getenv('MOODLE_DB_TYPE') ?: 'pgsql';
$CFG->dblibrary = 'native';
$CFG->dbhost    = getenv('MOODLE_DB_HOST') ?: 'moodledb';
$CFG->dbname    = getenv('MOODLE_DB_NAME') ?: 'moodle';
$CFG->dbuser    = getenv('MOODLE_DB_USER') ?: 'moodle';
$CFG->dbpass    = getenv('MOODLE_DB_PASSWORD');
$CFG->prefix    = 'mdl_';
$CFG->dboptions = ['dbpersist' => 0, 'dbport' => ''];
if ($CFG->dbtype !== 'pgsql') {
    $CFG->dboptions['dbcollation'] = 'utf8mb4_unicode_ci';
}

$CFG->wwwroot   = getenv('MOODLE_WWWROOT') ?: 'http://localhost:8082';
$CFG->dataroot  = '/var/www/moodledata';
$CFG->admin     = 'admin';

// Developer debugging on, as the plugin must run without warnings or notices.
$CFG->debug        = (E_ALL | E_STRICT);
$CFG->debugdisplay = 1;

$CFG->phpunit_prefix   = 'phpu_';
$CFG->phpunit_dataroot = '/var/www/phpunitdata';

// Behat: the browser (the selenium service) reaches the test site by the moodle-behat alias.
$CFG->behat_prefix   = 'bht_';
$CFG->behat_dataroot = '/var/www/behatdata';
$CFG->behat_wwwroot  = 'http://moodle-behat';
$CFG->behat_profiles = [
    'default' => [
        'browser' => 'chrome',
        'wd_host' => 'http://selenium:4444/wd/hub',
        'capabilities' => [
            'extra_capabilities' => [
                'goog:chromeOptions' => ['args' => ['--no-sandbox', '--disable-dev-shm-usage']],
            ],
        ],
    ],
];

require_once(__DIR__ . '/lib/setup.php');
