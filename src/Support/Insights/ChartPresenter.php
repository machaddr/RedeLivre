<?php

namespace RedeLivre\Support\Insights;

use DateTimeImmutable;
use DateTimeZone;
use RedeLivre\Http\Request;
use RedeLivre\Support\Timezones;
use function __t;

final class ChartPresenter
{
    /**
     * Resolve the requested period and sample size for a stats view.
     *
     * @return array{0: string, 1: int}
     */
    public static function resolvePeriod(
        Request $request,
        string $periodParam = 'period',
        string $weeklyParam = 'weeks',
        string $monthlyParam = 'months'
    ): array {
        $period = strtolower((string)$request->query($periodParam, 'weekly'));
        if (!in_array($period, ['weekly', 'monthly'], true)) {
            $period = 'weekly';
        }

        $countParam = $period === 'monthly' ? $monthlyParam : $weeklyParam;
        $defaultCount = 12;
        $requestedCount = (int)$request->query($countParam, $defaultCount);
        $limit = $period === 'monthly' ? 24 : 52;
        $count = $period === 'monthly'
            ? max(3, min($requestedCount, $limit))
            : max(4, min($requestedCount, $limit));

        return [$period, $count];
    }

    /**
     * @param array<int, array<string, mixed>> $series
     * @return array<int, array<string, mixed>>
     */
    public static function trimSeries(array $series, string $period, int $limit = 12): array
    {
        $effectiveLimit = $limit;
        if ($period === 'monthly') {
            $effectiveLimit = min($limit, 12);
        }

        if (count($series) <= $effectiveLimit) {
            return $series;
        }

        return array_slice($series, -$effectiveLimit);
    }

