# Healthcare site verification (optional developer test)

This is a deeper test for organizations that want documented evidence. It runs
the real Google tag on an isolated copy of a site with made-up data. **It is not
required to use the plugin**, and its record never switches analytics on or off.
Owners use the page check and browser check in the
[setup guide](setup-guide.md).

Nothing here certifies HIPAA compliance. Google does not sign a business
associate agreement for Analytics and must never receive PHI. A visitor's choice
is not a HIPAA authorization. See
[Google's HIPAA policy](https://support.google.com/analytics/answer/13297105?hl=en)
and [HHS tracking guidance](https://www.hhs.gov/hipaa/for-professionals/privacy/guidance/hipaa-online-tracking/index.html),
part of which a federal court vacated in *American Hospital Association v.
Becerra* (N.D. Tex. 2024). Which public pages a practice measures is its own
decision, made with its own advisers.

## What the plugin enforces, and what it cannot see

Always enforced while healthcare protections are on: page-by-page inclusion bound
to the page's content, automatic exclusion of forms, sign-in and portal pages, the
session-long pause, the neutral payload, the page check and the browser check.

Outside its view:

- settings inside the Google account;
- tags that load later or only for some visitors, and tags on pages the browser
  check did not open;
- server-side forwarding, portal and scheduler systems on other domains, and
  CDN or host injection;
- a cache that serves pages before WordPress runs.

Integrate a portal or scheduler that runs on the same site: return `true` from
`ask_first_analytics_sensitive_context` while its session is active, and call
`window.AskFirstAnalytics.suppress()` before showing sensitive content without a
page load. Both pause the rest of the browser session. Put integration versions,
never visitor data, into `ask_first_analytics_review_context`.

## Preparing the copy

1. Inventory tags in themes, plugins, builders, Site Kit, GTM, embeds, CDN/host
   injection and server-side tagging. Remove competing analytics and advertising
   tags. Keep analytics off while preparing the test.
2. Review every candidate public post/page. Approve only eligible content;
   explicitly exclude all patient workflows, confirmations, portal/login/account
   routes, search, personalized content and embedded patient forms. Integrate
   portal/scheduler sessions with the server sensitive-context filter. Recheck return
   pages and referrers. Review the real content, not just a route's name.
3. Configure the exact GA property/stream as above. Save sanitized screenshots
   or configuration evidence and the legal/risk assessment in access-controlled
   storage. Supply no patient data to review fields or this repository.
4. Deploy the exact build and content to a synthetic-only commissioning site,
   with trusted HTTPS, matching caches/templates and no real patients or patient
   traffic. Run the plugin HTML scan successfully against every approved path
   and the intended exclusion targets.
5. In that **non-production** WordPress environment (`local`, `development` or
   `staging`), temporarily set `ASK_FIRST_ANALYTICS_QUALIFICATION` to `true` in
   trusted server configuration. This replaces the browser check for the test and
   preserves every other gate. It does not override pages that are not included
   and does nothing in the `production` environment. Turn analytics on for this
   controlled test only.
6. Run the real-tag suite below, covering every included path. Resolve failures
   and review the network evidence. To keep a record on the site, open
   **Advanced > Developer test record**, load the receipt and complete the
   review fields. The example review JSON is a worksheet, not a receipt.
7. A receipt is bound to the **exact site origin**. One from a staging subdomain
   is useful evidence but cannot be recorded for the production origin. Never
   relabel an active patient site as staging.
8. Before live use, remove the qualification constant, set the correct
   environment, purge caches, and run the page check and browser check.

The plugin verifies receipt structure, origin, destination, build, path coverage,
age and the actual captured review context hash against its current fingerprint.
The suite requires the same nonempty `reviewContextHash` on every tested document
and stores it as receipt `context_hash`; build/content drift during testing fails.
It cannot authenticate a human-produced
file's truth. Administrators must retain the real evidence and review it.

## Actual Google tag tests

These tests operate a deployed synthetic staging site. They do not install the
plugin, approve content, modify WordPress settings or submit patient forms. They
change only test-browser consent, synthetic DOM values and local navigation.
Google's script and collection endpoints are **not mocked**. Staging must allow
the intended requests with valid TLS; blocked/offline Google traffic fails the
approved-traffic test. No login or credentials belong in the command or receipt.

Use an isolated GA test stream without real users. The configured stream must
match the plugin. Provide all currently approved canonical paths and reviewed
synthetic sensitive routes, including intake, confirmation and portal/session
contexts. For a subdirectory installation include the subdirectory in each path.

```bash
AFA_STAGING_SYNTHETIC=1 \
AFA_STAGING_URL='https://commissioning.example.invalid' \
AFA_REAL_GA_ID='G-YOURTESTSTREAM' \
AFA_APPROVED_PATHS='["/qa-public/", "/qa-policy/"]' \
AFA_SENSITIVE_PATHS='["/qa-intake/", "/qa-confirmation/", "/qa-portal/"]' \
npm run test:real-tag
```

`AFA_APPROVED_PATH` supports one approved path when the array is omitted.
`AFA_REAL_TAG_RECORD_DIR` optionally selects a local output directory. By default
the runner uses its test output directory. No environment configuration produces
an explicit **skipped** site test; that result is not acceptance. Partial or
invalid configuration fails.
Set `AFA_FORBIDDEN_GA_ID` to the site's production ID during isolated testing.
The runner rejects matching test/forbidden IDs and blocks any outbound reference
to the forbidden ID before transmission; a blocked attempt fails acceptance.

The suite captures Google tag, Analytics and advertising requests to recognized
Google hosts, including
`analytics.google.com` subdomains, with URL parameters, POST bodies and request
headers. It rejects unexpected destinations, advertising requests, events,
custom parameters, HTTP referrers or synthetic patient canaries. It checks zero
Google requests for unknown/denied preferences and sensitive workflows, approved
traffic for every supplied approved path, sensitive-to-public session suppression,
withdrawal/cookies and history suppression. Every fresh approved page must show
zero Google traffic before grant, then a newly collected approved page view.
Documents must respond successfully at their exact canonical URLs; missing
workflow pages and redirects cannot qualify. Sensitive checks also navigate an
actually granted public document into each sensitive route and back, retaining
outgoing/unload traffic for inspection and rejecting new tag loads during the
transition.
After grant it types a synthetic canary into a test-only form, dispatches a
prevented submit event and scrolls; no form is actually submitted. GA cookies
must be host-only session cookies. Normal navigation to `about:blank` with
listeners active observes unload/beacons before context close and final checks.
It requires successful responses and usable captured headers; offline or blocked
collection cannot qualify a site.

The supported wire profile allows `page_view` and the SDK's `first_visit`,
`session_start` and `user_engagement` events, including equivalent GA transport
flags. It requires the same neutral metadata and destination for every collection
event. It does not expect exactly one Google request: tag/configuration fetches
and SDK traffic are inspected separately. Unknown transport parameters fail and
need review against current primary Google documentation and the captured test
trace; do not accept them with a wildcard.
The [reviewed wire profile](real-tag-wire-profile.md) documents narrowly accepted
SDK transport values and acknowledged opaque-fetch finalization. Missing proof,
genuine failures and unreviewed values remain rejected. HTTP delivery does not
establish GA reporting ingestion; verify that separately in the test property.

`acceptance-receipt.json` has schema `afa-site-acceptance-v1`; its status becomes
`passed` only after all required scenarios finish. `failed` or `incomplete`
receipts cannot qualify a site. `synthetic-network-evidence.json` contains the
test-browser requests and may contain synthetic browser/session identifiers.
Keep these artifacts out of public reports and Git. They contain no actual
patient data when the synthetic-only prerequisite is followed.

Each no-traffic observation is bounded to three seconds. A pass does not cover
all future SDK behavior, remote property changes, scripts absent from the test
deployment, later interactions or every device. Proxied collection, direct
independent vendor API calls and backend forwarding need separate site-specific
source/server/network review; recognized-host browser capture cannot prove their
absence. Actual request schemas may
change independently of the plugin. Repeat and extend the site protocol for
delayed tags, timers, cache variants, consent providers and integrations.

The strict capture includes every `google.com` subdomain. Non-Analytics providers
such as a Google Forms iframe therefore fail its zero-Google requirement. Record
the provider distinction and resolve the reviewed acceptance scope; never relax
the traffic profile merely to obtain a passing receipt. Protected control-only
checks can block those services and record them separately, but cannot qualify
the provider or replace real-tag acceptance.

## Site acceptance checklist

Record a reviewer, date and evidence reference for each item; unresolved items
are a reason to keep analytics off. The automated receipt covers a subset.

- [ ] Exact deployed plugin/source/package identified; same origin, configuration,
      templates and approved content as the reviewed receipt; receipt age within
      the plugin's accepted window (30 days).
- [ ] Every approved page reviewed for actual public content and dynamic embeds;
      new/changed pages stay off. Neutral page-ID mapping retained internally.
- [ ] Actual patient/portal/scheduler sessions denied before scripts run; intake,
      confirmation, account, search, protected content, query routes and sensitive
      referrer/return flows exercised with synthetic values.
- [ ] Exact GA property/stream settings and all integrations checked by a human;
      no identifiers, custom data, enhanced measurement or advertising paths.
- [ ] Unknown, denied, granted, excluded, withdrawn, storage-failed and cross-tab
      states exercised on actual desktop/mobile browsers, including back/forward
      restoration, history changes, unload and long-lived pages.
- [ ] Requests, POST bodies, HTTP referrers, automatic events and cookies reviewed
      after interaction with synthetic inputs, search, links, downloads/video and
      return navigation. No patient form submissions or real patients used.
- [ ] Cached/uncached and CDN/host variations checked; competing/delayed tags and
      external consent provider behavior tested. Static HTML findings resolved.
- [ ] Public notice explicitly identifies Google; risk/legal review and retention,
      access, shutoff and incident responsibilities documented.
- [ ] Qualification removed before live use; page and browser checks passed;
      page/CDN caches purged; responsible owner assigned to re-review changes.

## Risk-analysis worksheet

Record findings and references without patient data. Maintain the full regulated
entity assessment in the site's approved system; this worksheet is a tracking
component inventory, not a replacement for that assessment.

| Item | Site reviewer records |
|---|---|
| Owner and applicability | Responsible privacy/security/legal owners; applicability decision and other privacy requirements reviewed |
| Scope | Exact site origins, routes, devices, forms, portal/session systems, caches and environments |
| Data flow | Recipient, endpoint, identifier/device metadata, neutral page mapping, cookies, retention and access; actual observed traffic reference |
| PHI/identification assessment | Whether any disclosed information can identify a person and relate to their health/care/payment; supporting rationale for each allowed context |
| Threat/failure | Personalized URLs/titles, embedded forms, patient return sessions, stale content/caches, competing tags, property drift, storage or withdrawal failures |
| Safeguards | Denials, page approvals, static payload, consent, integration shutdown, property restrictions and wire tests |
| Residual risk and decision | Likelihood/impact, unresolved concerns, approved scope or decision to keep GA off; reviewer/date and reassessment triggers |
| Remediation | Action, owner, due date and evidence of closure; no patient names or medical information |

HHS identifies tracking as part of regulated entities' risk-analysis and risk
management work. Keep patient workflows on a separately reviewed architecture
when their analytics require PHI. A proxy, hashed identifier or removal of names
alone does not establish de-identification. [HHS tracking guidance](https://www.hhs.gov/hipaa/for-professionals/privacy/guidance/hipaa-online-tracking/index.html).

## Incident shutoff and recovery

1. Choose **Turn off** on the Status tab. Remove/disable competing tag
   sources, GTM/server-side containers and host/CDN injection as applicable.
   Purge every page/CDN cache. Verify with actual browsers that collection has
   stopped, including previously open tabs and delayed requests. Server disable
   does not remotely unload scripts already running in a visitor's tab.
2. Preserve relevant versions, configuration and access-controlled evidence.
   Engage the designated privacy/security owner to assess prior disclosures,
   affected scope and applicable incident/breach procedures. Do not copy patient
   data into plugin review records, tickets, this repository or Google test data.
3. The Google property administrator should assess the appropriate Analytics
   deletion request or User Deletion API workflow and any other recipients.
   Record the administrator's action and outcome reference. Deletion is not a
   substitute for incident assessment or proof that disclosure never occurred.
   [Google's policy/deletion guidance](https://support.google.com/analytics/answer/13297105?hl=en).
4. Resolve the cause, then run the page check and browser check before turning
   analytics on again. Repeat the developer test if your organization relies on it.
