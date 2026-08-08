# Block Theme Adapter

This example shows how to make Ask First Analytics match a WordPress block
theme's design system. Block themes using `theme.json` expose CSS custom
properties through `--wp--preset--*` tokens.

## Setup

1. Copy `adapter.css` to your block theme's directory.
2. Add the following to your theme's `functions.php`:

```php
add_action('wp_enqueue_scripts', function (): void {
    $path = get_stylesheet_directory() . '/ask-first-analytics.css';

    if (file_exists($path)) {
        wp_enqueue_style(
            'theme-ask-first-analytics',
            get_stylesheet_directory_uri() . '/ask-first-analytics.css',
            ['ask-first-analytics-consent'],
            (string) filemtime($path)
        );
    }
}, 110);
```

3. Or use the **Analytics privacy choices** block directly in the Site
   Editor for footer placement — no code required.

## How it works

The plugin stylesheet lives inside a `@layer`, so your unlayered theme CSS
always wins without specificity conflicts. The adapter maps your theme's
`--wp--preset--*` tokens to the plugin's `--afa-*` tokens. Fallback values
ensure the component remains styled even if a token is temporarily missing.