    public static function formatPeriodLabel(string $period, string $isoDate, string $viewerTimezone): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $isoDate, new DateTimeZone('UTC'));
        if (!$date) {
            return $isoDate;
        }

        $targetTz = new DateTimeZone(Timezones::resolve($viewerTimezone));
        $date = $date->setTimezone($targetTz);

        if ($period === 'monthly') {
            return $date->format('M Y');
        }

        return $date->format('M j');
    }

    /**
     * @param array<int, array<string, mixed>> $series
     * @param array<string, mixed> $metric
     * @return array{labels: array<int, string>, values: array<int, int>}
     */
    public static function prepareChartData(array $series, array $metric, string $period, string $viewerTimezone): array
    {
        $labels = [];
        $values = [];
        foreach ($series as $point) {
            $labels[] = self::formatPeriodLabel($period, (string)($point['period_start'] ?? ''), $viewerTimezone);
            $values[] = (int)($point[$metric['key']] ?? 0);
        }

        $noDataLabel = __t('stats.chart.no_data', 'No data');
        if ($labels === []) {
            $labels = [$noDataLabel];
            $values = [0];
        }

        return [
            'labels' => array_values($labels),
            'values' => array_values($values),
        ];
    }

    /**
     * @param array<int, string> $labels
     * @param array<int, int|float> $values
     * @param array<string, mixed> $metric
     */
    public static function buildSvgChart(
        array $labels,
        array $values,
        array $metric,
        string $period,
        string $viewerTimezone,
        int $width = 780,
        int $height = 360
    ): string {
        $noDataLabel = __t('stats.chart.no_data', 'No data');
        if ($labels === [] || $values === []) {
            $labels = [$noDataLabel];
            $values = [0];
        }

        $paddingLeft = 72;
        $paddingRight = 36;
        $paddingTop = 40;
        $paddingBottom = 56;
        $chartWidth = max(1, $width - $paddingLeft - $paddingRight);
        $chartHeight = max(1, $height - $paddingTop - $paddingBottom);
        $count = count($values);
        $color = $metric['color'] ?? '#1D4ED8';
        $chartType = $metric['type'] ?? 'line';
        $rawMax = (float)max($values);
        $rawMin = (float)min($values);

        if ($chartType === 'bar') {
            $maxValue = max(0.0, $rawMax);
            $minValue = min(0.0, $rawMin);
        } else {
            $maxValue = $rawMax;
            $minValue = $rawMin;
        }

        if ($maxValue === $minValue) {
            if ($maxValue === 0.0) {
                $maxValue = 1.0;
                $minValue = 0.0;
            } else {
                $minValue = 0.0;
            }
        }

        $range = $maxValue - $minValue;
        if ($range <= 0) {
            $range = 1.0;
        }

        $zeroValue = 0.0;
        if ($zeroValue < $minValue) {
            $zeroValue = $minValue;
        } elseif ($zeroValue > $maxValue) {
            $zeroValue = $maxValue;
        }

        $zeroNormalized = ($zeroValue - $minValue) / $range;
        $zeroY = $paddingTop + ($chartHeight * (1 - $zeroNormalized));
        $title = (string)($metric['title'][$period] ?? ($metric['title']['default'] ?? ($metric['title'] ?? __t('stats.title', 'Insights'))));
        $yAxis = (string)($metric['y_axis'] ?? 'Value');
        $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeYAxis = htmlspecialchars($yAxis, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $gridLines = max(1, min(4, (int)ceil($range)));
        $grid = [];
        for ($i = 0; $i <= $gridLines; $i++) {
            $y = $paddingTop + ($chartHeight * ($i / $gridLines));
            $value = $maxValue - (($range / $gridLines) * $i);
            $gridValue = htmlspecialchars((string)round($value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $grid[] = sprintf(
                '<g><line x1="%1$.2f" y1="%2$.2f" x2="%3$.2f" y2="%2$.2f" stroke="#e2e8f0" stroke-width="1"/><text x="%4$.2f" y="%5$.2f" font-size="12" fill="#475569">%6$s</text></g>',
                $paddingLeft,
                $y,
                $paddingLeft + $chartWidth,
                $paddingLeft - 12,
                $y + 4,
                $gridValue
            );
        }

        $xLabels = [];
        if ($count > 0) {
            $interval = max(1, (int)floor($count / 6));

            foreach ($labels as $index => $label) {
                if ($index !== 0 && $index !== $count - 1 && $index % $interval !== 0) {
                    continue;
                }

                $safeLabel = htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                if ($chartType === 'bar') {
                    $barSpacing = 8;
                    $barWidth = ($chartWidth - ($barSpacing * ($count + 1))) / max(1, $count);
                    $x = $paddingLeft + $barSpacing + ($index * ($barWidth + $barSpacing)) + ($barWidth / 2);
                } else {
                    $stepX = $count > 1 ? $chartWidth / ($count - 1) : 0;
                    $x = $paddingLeft + ($index * $stepX);
                }

                $xLabels[] = sprintf(
                    '<text x="%1$.2f" y="%2$.2f" font-size="12" fill="#475569" text-anchor="end" transform="rotate(-35 %1$.2f %2$.2f)">%3$s</text>',
                    $x,
                    $height - ($paddingBottom * 0.3),
                    $safeLabel
                );
            }
        }

        $chartElements = [];
        $safeColor = htmlspecialchars($color, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        if ($chartType === 'bar') {
            $barSpacing = 8;
            $barWidth = ($chartWidth - ($barSpacing * ($count + 1))) / max(1, $count);
            $barWidth = max(6, $barWidth);
            for ($i = 0; $i < $count; $i++) {
                $value = (float)$values[$i];
                $normalized = ($value - $minValue) / $range;
                $normalized = max(0.0, min(1.0, $normalized));
                $valueY = $paddingTop + ($chartHeight * (1 - $normalized));
                $barX = $paddingLeft + $barSpacing + ($i * ($barWidth + $barSpacing));
                if ($value >= 0) {
                    $barY = $valueY;
                    $barHeight = max(0.0, $zeroY - $valueY);
                } else {
                    $barY = $zeroY;
                    $barHeight = max(0.0, $valueY - $zeroY);
                }

                if ($barHeight < 1) {
                    $barHeight = 1;
                }

                $chartElements[] = sprintf(
                    '<rect x="%1$.2f" y="%2$.2f" width="%3$.2f" height="%4$.2f" rx="4" ry="4" fill="%5$s"/><title>%6$s — %7$s</title>',
                    $barX,
                    $barY,
                    $barWidth,
                    $barHeight,
                    $safeColor,
                    htmlspecialchars($labels[$i] ?? (string)$i, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                    (int)$value
                );
            }
        } else {
            $stepX = $count > 1 ? $chartWidth / ($count - 1) : 0;
            $points = [];
            for ($i = 0; $i < $count; $i++) {
                $value = (float)$values[$i];
                $heightRatio = ($value - $minValue) / $range;
                $heightRatio = max(0.0, min(1.0, $heightRatio));
                $x = $paddingLeft + ($i * $stepX);
                $y = $paddingTop + ($chartHeight * (1 - $heightRatio));
                $points[] = sprintf('%1$.2f,%2$.2f', $x, $y);
            }

            if ($points === []) {
                $points[] = sprintf('%1$.2f,%2$.2f', $paddingLeft, $paddingTop + $chartHeight);
            }

            $pointsString = implode(' ', $points);
            $chartElements[] = sprintf(
                '<polyline points="%1$s" fill="none" stroke="%2$s" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>',
                $pointsString,
                $safeColor
            );

            for ($i = 0; $i < $count; $i++) {
                $value = (float)$values[$i];
                $heightRatio = ($value - $minValue) / $range;
                $heightRatio = max(0.0, min(1.0, $heightRatio));
                $x = $paddingLeft + ($i * $stepX);
                $y = $paddingTop + ($chartHeight * (1 - $heightRatio));
                $chartElements[] = sprintf(
                    '<circle cx="%1$.2f" cy="%2$.2f" r="4" fill="%3$s"/><title>%4$s — %5$s</title>',
                    $x,
                    $y,
                    $safeColor,
                    htmlspecialchars($labels[$i] ?? (string)$i, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                    (int)$value
                );
            }
        }

        $desc = sprintf(
            '%s chart showing %s across %d periods in timezone %s.',
            $chartType === 'bar' ? 'Bar' : 'Line',
            $safeTitle,
            max(1, $count),
            htmlspecialchars($viewerTimezone, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        );

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%1$d" height="%2$d" viewBox="0 0 %1$d %2$d" role="img" aria-labelledby="title desc"><title id="title">%3$s</title><desc id="desc">%4$s</desc><rect width="100%%" height="100%%" fill="#f8fafc"/><g><rect x="%5$.2f" y="%6$.2f" width="%7$.2f" height="%8$.2f" fill="#ffffff" stroke="#e2e8f0" stroke-width="1"/></g><g>%9$s</g><line x1="%5$.2f" y1="%10$.2f" x2="%11$.2f" y2="%10$.2f" stroke="#94a3b8" stroke-width="1.5"/><line x1="%5$.2f" y1="%6$.2f" x2="%5$.2f" y2="%18$.2f" stroke="#94a3b8" stroke-width="1.5"/><text x="%5$.2f" y="%12$.2f" font-size="13" font-weight="600" fill="#0f172a">%13$s</text><text x="%14$.2f" y="%6$.2f" font-size="13" font-weight="600" fill="#0f172a" text-anchor="end">%15$s</text><g>%16$s</g><g>%17$s</g></svg>',
            $width,
            $height,
            $safeTitle,
            htmlspecialchars($desc, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            $paddingLeft,
            $paddingTop,
            $chartWidth,
            $chartHeight,
            implode('', $grid),
            $zeroY,
            $paddingLeft + $chartWidth,
            $height - ($paddingBottom * 0.6),
            $safeTitle,
            $paddingLeft - 18,
            $safeYAxis,
            implode('', $chartElements),
            implode('', $xLabels),
            $paddingTop + $chartHeight
        );
    }
}
