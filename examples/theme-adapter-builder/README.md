# Page Builder Theme Adapter (Divi, Elementor, etc.)

This example shows how to integrate Ask First Analytics with page builder
themes like Divi, Elementor, or Beaver Builder. Builder themes often apply
broad CSS resets to buttons, links, and form controls that can override the
plugin's styling.

Try **Appearance > Match my site** first. The banner and panel reset builder
button, heading and link styles by themselves, so this file only needs to set
tokens and the look of a control placed in a builder footer. Divi, Elementor and
Beaver Builder themselves have not been tested with 1.5.0.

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

3. Place the consent control in your builder's footer. Options:
   - **Shortcode module:** Add `[ask_first_analytics_privacy_choices]`
   - **Theme Builder footer:** Use a Code or Text module with the shortcode
   - **PHP in child theme:** Use `ask_first_analytics_render_privacy_choices_button()`

## Verifying the integration

After adding the adapter, check these in your browser:

1. The consent prompt appears with your brand colors
2. Both choices are the same size and equally prominent
3. The focus ring is visible when tabbing through controls
4. The prompt does not cover essential page content on mobile
5. The launcher button in the footer matches surrounding links
