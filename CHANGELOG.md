# Changelog

All changes are relative to the original ISPConfig Automail 1.3 by schaal @it (package of 2021-03-02).

## 2026-12-29

First public version of this copy. All code changes are in `website/autoconfig.inc.php`.

### Fixed

- **Autodiscover: `SPA` is now `off`.** The original told Outlook to use Secure Password Authentication (NTLM). Mail servers that offer only `PLAIN` and `LOGIN` reject it.
- **Autodiscover: `DomainRequired` is now `off`.** The user name is the full e-mail address, so no separate domain is needed.
- **Autoconfig: SMTP on port 465 is now announced as `SSL`.** The original always sent `STARTTLS`, which does not work on this port.
- **PHP 8.1 and newer: no more deprecation messages.** XML elements without a value are now created with an empty string instead of `null`.

### Documentation

- New `README.md`, which replaces the original `README.TXT`.
- The documentation recommends IMAP port 993 and POP3 port 995. With the default ports 143 and 110, the answer for Outlook does not work.
