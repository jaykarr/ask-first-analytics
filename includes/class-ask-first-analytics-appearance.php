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
    /** Whole pixels that a site's own styles, or the owner, can set.  */
    public const RANGES = ['text-size' => [14, 22], 'radius' => [0, 24], 'button-radius' => [0, 32]];
    /** The first shadow is for floating panels and the top bar, the second for the bottom bar. */
    public const SHADOWS = [
        'none'   => ['none', 'none'],
        'soft'   => ['0 4px 16px rgb(0 0 0 / 10%)', '0 -4px 16px rgb(0 0 0 / 8%)'],
        'medium' => ['0 12px 40px rgb(0 0 0 / 18%)', '0 -8px 24px rgb(0 0 0 / 12%)'],
        'strong' => ['0 20px 60px rgb(0 0 0 / 34%)', '0 -12px 40px rgb(0 0 0 / 24%)'],
    ];
    public const SIZES = [
        'small'  => ['card-width' => '352px', 'popup-width' => '440px', 'panel-padding' => '16px', 'bar-padding' => '8px'],
        'medium' => [],
        'large'  => ['card-width' => '496px', 'popup-width' => '640px', 'panel-padding' => 'clamp(20px, 5vw, 36px)', 'bar-padding' => '24px'],
    ];
    public const SYSTEM_FONT = 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif';
    public const FONTS = ['body', 'heading', 'system'];
    public const MEDIA = ['none', 'logo', 'site-icon', 'image', 'shield', 'chart'];
    public const MOTIONS = ['none', 'fade', 'slide', 'zoom'];
    public const SCHEMES = ['site', 'dark', 'auto'];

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
        $tokens += self::shape($input);

        return [] === array_intersect_key($tokens, array_flip(self::COLORS)) ? $tokens : self::readable($tokens);
    }

    /** Pixel sizes and the shadow, from the site or from the owner. @return array<string, string> */
    private static function shape(array $input): array
    {
        $shape = [];
        foreach (self::RANGES as $name => [$least, $most]) {
            if (isset($input[$name]) && is_numeric($input[$name])) {
                $shape[$name] = (string) min($most, max($least, (int) round((float) $input[$name])));
            }
        }
        if (is_string($input['shadow'] ?? null) && isset(self::SHADOWS[$input['shadow']])) {
            $shape['shadow'] = $input['shadow'];
        }

        return $shape;
    }

    /**
     * What the owner changed by hand. Anything missing keeps following the site.
     *
     * @return array<string, string>
     */
    public static function sanitize_adjustments(mixed $input): array
    {
        $input = is_array($input) ? $input : [];
        $adjustments = self::shape($input);
        if (in_array($input['font'] ?? '', self::FONTS, true)) {
            $adjustments['font'] = $input['font'];
        }
        if (in_array($input['size'] ?? '', ['small', 'large'], true)) {
            $adjustments['size'] = $input['size'];
        }

        return $adjustments;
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

    /**
     * The same colors for a dark panel. A site that is already dark stays as it is.
     *
     * @param array<string, string> $tokens
     * @return array<string, string>
     */
    public static function dark(array $tokens): array
    {
        $tokens += self::NEUTRAL;
        if (self::luminance($tokens['surface']) < 0.18) {
            return self::readable($tokens);
        }

        $light = $tokens['surface'];
        // A dark text color usually carries the site's own tint. Pure black and mid tones make poor panels.
        $depth = self::luminance($tokens['text']);
        $tokens['surface'] = $depth >= 0.004 && $depth <= 0.04 ? $tokens['text'] : self::NEUTRAL['text'];
        $tokens['text'] = $light;
        for ($step = 0; $step < 10 && self::contrast($tokens['link'], $tokens['surface']) < 4.5; $step++) {
            $tokens['link'] = self::lighter($tokens['link']);
        }
        if (self::contrast($tokens['primary-bg'], $tokens['surface']) < 3) {
            $tokens['primary-bg'] = $light;
            $tokens['primary-text'] = $tokens['surface'];
        }

        return self::readable($tokens);
    }

    private static function lighter(string $color): string
    {
        return '#' . implode('', array_map(
            static fn (string $pair): string => sprintf('%02x', (int) round(hexdec($pair) + (255 - hexdec($pair)) * 0.2)),
            str_split(ltrim($color, '#'), 2)
        ));
    }

    /** Everything derived from the panel and text colors, so custom colors never mix with neutral ones. @param array<string, string> $tokens */
    private static function color_rules(array $tokens): array
    {
        $rules = array_intersect_key($tokens, array_flip(self::COLORS));

        return $rules + [
            'surface-elevated' => $tokens['surface'],
            'muted'            => $tokens['text'],
            'border'           => 'color-mix(in srgb,' . $tokens['text'] . ' 60%,' . $tokens['surface'] . ')',
            'secondary-bg'     => $tokens['surface'],
            'secondary-text'   => $tokens['text'],
            'focus'            => $tokens['link'],
        ];
    }

    /** @param array<string, string> $rules */
    private static function block(string $selector, array $rules): string
    {
        $css = '';
        foreach ($rules as $name => $value) {
            $css .= ('' === $css ? '' : ';') . '--afa-' . $name . ':' . $value;
        }

        return '' === $css ? '' : ':where(' . $selector . '){' . $css . '}';
    }

    /** @param array<string, mixed> $settings */
    public static function css(array $settings): string
    {
        $stored = self::sanitize_tokens($settings['appearance_tokens'] ?? []);
        $adjusted = self::sanitize_adjustments($settings['appearance_adjust'] ?? []);
        $tokens = 'neutral' === ($settings['appearance'] ?? 'neutral') ? [] : $stored;
        $shape = $adjusted + $tokens;
        if (isset($adjusted['radius'])) {
            // Changing the panel's corners must not change the buttons too.
            $shape += ['button-radius' => $tokens['radius'] ?? '6'];
        }
        $fonts = match ($adjusted['font'] ?? '') {
            'body'    => array_fill_keys(['font-body', 'font-heading'], $stored['font-body'] ?? 'inherit'),
            'heading' => array_fill_keys(['font-body', 'font-heading'], $stored['font-heading'] ?? 'inherit'),
            'system'  => array_fill_keys(['font-body', 'font-heading'], self::SYSTEM_FONT),
            default   => array_intersect_key($tokens, ['font-body' => 1, 'font-heading' => 1]),
        };

        $rules = isset($tokens['surface']) ? self::color_rules($tokens) : [];
        $rules += $fonts;
        foreach (array_keys(self::RANGES) as $name) {
            if (isset($shape[$name])) {
                $rules['text-size' === $name ? 'font-size' : $name] = $shape[$name] . 'px';
            }
        }
        if (isset($shape['shadow'])) {
            [$rules['shadow'], $rules['prompt-shadow']] = self::SHADOWS[$shape['shadow']];
        }
        $rules += self::SIZES[$adjusted['size'] ?? 'medium'];

        $css = self::block(':root', $rules);
        $scheme = (string) ($settings['appearance_scheme'] ?? 'site');
        if ('site' !== $scheme) {
            $light = $tokens['surface'] ?? self::NEUTRAL['surface'];
            $dark = self::color_rules(self::dark($tokens)) + ['color-scheme' => 'dark'];
            if (self::luminance($light) >= 0.18) {
                // Most logos are drawn for the site's light background, so they keep it.
                $dark['media-bg'] = $light;
                $dark['media-padding'] = '6px 8px';
            }
            $css .= 'dark' === $scheme ? self::block(':root', $dark)
                : '@media (prefers-color-scheme:dark){' . self::block(':root:not([data-afa-scheme="light"])', $dark) . '}'
                    . self::block(':root[data-afa-scheme="dark"]', $dark);
        }

        return '' === $css ? '' : '@layer ask-first-analytics{' . $css . '}';
    }

    /** Address of the chosen picture, or an empty string when the site has none. @param array<string, mixed> $settings */
    public static function image_url(string $media, array $settings): string
    {
        $id = match ($media) {
            'logo'  => (int) get_theme_mod('custom_logo'),
            'image' => (int) ($settings['banner_image_id'] ?? 0),
            default => 0,
        };
        $url = 'site-icon' === $media ? get_site_icon_url(192) : ($id > 0 ? wp_get_attachment_image_url($id, 'medium') : '');

        return is_string($url) ? $url : '';
    }

    /**
     * Decorative picture above or beside the heading. The heading and message
     * already say who is asking, so screen readers skip it.
     *
     * @param array<string, mixed> $settings
     */
    public static function media_html(string $media, array $settings): string
    {
        if (in_array($media, ['shield', 'chart'], true)) {
            return '<span class="ask-first-analytics-media ask-first-analytics-media--' . $media . '" data-afa-part="media" aria-hidden="true"></span>';
        }
        $url = self::image_url($media, $settings);

        return '' === $url ? '' : '<span class="ask-first-analytics-media" data-afa-part="media" aria-hidden="true"><img src="' . esc_url($url) . '" alt="" decoding="async"></span>';
    }
}
