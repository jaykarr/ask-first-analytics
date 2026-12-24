# Security Policy

## Supported Versions
Currently, only the latest release of Ask First Analytics is supported with security updates.

The healthcare protections are technical safeguards. They do not certify HIPAA
compliance. See the [readme](readme.md) for what they do and their limits.

## Reporting a Vulnerability
If you discover a security vulnerability within Ask First Analytics, please send an email to me@jaykarr.com. 

Please **do NOT file a public issue** for security vulnerabilities. 

We practice responsible disclosure and ask that you give us the opportunity to patch the vulnerability before making it public. We commit to acknowledging reports within 48 hours of receipt.

Include affected plugin/build versions, sanitized reproduction steps and
synthetic evidence. Do not send patient names, medical information, credentials,
live patient URLs or raw patient traffic in a report. Use an approved private
incident channel for regulated information.

## Suspected tracking disclosure

Turn analytics off on the Status tab, disable other tag sources and purge page/CDN
caches. Verify that collection stopped in actual browsers; changing server
settings cannot remotely unload scripts already running in open tabs. Notify the
site's designated privacy/security owner through its own approved process and
preserve restricted evidence for assessment of prior disclosures.

The Google administrator should assess applicable Analytics data-deletion/User
Deletion API steps, retain action/outcome references and assess other recipients.
Deletion does not prove that disclosure did not occur or replace incident/breach
assessment. Record no patient data in plugin review fields, public issues or this
repository. Follow the detailed
[incident shutoff and recovery procedure](docs/healthcare-site-verification.md#incident-shutoff-and-recovery)
and run both checks again before turning analytics back on.
