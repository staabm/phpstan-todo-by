<?php

// router script for the PHP built-in webserver, faking the Jira API

file_put_contents(__DIR__ . '/tmp/requests', "request\n", FILE_APPEND);

echo json_encode(['fields' => ['status' => ['name' => trim((string) file_get_contents(__DIR__ . '/tmp/status'))]]]);
