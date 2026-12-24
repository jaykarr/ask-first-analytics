# What was tested for 1.5.0

Tested on 2026-12-24 from the source in this repository. 1.5.0 changes how the
banner looks and is laid out. [The 1.4.0 record](release-validation-1.4.0.md)
covers page rules and collection. One thing changed there: a private page now
reliably pauses other open tabs in browsers without BroadcastChannel.

| Check | Result |
|---|---|
| PHP rules, detection, settings, records and update checks (`npm test`) | Passed |
| Banner, preferences and tag behavior in Chromium with a stand-in for Google (`npm run test:browser`) | 128 passed |
| Installed plugin on WordPress 7.0.9 (`npm run test:wordpress`) | 29 passed |
| Bottom bar, top bar, card and pop-up in Twenty Sixteen, Seventeen, Twenty, Twenty-One and Twenty-Five, light at 1280 and dark at 390 pixels | Equal buttons, no overflow, header menus not covered |

The browser suite checks the pop-up by keyboard, Escape without an answer, the top
bar with normal, fixed, sticky and overlaid headers, and reduced motion. The
WordPress suite checks that the saved banner is styled the same as its preview.

## Not tested

- Divi, Astra, Kadence, and Elementor with its own styles.
- Safari, Firefox, real phones and screen readers.
- Everything listed as not tested for 1.4.0, including the real Google tag.
