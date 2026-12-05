<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\HealthService;
use Cake\Http\Response;

/**
 * GET /healthz on both doors. Answers 200 when healthy, 503 otherwise, with the checks as JSON.
 */
class HealthController extends AppController
{
    /**
     * @param \App\Service\HealthService $health Injected by the container.
     */
    public function index(HealthService $health): Response
    {
        $checks = $health->checks();
        $healthy = $health->healthy($checks);

        return $this->response
            ->withStatus($healthy ? 200 : 503)
            ->withHeader('Cache-Control', 'no-store')
            ->withType('application/json')
            ->withStringBody((string)json_encode(
                ['status' => $healthy ? 'ok' : 'failing', 'checks' => $checks],
                JSON_THROW_ON_ERROR,
            ));
    }
}
