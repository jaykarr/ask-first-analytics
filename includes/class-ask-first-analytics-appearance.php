<?php
/**
 * Banner appearance: tokens, contrast correction and the live preview.
 *
 * @package AskFirstAnalytics
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

/**
 * Stores a handful of design tokens. Site code can still override every one of
 * them with its own --afa-* rules, because these are printed as weak defaults.
 */
final class Ask_First_Analytics_Appearance
{
    public const PREVIEW_PARAMETER = 'afa_preview';
    private const COLORS = ['surface', 'text', 'link', 'primary-bg', 'primary-text'];
    private const NEUTRAL = ['surface' => '#fffdf8', 'text' => '#1d2327', 'link' => '#135e96', 'primary-bg' => '#1d2327', 'primary-text' => '#ffffff'];

    /** Whether this request is the settings screen's own preview frame. */
    public static function is_preview(): bool
    {
        return isset($_GET[self::PREVIEW_PARAMETER]) && did_action('init') && current_user_can('manage_options')
            && false !== wp_verify_nonce(sanitize_key(wp_unslash((string) $_GET[self::PREVIEW_PARAMETER])), 'ask_first_analytics_preview');
    }

    public static function preview_url(): string
    {
        return add_query_arg(self::PREVIEW_PARAMETER, wp_create_nonce('ask_first_analytics_preview'), home_url('/'));
    }

    /**
     * Keeps only values that are safe inside a stylesheet and readable together.
     *
     * @return array<string, string>
     */
    public static function sanitize_tokens(mixed $input): array
    {
        $input = is_array($input) ? $input : [];
        $tokens = [];

        foreach (self::COLORS as $name) {
            $color = self::hex((string) ($input[$name] ?? ''));
            if ('' !== $color) {
                $tokens[$name] = $color;
            }
        }
        foreach (['font-body', 'font-heading'] as $name) {
            $font = trim((string) ($input[$name] ?? ''));
            if ('' !== $font && strlen($font) <= 300 && 1 === preg_match('/^[\p{L}\p{N}\s,"\'._-]+$/u', $font)
                && 0 === substr_count($font, '"') % 2 && 0 === substr_count($font, "'") % 2) {
                $tokens[$name] = $font;
            }
        }
        if (isset($input['radius']) && '' !== (string) $input['radius'] && is_numeric($input['radius'])) {
            $tokens['radius'] = (string) min(24, max(0, (int) round((float) $input['radius'])));
        }

        return [] === array_intersect_key($tokens, array_flip(self::COLORS)) ? $tokens : self::readable($tokens);
    }

    /** Replaces text colors that do not reach the WCAG AA ratio on their background. @param array<string, string> $tokens */
    private static function readable(array $tokens): array
    {
        $tokens += self::NEUTRAL;
        if (self::contrast($tokens['text'], $tokens['surface']) < 4.5) {
            $tokens['text'] = self::readable_on($tokens['surface']);
        }
        if (self::contrast($tokens['link'], $tokens['surface']) < 4.5) {
            $tokens['link'] = $tokens['text'];
        }
        if (self::contrast($tokens['primary-text'], $tokens['primary-bg']) < 4.5) {
            $tokens['primary-text'] = self::readable_on($tokens['primary-bg']);
        }

        return $tokens;
    }

    private static function readable_on(string $background): string
    {
        return self::contrast('#1d2327', $background) >= 4.5 ? '#1d2327'
            : (self::contrast('#ffffff', $background) >= self::contrast('#000000', $background) ? '#ffffff' : '#000000');
    }

    public static function contrast(string $first, string $second): float
    {
        $light = self::luminance($first);
        $dark = self::luminance($second);

        return (max($light, $dark) + 0.05) / (min($light, $dark) + 0.05);
    }

    private static function luminance(string $color): float
    {
        $channels = array_map(static function (string $pair): float {
            $value = hexdec($pair) / 255;
            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($color, '#'), 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    private static function hex(string $value): string
    {
        $value = strtolower(trim($value));
        if (1 === preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $value, $m)) {
            return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
        }

        return 1 === preg_match('/^#[0-9a-f]{6}$/', $value) ? $value : '';
    }

    /** @param array<string, mixed> $settings */
    public static function css(array $settings): string
    {
        $tokens = 'neutral' === ($settings['appearance'] ?? 'neutral') ? [] : self::sanitize_tokens($settings['appearance_tokens'] ?? []);
        if ([] === $tokens) {
            return '';
        }

        $rules = [];
        foreach ($tokens as $name => $value) {
            $rules[] = '--afa-' . $name . ':' . $value . ('radius' === $name ? 'px' : '');
        }
        if (isset($tokens['surface'])) {
            // Everything derived from the panel and text colors, so custom colors never mix with neutral ones.
            $rules[] = '--afa-surface-elevated:' . $tokens['surface'];
            $rules[] = '--afa-muted:' . $tokens['text'];
            $rules[] = '--afa-border:color-mix(in srgb,' . $tokens['text'] . ' 60%,' . $tokens['surface'] . ')';
            $rules[] = '--afa-secondary-bg:' . $tokens['surface'];
            $rules[] = '--afa-secondary-text:' . $tokens['text'];
            $rules[] = '--afa-focus:' . $tokens['link'];
        }

        return '@layer ask-first-analytics{:where(:root){' . implode(';', $rules) . '}}';
    }
}
