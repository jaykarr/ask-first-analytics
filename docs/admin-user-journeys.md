# Admin journeys for Ask First Analytics 1.3.0

The administration screen uses five task tabs: **Setup**, **Pages**, **Consent
prompt**, **Site checks**, and **Site review**. Existing tab URLs and saved
settings remain compatible. The healthcare collection gates still apply.

## First setup

Start in Setup. The next-action card links to the first unfinished task:

1. Save the GA4 measurement ID and same-site Privacy Policy. The measurement ID
   begins with `G-`; the numeric property and stream IDs belong in Site review.
2. In Pages, open the actual public content before approving it. Patient forms,
   accounts and appointment workflows stay excluded. Approval alone does not
   enable collection. The initial view includes ordinary public candidates.
3. Review consent wording before testing. The text preview updates while editing;
   the actual theme appearance and persistent privacy control need site testing.
4. In Site checks, resolve competing tags and run the initial HTML check. Its
   completion is not proof of successful network or privacy acceptance.
5. In Site review, review the Google configuration, import the generated receipt,
   identify privately stored evidence and confirm the review statements. A
   developer supplies the synthetic-site test receipt; selecting a file does not
   validate or save it. See [the commissioning protocol](healthcare-site-verification.md).
6. Return to Setup and enable collection when the requirements are met. Visitor
   consent and page restrictions continue to apply.

The Setup checklist derives progress from current saved settings and evidence;
it does not store a separate wizard completion flag. Consent wording is an
optional preparation task, so the mandatory healthcare checklist has five steps.
Staging qualification is clearly identified as synthetic testing and does not
mark the production site review complete.

For Google ID lookup, consult Google's [property ID instructions](https://developers.google.com/analytics/devguides/reporting/data/v1/property-id)
and [stream ID instructions](https://support.google.com/analytics/answer/12332343?hl=en).

## Routine page decisions

Pages offers All pages, Needs review, Approved public pages, Review again,
Excluded pages and Suggestions. Search or filter first, select the shown rows,
then apply a decision. The selection counter and mixed select-all state describe
only the current page of results. Select-all remains visible on phone layouts;
without JavaScript, select individual rows and submit the native form.

- **Needs review:** inspect the page before approving it.
- **Approved:** the current page review is valid; collection still needs the
  site-level requirements and consent.
- **Review again:** content or relevant context changed after approval.
- **Excluded:** a protection rule takes precedence; review the stated reason.

Bulk feedback reports saved and rejected outcomes separately. Dismissing a
suggestion changes a review note, not page approval. Advanced exclusion rules
remain available in a collapsed section.

## Changed or interrupted setup

Setup separates the saved switch from current eligibility:

- **Analytics off:** the switch is off and setup is incomplete.
- **Analytics ready:** requirements are met but the switch remains off.
- **Analytics enabled:** the switch and current requirements permit eligible,
  consented collection; this is not an observation of live traffic.
- **Analytics paused:** the switch is on but a current requirement blocks
  collection. Complete the next task or turn the switch off.
- **Test collection enabled/ready:** a guarded non-production qualification
  environment is active. Production review is still pending.

Relevant changes can make page approval, HTML checks or site evidence stale.
The next-action link leads to the work needed to recover. Renewing a site review
does not change the collection switch; an already-enabled installation can
resume when all requirements are met. Turn the switch off first if it should
remain off after renewal.

## Correcting a rejected site review

The form returns with a focused error summary and field errors. Safe scalar
entries, checklist choices and bounded receipt-summary fields are retained for
five minutes and scoped to the submitting administrator. Malformed, oversized
or arbitrary receipt data is deliberately not retained. Correct the indicated
fields or choose the generated receipt again, then resubmit.

Receipt selection is a JavaScript convenience with a 64 KiB limit. The visible
JSON field and native form validation remain available without JavaScript.
Checks are always enforced again on the server; upload feedback never means a
site has been verified. Export and invalidation actions are grouped under review
maintenance, and collection can always be switched off from Setup.

## Validation boundary

Local admin checks render the real PHP view with synthetic WordPress collaborator
fixtures. They exercise task states, filters, action feedback, receipt loading,
error recovery, keyboard use, no-JavaScript forms and responsive layouts at
320, 768 and 1280 pixels. Visual captures use those same rendered views.

These checks are not installed WordPress acceptance, a real-user usability study
or Google/HIPAA verification. Actual WordPress notices, themes/plugins, permissions,
database writes, caches and synthetic commissioning still need site testing.
