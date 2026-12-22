<?php

// optional token, to not run into the rate limit of unauthenticated GitHub API requests
return [
    'parameters' => [
        'todo_by' => [
            'ticket' => [
                'github' => [
                    'credentials' => getenv('TODOBY_GITHUB_TOKEN') ?: null,
                ],
            ],
        ],
    ],
];
