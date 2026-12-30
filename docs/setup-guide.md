# Setup guide

Everything is under **Settings > Ask First Analytics**. A new site sees four
steps. After setup the same screens are the tabs Status, Pages, Appearance and
Advanced.

## 1. Connect

Paste the measurement ID from Google Analytics: Admin > Data streams > your web
stream. It starts with `G-`. If the site has a privacy policy page in WordPress,
the banner links to it.

Change these settings in Google Analytics, because the plugin cannot reach them:

- Enhanced measurement: off
- Google Signals, and granular location and device data: off
- User-provided data: off, and no User-ID
- Google Ads and other advertising links: none
- Data retention: 2 months

## 2. Match your site

The preview is your own home page with the banner on it, at computer or phone
size. **Match my site** reads the colors, fonts, text size, corners and shadow
from your page. If a combination would be hard to read, the plugin darkens or
lightens the text and says so. The two buttons always have the same size.

You can change any of those, and **Use my site's** goes back. Below them you
choose a layout, a light or dark banner, a logo or icon, and an animation. The
centered pop-up covers the page, so it asks more of visitors than a bar or card.
Pages where analytics never runs show a card instead.

Visitors need a way back to their choice. The plugin adds a "Privacy choices"
control in a corner or below the footer. To place it in your own footer, use the
**Analytics privacy choices** block or `[ask_first_analytics_privacy_choices]`.

## 3. Choose pages

The plugin loads your public pages the way a visitor would and sorts them:

| Group | Meaning |
|---|---|
| Changed since you included them | Stopped counting. Look again, then include. |
| Ready for you to review | No forms, booking links or portals were found. |
| Worth a closer look | Something is usually fine but deserves a look, such as a link to your client portal. |
| Included | Can count a visit. Shows the neutral name Google receives. |
| Kept off | Has a form, a portal or booking tool, or a rule that keeps it off. |

Open each page before you include it. Something that appears on every page, such
as a portal link in the menu, is asked once for the whole site.

**Leave out service and condition pages** is the conservative setting. If the
plugin guessed wrong about a page, select it and choose **This is about a
service** or **This is not about a service**.

### Which page is "Public page 12"?

The number is the page's ID in WordPress. The Pages tab shows it beside each
included page, you can search for it, and **Download names, titles and addresses
(CSV)** gives you the whole list to keep beside your reports.

## 4. Check and turn on

- **Page check** loads your public pages and looks for forms, portals and other
  tracking code. It repeats every day and after changes.
- **Browser check** opens your site inside the settings screen as a new visitor.
  It says No, says Allow, visits a kept-off page and turns analytics off again,
  and lists the known tracking services your browser contacted. It sends one or
  two test visits to Google.

Turn off ad blockers for the browser check and reload the screen first. A blocked
Google tag, or one that loads and counts nothing, is a failure because nothing
could be observed. If a speed plugin delays JavaScript, exclude
`ask-first-analytics` from the delay.

The browser check covers the pages it opened, in your browser, at that moment. It
does not read everything inside a request and says nothing about legal
obligations. For a deeper, documented test see
[healthcare site verification](healthcare-site-verification.md).

## When analytics pauses

The Status tab shows the steps back as one numbered path and opens the one to do
now. WordPress also shows a notice, and
one email goes to the site's administrator address.

| Reason | What to do |
|---|---|
| Another tracking service was found | The Status tab shows the code, who adds it where that is known, and where to turn it off. Clear your page cache, then **Check my pages now**. Site Kit's consent mode can stay on. |
| The page check could not finish or is out of date | Run it again. Some hosts block a site from loading its own pages; ask them to allow loopback requests. |
| Settings changed since the browser check | Run the browser check again. |
| A form, embedded booking tool or portal was added to an included page | Only that page stops. Remove it, or leave the page off. |

An ordinary edit to an included page does not stop it. The page keeps counting and
is listed under **Changed since you included them** until you look it over.

Analytics comes back by itself when the reason is gone. To keep it off, choose
**Turn off** on the Status tab.

## Turning it off in an emergency

1. Status > **Turn off**.
2. Clear any page cache or CDN the plugin does not know about.
3. Remove other tracking code. The plugin controls only its own tag.
4. Open tabs keep running until they are reloaded.

[Healthcare site verification](healthcare-site-verification.md#incident-shutoff-and-recovery)
has the follow-up steps for a practice covered by HIPAA.
