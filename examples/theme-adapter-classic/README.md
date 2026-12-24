# Classic Theme Adapter

This example shows how to make Ask First Analytics match a traditional
WordPress theme that uses standard CSS values (hex colors, font stacks)
rather than `theme.json` preset tokens.

Try **Appearance > Match my site** first. This file is for themes that want to
control the tokens in code.

## Setup

1. Copy `adapter.css` to your child theme's directory and rename it to
   `ask-first-analytics.css`.
2. Add the following to your child theme's `functions.php`:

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

3. Place the persistent control in your footer template:

```php
<?php
if (function_exists('ask_first_analytics_render_privacy_choices_button')) {
    ask_first_analytics_render_privacy_choices_button([
        'label'   => 'Privacy choices',
        'class'   => 'site-footer__link',
        'element' => 'a',
    ]);
}
?>
```

## How it works

Replace the color values, fonts, and border-radius in `adapter.css` with
your theme's actual design values. The plugin inherits theme typography by
default, so you may only need to set colors and shape.
