# Changelog

## 1.5.1 (2026-12-29)

### Fixed

- **Permissions of a new `config.php`:** `install.php` now gives the file to the owner of the website folder with the group `root` and the mode 640. Before, it used the group of the folder, so all websites of the same client could read the password. If the existing files of the website belonged to `root`, the new `config.php` did too, and PHP could not read it.
- `install.php` warns you if every user of the server can read an existing `config.php`, and prints the command that changes this. It does not change the file itself.

## 1.5.0 (2026-12-29)

### Added

- **Settings for single domains.** A domain can have its own server names, ports, encryption and display name. Empty fields use the settings of the mail server.
- **DNS status.** A page in the module shows for each mail domain whether the records for mail delivery, Thunderbird and Outlook are correct. It asks the public name servers of the domain.
- **`install.php --website=FOLDER`** installs or updates the files of the website too. It keeps `config.php`, `index.html` and a changed `.htaccess`, and refuses a folder with a different website.
- **`install.php` saves the previous files** in `/var/backups` before it changes anything.
- The menu of the module has links to all its pages.

### Fixed

- **Sessions of the remote API are closed** after each request. Before, every request left a session open for 30 minutes.
- **`.htaccess` works without the Apache module `access_compat`.** Before, the whole website answered with HTTP 500 on servers without this old module.

The ideas for the domain settings and the DNS status come from the [edition by nunolu](https://github.com/nunolu/ispconfig-automail). The code is our own.

## 1.4.0 (2026-12-29)

### Fixed: website

- **Outlook with STARTTLS:** IMAP and POP3 on ports other than 993 and 995 are now announced with STARTTLS. Before, Outlook was told to use direct TLS there, for example on ports 143 and 110, and could not connect. SMTP follows the same rule on all ports, not only on 587.
- **Outlook with SSL turned off:** SMTP on port 587 no longer asks for TLS when *SSL SMTP* is off.
- **Special characters:** `&` in *Display Name* no longer results in an empty name.
- **Requests without an address** show the start page without PHP warnings.
- **Host names** are recognised in capital letters too.

### Fixed: ISPConfig module

- **Deleting a record** works again. Current ISPConfig versions refused it with "CSRF attempt blocked".
- **The remote function `automail_add`** works. It now has the parameters `$session_id, $client_id, $params`, like other ISPConfig functions. Before, every call failed.
- **The server filter** in the list works.
- **Error messages** in the form are shown as text instead of internal names such as `provider_error_regex`, and a port that is not a number is reported.

### Changed

- **The TLS certificate of the remote API is now checked**, except on `localhost`, `127.0.0.1` and `[::1]`. If you use a self-signed certificate with another name, set `$conf['verify_tls'] = false;` in `config.php`.
- Failed calls of the remote API are written to the PHP error log.
- New records start with the ports 993 (IMAP) and 995 (POP3) instead of 143 and 110. Existing records do not change.
- The module is translated into all 27 languages of ISPConfig. Before, all files except the German ones contained English texts.
- The *Info* page links to this repository and to the original. It no longer looks up the version of the original package with a DNS query.
- `install.php` checks each step and stops with an error message. Before, it reported success even if the database step had failed.
- The module has an icon in the menu.

### Added

- Tests of the website in `tests/`.

### Removed

- `sql/lib/` and `sql/incremental/`, which nothing used.

## 1.3 with fixes (2026-12-29)

First public version of this copy, based on the original ISPConfig Automail 1.3 by schaal @it (package of 2021-03-02).

- **Autodiscover: `SPA` is `off`.** The original told Outlook to use Secure Password Authentication (NTLM). Mail servers that offer only `PLAIN` and `LOGIN` reject it.
- **Autodiscover: `DomainRequired` is `off`.** The user name is the full e-mail address, so no separate domain is needed.
- **Autoconfig: SMTP on port 465 is announced as `SSL`.** The original always sent `STARTTLS`, which does not work on this port.
- **PHP 8.1 and newer:** no more deprecation messages.
- New English documentation, which replaces the original `README.TXT`.
