<?php

// router script for the PHP built-in webserver, faking the Jira API

http_response_code((int) file_get_contents(__DIR__ . '/tmp/response-code'));

echo json_encode(['fields' => ['status' => ['name' => trim((string) file_get_contents(__DIR__ . '/tmp/status'))]]]);
