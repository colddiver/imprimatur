<?php
/*
 * Local overrides for development. Copy to config/app_local.php (ignored by git).
 *
 * Production has no app_local.php: the container is configured with environment
 * variables only (see compose.prod.yaml and deploy/truenas-custom-app.yaml).
 */

use function Cake\Core\env;

return [
    'debug' => filter_var(env('DEBUG', true), FILTER_VALIDATE_BOOLEAN),
];
