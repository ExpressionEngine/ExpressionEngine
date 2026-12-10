<?php

require __DIR__ . '/../eeObjectMock.php';
define('SYSPATH', dirname(dirname(dirname(dirname(__DIR__)))) . '/');
define('DEBUG', $argv[1] === 'debug');
define('REQ', $argv[1] === 'cli' ? 'CLI' : 'PAGE');
define('INSTALLER', $argv[1] === 'installer');

if (! in_array($argv[1], ['cli', 'guest'], true)) {
    $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
}
ee()->session->setUserdata('member_id', $argv[1] === 'member' ? 12 : 0);

/**
 * The test process has no HTTP transport.
 *
 * @param int $status Response status code.
 * @return void
 */
function set_status_header($status)
{
}

/**
 * Confirm that the guest diagnostic reached the server's error log.
 *
 * @param string $level Log level.
 * @param string $message Log text.
 * @return void
 */
function log_message($level, $message)
{
    if ($level === 'error' && strpos($message, 'Test diagnostic detail') !== false) {
        fwrite(STDERR, "Recorded diagnostic\n");
    }
}

require SYSPATH . 'ee/legacy/core/Exceptions.php';
(new EE_Exceptions())->show_exception(new RuntimeException('Test diagnostic detail'));
