# Healthcare site verification for 1.3.0

Ask First Analytics supports a restricted configuration for reviewed, eligible
public pages. It does not certify a website as HIPAA compliant. Leave analytics
off until the site's privacy/security reviewer has accepted the information
actually disclosed, the Google property configuration, and the deployment.

Google prohibits PHI in Analytics and offers no Analytics BAA. Ordinary cookie
consent is not HIPAA authorization. The limited vacatur identified in HHS's
tracking guidance does not approve all public healthcare pages. A public page
still needs a factual review of its content, users, integrations and disclosures.
See [Google's HIPAA policy](https://support.google.com/analytics/answer/13297105?hl=en)
and [HHS tracking guidance](https://www.hhs.gov/hipaa/for-professionals/privacy/guidance/hipaa-online-tracking/index.html).

## Controls supplied by the plugin

Restricted healthcare mode is on by default, including upgrades. Existing
consent and old exclusions are not page approval or property verification.
Analytics remains blocked until a current review and real-tag acceptance record
exist. Turning off restricted mode is an explicit decision for other uses; it
removes these healthcare gates and is not an alternative healthcare approval.

Only individually reviewed, published public content can collect. Approval is
bound to the current content and relevant template, slug and configuration.
New or changed content needs review again. Request denials, sensitive editor
flags, path/block exclusions and integration denials always override approval.
Search, queries, protected/private content, authenticated/patient contexts and
patient workflows must remain off. Built-in recognition is a guard; the site's
actual portal, scheduling, embedded forms and return routes still need explicit
classification and integration.

The restricted payload uses `Public page N`, a neutral same-site URL ending in
`/analytics/page-N/`, and an explicitly empty page referrer. These values are
set globally, in GA configuration and in the manual page view. Original titles,
URLs, searches, form values, patient identifiers, user IDs and arbitrary custom
parameters are not part of the supported payload. Document and tag referrer
restrictions also reduce HTTP `Referer` disclosure.

This is data minimization, not HIPAA de-identification. Google still receives
network/device information and its SDK may generate browser/session identifiers
and automatic events. The receiving site, neutral page mapping and surrounding
context may still matter. De-identification needs its own supported analysis;
see [HHS de-identification guidance](https://www.hhs.gov/hipaa/for-professionals/special-topics/de-identification/index.html).

Saved visitor preference is distinct from permission to collect on the current
page. A patient workflow creates a persistent browser-local hold,
including later public pages, tabs and future sessions until a controlled
site-data reset. There is no automatic resume API. Portal
and scheduler integrations must also deny server-side collection while a
patient session exists, even when WordPress considers the visitor logged out.
Use `ask_first_analytics_sensitive_context` to return `true` while the site's
trusted portal/scheduler session or patient context is active; this supplies the
initial server denial and browser session hold. `ask_first_analytics_allowed`
can add further denials. Call `window.AskFirstAnalytics.suppress()` **before**
displaying sensitive content and only after the API has initialized. Calling an
optional API before the footer script exists is not a reliable hold. Supply
`ask_first_analytics_review_context` with stable integration versions/configuration
hashes so those changes invalidate approvals; never put patient/visitor/session
identifiers or per-visitor state into that review context.
Saved preference is available through `getState()`; `getEffectiveState()` and
`isSuppressed()` describe current eligibility. These client APIs do not replace
the server denial or protect tags installed by other software. Clearing the hold
requires a controlled reset of browser site data after safe context has been
re-established; consent grant alone does not clear it. Re-qualify that workflow.

Dynamic navigation is unsupported. History, query or fragment changes suppress
analytics; an already loaded tag is followed by a document reload. Sites using
SPA navigation must keep analytics off unless a later release supplies and
qualifies a complete navigation integration. Withdrawal disables collection
before cleanup, clears accessible GA cookies, synchronizes restrictions with
the WP Consent API and reloads a tag-free document. A blocked storage write
cannot authorize analytics. Tags from other plugins may ignore these controls.

## What the site must verify

The plugin stores a human review and evidence references. It does not log in to
Google or independently verify the property using a Google API. A checkbox is
an attestation by the named reviewer; passing site traffic evidence is an
additional requirement. The recorded state can be unverified, verified or
stale. Verification is invalid after relevant build, settings or approved-content
changes, and acceptance evidence expires. Recheck external settings whenever
someone changes the Google property or related integrations; those remote
changes are not automatically observable by this plugin.

Record the exact Google property ID, web-stream ID, measurement ID, reviewer,
review date, evidence reference and legal/risk review reference. Inspect the
actual selected stream, not another property with a similar name. Require:

- Enhanced measurement off, including browser-history page views, form
  interactions, site search, outbound clicks, downloads, video and scrolls.
- Google Signals, granular location/device collection, user-provided data, user IDs, advertising personalization,
  advertising audiences and relevant Ads connections off; no patient-based
  audiences or identifiers in any Google integration.
- No cross-domain connections to portal or scheduling systems; no custom events,
  user properties, custom parameters, server/container tags or other destinations
  that defeat the approved payload and consent restrictions.
- A documented page inventory, patient-session denial integration, Google tag
  inventory, public Google disclosure, retention/access configuration and review
  of applicable privacy requirements.

`send_page_view: false` alone does not disable browser-history page views; this
also requires a stream setting. See [Google's page-view documentation](https://developers.google.com/analytics/devguides/collection/ga4/views).

The plugin's HTML scan checks configuration and rendered HTML. It does not run
scripts, discover every delayed tag, inspect network transmissions, verify
Google settings or prove absence of PHI. Record those limits alongside its
result. A source test, ZIP build or GA Realtime view is also insufficient on its
own.

Restricted responses request `Cache-Control: private, no-store` and vary by
cookie, but an upstream cache can serve a document before WordPress runs or
ignore those headers. Configure page/CDN caches to bypass healthcare documents,
authenticated/patient context and review-sensitive variants, and verify the
actual responses with synthetic sessions. The HTML scan is capped at 100
targets; a partial or stale scan does not unlock collection. More targets need
a bounded site review strategy before enabling this release.

## Commissioning without a production bypass

1. Inventory tags in themes, plugins, builders, Site Kit, GTM, embeds, CDN/host
   injection and server-side tagging. Remove competing analytics and advertising
   tags. Keep the analytics master switch off while preparing the review.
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
   trusted server configuration. This permits qualification before an acceptance
   receipt exists while preserving all other policy gates. It does not override
   unapproved pages or work in the `production` environment. Enable collection
   for this controlled test only.
6. Run the real-tag suite below, covering every currently approved path. Resolve
   failures and review the network evidence. Import its successful acceptance
   receipt and complete the separate human review, evidence and settings fields.
   The example review JSON is a worksheet; it is not an acceptance receipt.
7. Acceptance is bound to the **exact site origin**. A receipt for a separate
   staging subdomain is useful evidence but cannot unlock the production origin.
   Commission on the intended origin before introducing live users/data, using
   an isolated synthetic non-production deployment. Do not relabel an active
   patient site as staging to bypass the verification gate. If the target origin
   cannot be commissioned safely, keep Google Analytics disabled there.
8. Before live use, remove the qualification constant, set the correct production
   environment, confirm current build/settings/content, re-run the HTML scan,
   purge page/CDN caches and complete the site acceptance checklist. Confirm the
   administrator shows current verification before enabling production analytics.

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
mean keep analytics off. The automated receipt covers a subset of this review.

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
- [ ] Qualification removed before live use; current verification shown; page/CDN
      caches purged; responsible owner assigned to re-review changes.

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

1. Disable the plugin's analytics master switch. Remove/disable competing tag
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
4. Resolve the cause, invalidate stale review, repeat commissioning and obtain
   new site acceptance before enabling collection again.
