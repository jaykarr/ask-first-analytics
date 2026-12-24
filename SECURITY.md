# Security Policy

## Supported Versions
Currently, only the latest release of Ask First Analytics is supported with security updates.

Restricted healthcare mode in 1.3.0 supplies technical safeguards for reviewed
public content; it does not certify HIPAA compliance. Google Analytics prohibits
PHI and supplies no Analytics BAA. Consent is not HIPAA authorization. Keep
patient workflows off and complete the site's property, legal/risk and actual
network review before allowing collection. See the
[healthcare verification protocol](docs/healthcare-site-verification.md).

## Reporting a Vulnerability
If you discover a security vulnerability within Ask First Analytics, please send an email to me@jaykarr.com. 

Please **do NOT file a public issue** for security vulnerabilities. 

We practice responsible disclosure and ask that you give us the opportunity to patch the vulnerability before making it public. We commit to acknowledging reports within 48 hours of receipt.

Include affected plugin/build versions, sanitized reproduction steps and
synthetic evidence. Do not send patient names, medical information, credentials,
live patient URLs or raw patient traffic in a report. Use an approved private
incident channel for regulated information.

## Suspected tracking disclosure

Disable the analytics master switch, disable other tag sources and purge page/CDN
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
and obtain fresh site acceptance before enabling collection again.
