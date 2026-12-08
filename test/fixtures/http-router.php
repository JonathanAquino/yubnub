<?php

switch (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)) {
    case '/small': echo 'hello'; break;
    case '/large': echo str_repeat('x', 100000); break;
    case '/redirect': header('Location: /small', true, 302); break;
    case '/slow': usleep(600000); echo 'slow'; break;
    default: http_response_code(404);
}
