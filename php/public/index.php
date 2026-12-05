<?php

ini_set('display_errors', 0);
ini_set('error_reporting', E_ALL);
function handle_fatal_error() {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR])) {
        $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);

        $err = [
            'errorMessage' => $error['message'],
            'file' => $error['file'],
            'line' => $error['line'],
        ];
        http_response_code(503);
        header('Content-Type: application/json');
        echo json_encode($err);
        die();
    }
}

register_shutdown_function('handle_fatal_error');

if($_SERVER['REQUEST_METHOD'] === 'POST' && $_SERVER['REQUEST_URI'] === '/weveform') {
    include "./helpers/waveform.php";
}