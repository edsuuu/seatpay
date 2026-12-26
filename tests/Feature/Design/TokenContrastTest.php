<?php

declare(strict_types=1);

/**
 * @return array<string, array<string, string>> tema => token => cor
 */
function designTokens(): array
{
    $css = (string) file_get_contents(resource_path('css/tokens.css'));
    [$light, $dark] = explode('@media (prefers-color-scheme: dark)', $css);
    preg_match_all('/--([a-z-]+): (#[0-9A-F]{6});/', $light, $lightPairs);
    preg_match_all('/--([a-z-]+): (#[0-9A-F]{6});/', $dark, $darkPairs);
    $lightTokens = array_combine($lightPairs[1], $lightPairs[2]);

    return ['light' => $lightTokens, 'dark' => [...$lightTokens, ...array_combine($darkPairs[1], $darkPairs[2])]];
}

function contrast(string $first, string $second): float
{
    $luminance = function (string $color): float {
        $channels = array_map(function (string $hex): float {
            $value = hexdec($hex) / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(mb_substr($color, 1), 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    };
    $values = [$luminance($first), $luminance($second)];

    return (max($values) + 0.05) / (min($values) + 0.05);
}

test('the themes carry the colors of the design file', function (): void {
    expect(designTokens())->toBe([
        'light' => [
            'paper' => '#FFF6D6', 'ink' => '#1F1A14', 'ink-soft' => '#5A5142', 'accent' => '#BF311C', 'on-accent' => '#FFFFFF',
            'rule' => '#D9CFA8', 'wall' => '#BF311C', 'on-wall' => '#FFFFFF',
        ],
        'dark' => [
            'paper' => '#1C1512', 'ink' => '#F6EEDD', 'ink-soft' => '#B9AE9A', 'accent' => '#FF7A61', 'on-accent' => '#2A0D07',
            'rule' => '#3B302A', 'wall' => '#BF311C', 'on-wall' => '#FFFFFF',
        ],
    ]);
});

test('every pair that is read or that marks a shape has enough contrast', function (string $theme, string $front, string $back, float $minimum): void {
    $tokens = designTokens()[$theme];

    expect(contrast($tokens[$front], $tokens[$back]))->toBeGreaterThanOrEqual($minimum);
})->with(['light', 'dark'])->with([
    'text' => ['ink', 'paper', 4.5],
    'soft text' => ['ink-soft', 'paper', 4.5],
    'accent text and focus ring' => ['accent', 'paper', 4.5],
    'button' => ['on-accent', 'accent', 4.5],
    'button under the mouse' => ['paper', 'ink', 4.5],
    'text on the wall' => ['on-wall', 'wall', 4.5],
    'paper on the wall' => ['paper', 'wall', 3.0],
    'field border' => ['ink-soft', 'paper', 3.0],
]);

test('the math matches known values', function (): void {
    expect(round(contrast('#000000', '#FFFFFF'), 2))->toBe(21.0)
        ->and(round(contrast('#777777', '#FFFFFF'), 2))->toBe(4.48);
});
