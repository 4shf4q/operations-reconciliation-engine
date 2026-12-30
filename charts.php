<?php

declare(strict_types=1);
require_once __DIR__ . '/ui.php';

/** Smallest of 1, 2, 2.5 or 5 times a power of ten that is not below the value. */
function roundStep(float $value): float
{
    $power = 10 ** floor(log10($value));
    foreach ([1, 2, 2.5, 5, 10] as $factor) { if ($factor * $power >= $value) { return $factor * $power; } }
    return 10 * $power;
}

function shortNumber(float $value): string
{
    if ($value >= 1000000) { return rtrim(rtrim(number_format($value / 1000000, 1), '0'), '.') . 'M'; }
    return $value >= 10000 ? number_format($value / 1000) . 'K' : number_format($value);
}

/**
 * Two bars per label on one scale. Floats are used for drawing only.
 *
 * @param array<string, array{0: string, 1: string}> $data label => two decimal strings
 * @param array{0: string, 1: string} $series names
 */
function barChart(string $description, array $data, array $series): void
{
    $highest = max(1, ...array_map(fn ($pair) => max((float) $pair[0], (float) $pair[1]), array_values($data)));
    $step = roundStep($highest / 4); $steps = (int) ceil($highest / $step); $top = $step * $steps;
    [$left, $plotTop, $base, $width] = [52, 12, 208, 900];
    $slot = ($width - $left) / count($data); $bar = min(24, $slot * 0.32);
    $y = fn (float $value): float => round($base - $value / $top * ($base - $plotTop), 1);
    echo '<ul class="legend">';
    foreach ($series as $i => $name) { echo '<li><svg viewBox="0 0 12 12" aria-hidden="true"><rect class="series-', $i + 1, '" width="12" height="12" rx="3"/></svg>', h($name), '</li>'; }
    echo '</ul><div class="chart"><svg viewBox="0 0 ', $width, ' 236" role="group" aria-label="', h($description), '">';
    for ($i = 0; $i <= $steps; $i++) {
        $line = $y($i * $step);
        echo '<path class="grid" d="M', $left, ' ', $line, 'H', $width, '"/><text x="', $left - 8, '" y="', $line + 4, '" text-anchor="end">', shortNumber($i * $step), '</text>';
    }
    $x = $left;
    foreach ($data as $label => $pair) {
        $tip = $label . "\n" . $series[0] . ': ' . money($pair[0]) . "\n" . $series[1] . ': ' . money($pair[1]);
        echo '<g tabindex="0" role="img" aria-label="', h(str_replace("\n", ', ', $tip)), '" data-tip="', h($tip), '"><rect class="hit" x="', round($x + 2, 1), '" y="', $plotTop, '" width="', round($slot - 4, 1), '" height="', $base - $plotTop, '"/>';
        foreach ($pair as $i => $value) {
            $barLeft = round($x + $slot / 2 + ($i === 0 ? -$bar - 1 : 1), 1); $barTop = $y((float) $value); $height = $base - $barTop;
            if ($height > 0) { $radius = min(4, $height); echo '<path class="series-', $i + 1, '" d="M', $barLeft, ' ', $base, 'v', -($height - $radius), 'q0 ', -$radius, ' ', $radius, ' ', -$radius, 'h', round($bar - 2 * $radius, 1), 'q', $radius, ' 0 ', $radius, ' ', $radius, 'v', $height - $radius, 'z"/>'; }
        }
        echo '<text x="', round($x + $slot / 2, 1), '" y="228" text-anchor="middle">', h((string) $label), '</text></g>';
        $x += $slot;
    }
    echo '</svg></div>';
}

/** One bar split into parts, with a legend that carries the numbers. @param array<string, array{0: string, 1: int}> $parts name => [CSS class, count] */
function splitBar(string $description, array $parts): void
{
    $total = array_sum(array_column($parts, 1)); $x = 0.0;
    echo '<svg class="split" viewBox="0 0 1000 14" preserveAspectRatio="none" role="img" aria-label="', h($description), '">';
    foreach ($parts as [$class, $count]) {
        if ($count === 0) { continue; }
        $width = $count / $total * 1000;
        echo '<rect class="', $class, '" x="', round($x, 1), '" width="', round(max(2, $width - 4), 1), '" height="14"/>';
        $x += $width;
    }
    echo '</svg><ul class="legend">';
    foreach ($parts as $name => [$class, $count]) { echo '<li><svg viewBox="0 0 12 12" aria-hidden="true"><rect class="', $class, '" width="12" height="12" rx="3"/></svg>', h($name), ' <strong>', countText($count), '</strong></li>'; }
    echo '</ul>';
}
