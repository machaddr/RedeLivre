<?php

namespace RedeLivre\Support;

use Amenadiel\JpGraph\Graph\Graph;
use Amenadiel\JpGraph\Plot\BarPlot;
use Amenadiel\JpGraph\Plot\LinePlot;

final class GraphFactory
{
    public static function isAvailable(): bool
    {
        return (bool)self::withQuietDeprecations(static fn () => class_exists(Graph::class));
    }

    /**
     * Run JPGraph rendering while silencing deprecation notices from the vendor code.
     */
    public static function withQuietDeprecations(callable $callback): mixed
    {
        $previous = error_reporting();
        error_reporting($previous & ~E_DEPRECATED & ~E_USER_DEPRECATED);
        try {
            return $callback();
        } finally {
            error_reporting($previous);
        }
    }

    public static function fallbackPng(string $message, int $width, int $height): string
    {
        if (!function_exists('imagecreatetruecolor')) {
            return '';
        }

        $width = max(1, $width);
        $height = max(1, $height);
        $image = imagecreatetruecolor($width, $height);
        if ($image === false) {
            return '';
        }

        $background = imagecolorallocate($image, 248, 250, 252);
        $foreground = imagecolorallocate($image, 107, 114, 128);
        imagefilledrectangle($image, 0, 0, $width, $height, $background);

        $label = preg_replace('/[^ -~]/', '?', $message) ?? 'Chart unavailable';
        $label = substr($label, 0, 80);
        $y = max(0, (int)round($height / 2) - 7);
        imagestring($image, 3, 10, $y, $label, $foreground);

        ob_start();
        imagepng($image);
        $data = (string)ob_get_clean();
        imagedestroy($image);

        return $data;
    }

    /**
     * Build a JPGraph line chart that fits the Insights layout.
     *
     * @param array<int, int|float> $values
     * @param array<int, string> $labels
     */
    public static function makeLineGraph(
        array $values,
        array $labels,
        string $title,
        string $yAxisTitle,
        string $lineColor = '#2F80ED',
        int $width = 780,
        int $height = 360
    ): Graph
    {
        $graph = self::baseGraph($title, $yAxisTitle, $labels, $width, $height);

        $linePlot = new LinePlot($values);
        $linePlot->SetColor($lineColor);
        $linePlot->SetWeight(2.6);
        $linePlot->mark->SetType(MARK_FILLEDCIRCLE);
        $linePlot->mark->SetFillColor('#ffffff');
        $linePlot->mark->SetColor($lineColor);
        $linePlot->mark->SetWidth(6);
        $graph->Add($linePlot);

        return $graph;
    }

    /**
     * Build a JPGraph bar chart for follower counts.
     *
     * @param array<int, int|float> $values
     * @param array<int, string> $labels
     */
    public static function makeBarGraph(
        array $values,
        array $labels,
        string $title,
        string $yAxisTitle,
        string $barColor = '#2E7D32',
        int $width = 780,
        int $height = 360
    ): Graph
    {
        $graph = self::baseGraph($title, $yAxisTitle, $labels, $width, $height);

        $barPlot = new BarPlot($values);
        $barPlot->SetWidth(0.6);
        $barPlot->SetFillColor($barColor);
        $barPlot->SetColor($barColor);
        $graph->Add($barPlot);

        return $graph;
    }

    /**
     * @param array<int, string> $labels
     */
    private static function baseGraph(string $title, string $yAxisTitle, array $labels, int $width, int $height): Graph
    {
        $graph = new Graph($width, $height, 'auto');
        $graph->SetScale('textlin');
        $graph->img->SetAntiAliasing();
        $graph->img->SetImgFormat('png');
        $graph->img->SetMargin(60, 30, 40, 60);
        $graph->SetFrame(false);
        $graph->title->Set($title);
        self::applyFonts($graph);
        $graph->xaxis->SetTitleMargin(20);
        $graph->xaxis->SetTickLabels($labels);
        $graph->xaxis->SetLabelAngle(self::supportsTrueTypeFonts() ? 35 : 0);
        $graph->xaxis->SetTextTickInterval(1);
        $graph->yaxis->title->Set($yAxisTitle);
        $graph->yaxis->title->SetMargin(35);
        $graph->SetMarginColor('#f8fafc');
        $graph->SetBox(false);
        $graph->SetClipping(true);

        return $graph;
    }

    private static function applyFonts(Graph $graph): void
    {
        if (self::supportsTrueTypeFonts()) {
            $graph->title->SetFont(FF_SANS, FS_BOLD, 12);
            $graph->xaxis->SetFont(FF_SANS, FS_NORMAL, 9);
            $graph->yaxis->title->SetFont(FF_SANS, FS_NORMAL, 10);
            $graph->yaxis->SetFont(FF_SANS, FS_NORMAL, 9);
            return;
        }

        // Fallback to built-in GD fonts when TTF fonts are unavailable.
        $graph->title->SetFont(FF_FONT1, FS_BOLD);
        $graph->xaxis->SetFont(FF_FONT1, FS_NORMAL);
        $graph->yaxis->title->SetFont(FF_FONT1, FS_NORMAL);
        $graph->yaxis->SetFont(FF_FONT1, FS_NORMAL);
    }

    private static function supportsTrueTypeFonts(): bool
    {
        if (!defined('FF_SANS')) {
            return false;
        }
        if (defined('TTF_DIR')) {
            return is_dir(TTF_DIR);
        }

        return function_exists('imagettfbbox');
    }
}
