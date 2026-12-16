<?php

namespace RedeLivre\Controllers;

use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Models\StatsRepository;
use RedeLivre\Support\GraphFactory;
use RedeLivre\Support\Insights\ChartPresenter;
use function __t;

final class StatsController extends Controller
{
    private StatsRepository $stats;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->stats = new StatsRepository($this->app->db());
    }

    public function index(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            $this->app->session()->flash('error', __t('stats.sign_in_required', 'Sign in to view analytics.'));
            return $this->redirect('/login');
        }

        $authUser = $this->app->auth()->user();
        $userId = (int)$authUser['id'];
        [$period, $count] = ChartPresenter::resolvePeriod($request);
        $series = $this->stats->timelineStats($userId, $period, $count);
        $metrics = $this->metricDefinitions();
        $slug = $request->query('metric', 'post-impressions');
        $selected = is_string($slug) && isset($metrics[$slug]) ? $slug : 'post-impressions';
        $mostRead = $this->stats->mostRead($userId, $series[0]['period_start']);
        return $this->view('stats/index', compact('authUser', 'period', 'count', 'series', 'metrics', 'selected', 'mostRead'))
            ->header('Cache-Control', 'private, no-store');
    }

    /** Only dates and numbers, with stable machine-readable column names. */
    public function export(Request $request): Response
    {
        $userId = $this->app->auth()->id();
        if (!$userId) {
            return Response::make('', 401);
        }
        [$period, $count] = ChartPresenter::resolvePeriod($request);
        $series = $this->stats->timelineStats($userId, $period, $count);
        $csv = fopen('php://temp', 'w+b');
        fputcsv($csv, array_keys($series[0]), ',', '"', '', "\r\n");
        foreach ($series as $row) {
            fputcsv($csv, $row, ',', '"', '', "\r\n");
        }
        rewind($csv);
        $content = stream_get_contents($csv);
        fclose($csv);
        return Response::make($content)
            ->header('Cache-Control', 'private, no-store')
            ->header('Content-Type', 'text/csv; charset=utf-8')
            ->header('Content-Disposition', 'attachment; filename="rede-livre-' . $period . '.csv"');
    }

    public function chart(Request $request, array $params = []): Response
    {
        if (!$this->app->auth()->check()) {
            return Response::make(__t('stats.errors.unauthorized', 'Unauthorized'), 401)->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        $metricSlug = $params['metric'] ?? '';
        $definitions = $this->metricDefinitions();
        if (!isset($definitions[$metricSlug])) {
            return Response::make(__t('stats.errors.metric_not_found', 'Metric not found'), 404)->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        $authUser = $this->app->auth()->user();
        $userId = (int)$authUser['id'];
        $viewerTimezone = 'UTC';

        [$period, $count] = ChartPresenter::resolvePeriod($request);
        $series = $this->stats->timelineStats($userId, $period, $count);

        $metric = $definitions[$metricSlug];
        $chartData = ChartPresenter::prepareChartData($series, $metric, $period, $viewerTimezone);
        $labels = $chartData['labels'];
        $values = $chartData['values'];

        $sizeOption = strtolower((string)$request->query('size', 'default'));
        $width = 780;
        $height = 360;
        if ($sizeOption === 'hd') {
            $width = 1560;
            $height = 720;
        }

        $svg = static fn () => Response::make(ChartPresenter::buildSvgChart(
            $labels, $values, $metric, $period, $viewerTimezone, $width, $height
        ))->header('Content-Type', 'image/svg+xml')->header('Cache-Control', 'private, no-store');
        if (!GraphFactory::isAvailable() || $request->query('format') === 'svg' || $count > 12) {
            return $svg();
        }

        $title = $metric['title'][$period] ?? ($metric['title']['default'] ?? ($metric['title'] ?? __t('stats.title', 'Insights')));
        $yAxis = $metric['y_axis'];
        $color = $metric['color'];

        try {
            $imageData = GraphFactory::withQuietDeprecations(function () use ($metric, $values, $labels, $title, $yAxis, $color, $width, $height) {
                if ($metric['type'] === 'bar') {
                    $graph = GraphFactory::makeBarGraph($values, $labels, $title, $yAxis, $color, $width, $height);
                } else {
                    $graph = GraphFactory::makeLineGraph($values, $labels, $title, $yAxis, $color, $width, $height);
                }

                $graph->Stroke(_IMG_HANDLER);
                ob_start();
                $graph->img->Stream();
                $imageData = (string)ob_get_clean();

                if ($imageData === '') {
                    throw new \RuntimeException('Generated graph output was empty.');
                }

                return $imageData;
            });

            return Response::make($imageData)
                ->header('Content-Type', 'image/png');
        } catch (\Throwable $exception) {
            error_log('[StatsController] Failed to render JPGraph chart: ' . $exception->getMessage());
            return $svg();
        }
    }

    private function metricDefinitions(): array
    {
        $metrics = [];
        foreach ([
            'post-impressions' => ['post_impressions', 'newspaper'],
            'profile-views' => ['profile_views', 'user'],
            'new-followers' => ['new_followers', 'user_add'],
            'replies' => ['replies', 'comments'],
            'reactions' => ['reactions', 'star'],
            'boosts' => ['boosts', 'feed'],
            'net-followers' => ['net_followers', 'group'],
        ] as $slug => [$key, $icon]) {
            $name = __('insights.' . $key);
            $metrics[$slug] = [
                'key' => $key, 'icon' => $icon, 'label' => $name,
                'title' => ['default' => $name], 'y_axis' => $name, 'type' => 'bar', 'color' => '#124559',
                'description' => __('insights.' . $key . '_help'),
            ];
        }
        return $metrics;
    }
}
