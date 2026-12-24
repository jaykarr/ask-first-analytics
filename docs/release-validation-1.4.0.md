# What was tested for 1.4.0

Tested on 2026-12-24 from the source in this repository.

| Check | Result |
|---|---|
| PHP rules, detection, settings, records and update checks (`npm test`) | Passed |
| Banner, preferences and tag behavior in Chromium with a stand-in for Google (`npm run test:browser`) | 94 passed |
| Installed plugin on WordPress 6.8, 6.9 and 7.0.9 (`npm run test:wordpress`) | 27 passed on each |
| Installed banner at five screen sizes, and sensitive pages (`test:site:ui`, `test:site:controls`) | Passed on WordPress 6.8 |
| Banner matched to Twenty Fifteen, Seventeen, Twenty-One, Twenty-Four and Twenty-Five, at 1280 and 360 pixels | Equal buttons, no overflow, contrast 10:1 or better |

The WordPress suite walks through setup, edits an included page, adds a competing
tracker, switches to the conservative setting, looks up neutral names, tries every
action without permission, uninstalls, and checks each screen at 320, 768 and 1280
pixels for serious accessibility problems.

## Not tested

- The real Google tag with 1.4.0. Every request above went to a stand-in.
- Safari, Firefox, real phones and screen readers.
- Divi, Astra, Kadence, and Elementor with its own styles.
- Caching plugins, CDNs, multisite and MySQL. The test sites use SQLite.
- Hosts that block a site from loading its own pages.
- A live update from a GitHub release. The checksum and signature rules were
  tested with local files only.

None of this establishes HIPAA compliance or a legal conclusion.
