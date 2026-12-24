# Reviewed real-tag wire profile

The verifier is a bounded profile of observed Google SDK transport, not a claim
that arbitrary future Google requests are safe. Unknown parameters, destinations,
events, custom fields, referrers, canaries and failed delivery remain rejected.

## 2026-10-13 observed SDK fields

The controlled local run used a dedicated, owner-supplied test stream.
The primary source was Google's actual served SDK, retained privately under
`artifacts/ga-acceptance/real-tag-diagnostics/actual-test-gtag.js`, SHA256
`c2da94c8b4661fc4b3ed13e9e1b695af125dfa2eebc7b62fc962af397c4149ab`.
Per-request SDK hashes are also recorded by the runner. Google's served content
can change with remote configuration; a hash identifies a capture, not every
future version of the tag.

| Field | Meaning in the captured Google implementation | Accepted value |
|---|---|---|
| `ngs` | Emitted when `allow_google_signals` is false | `1` |
| `_nsi` | New-to-site metadata flag | `1` |
| `rcb` | Per-loaded-SDK random value generated as `floor(Math.random() * 20)` | Canonical integer 0–19 |
| `_tu` | Encoded tag-event feature usage; this capture represents cookie parameters, cookie expiration and Google Signals configuration | Exactly `wAg` |

These meanings were traced through the captured SDK's constant maps, emitters
and feature-bit encoder. They are not interpretations of patient content. The
profile accepts only the stated values when a field is present; it does not
allow arbitrary text or broaden allowed events. Separate privacy/risk review of
all transport and device metadata remains necessary.

## Acknowledged opaque fetches

Google's collection request returned real HTTP 204. Chromium then reported
`net::ERR_ABORTED`, while the original native fetch Promise **resolved** with an
opaque response (`type: opaque`, `status: 0`, `ok: false`). The captured SDK uses
`no-cors` fetch and treats its opaque response as success. CDP diagnostics showed
cancellation after receipt of the response, without a CORS/block reason.

The verifier accepts this specific response-finalization case only when all of
the following evidence exists: a recognized collection endpoint, real HTTP 204,
fetch resource type, `net::ERR_ABORTED`, and independently recorded native fetch
resolution with those exact opaque-response fields. Explicit blocks, CORS
errors, prohibited destinations, rejected Promises, other statuses and missing
resolution evidence fail. A response acknowledgment does not prove GA report
ingestion.

The runner observes the original fetch Promise without changing its arguments,
returned Promise, response or rejection. It hashes actual tag responses and
preserves request headers, bodies and network outcomes. Regression cases cover
the narrow accepted combination and each unsupported alternative.

Opaque cross-origin responses are described by the
[Fetch standard](https://fetch.spec.whatwg.org/#concept-filtered-response-opaque).
Google's guide describes separate
[network and reporting verification](https://developers.google.com/analytics/devguides/collection/ga4/troubleshoot).

## Stream configuration and test safety

The earlier served SDK included enhanced scroll/history/form modules and a
diagnostic observed an automatic scroll event. A later fresh tag no longer
included those modules, and a new withdrawal diagnostic observed no additional
events. This distinction is retained in the captured SDK hashes and test output;
an old trace is not proof of the current console setting.

An optional `AFA_FORBIDDEN_GA_ID` must differ from the test ID. The runner aborts
outbound URLs/bodies referencing that ID before transmission, including encoded
references and non-Google hosts, records the attempt, and fails acceptance.
Allowed test-stream requests use Google's real SDK and responses. Service workers
are blocked in these test contexts so they cannot bypass the interception guard.
This does not constitute acceptance of a production site's service workers.

Receipts cover only the declared origin, configuration, approved pages and
sensitive paths. The three-second observations do not establish long-idle,
real-device, provider, backend or production acceptance.
