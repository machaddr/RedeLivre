<?php

namespace RedeLivre\Controllers\Api;

use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Models\StatsRepository;

final class StatsController extends ApiController
{
    private StatsRepository $stats;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->stats = new StatsRepository($this->app->db());
    }

    public function series(Request $request, array $params = []): Response
    {
        $auth = $this->authenticate($request, 'profile:read');
        if ($auth instanceof Response) {
            return $auth;
        }

        $period = strtolower((string)$request->query('period', 'weekly'));
        if (!in_array($period, ['weekly', 'monthly'], true)) {
            $period = 'weekly';
        }

        $requested = (int)$request->query(
            $period === 'monthly' ? 'months' : 'weeks',
            $period === 'monthly' ? 12 : 12
        );
        $count = $period === 'monthly'
            ? max(3, min($requested, 24))
            : max(4, min($requested, 52));

        $userId = (int)$auth['user']['id'];

        $series = $this->stats->timelineStats($userId, $period, $count);

        return $this->json([
            'period' => $period,
            'count' => $count,
            'series' => $series,
        ]);
    }
}
