# ISPConfig Automail (fixed)

Automatic mail account setup for domains hosted on an [ISPConfig](https://www.ispconfig.org) server. The user types an e-mail address and a password, and the mail client gets the server names, ports and encryption from your server:

- **Autoconfig** for Thunderbird and other clients that use the same format
- **Autodiscover** for Outlook (IMAP/POP3/SMTP accounts only, not Exchange)

In ISPConfig you set the values for each mail server, and different values for single domains if you need them. A status page shows which of your domains still miss a DNS record.

This is a modified copy of [ISPConfig Automail 1.3](https://schaal-it.com/ispconfig-automail) by Florian Schaal, schaal @it UG. It fixes the answers for Outlook and Thunderbird, makes the module work with current ISPConfig versions and PHP 8, and adds domain settings, the DNS status page and translations. See [CHANGELOG.md](CHANGELOG.md) for details. This copy is not maintained or endorsed by schaal @it or by the ISPConfig project.

## Contents

- [How it works](#how-it-works)
- [Requirements](#requirements)
- [Installation](#installation)
- [Settings and ports](#settings-and-ports)
- [Settings for single domains](#settings-for-single-domains)
- [DNS status](#dns-status)
- [Testing](#testing)
- [Remote API](#remote-api)
- [Troubleshooting](#troubleshooting)
- [Upgrading](#upgrading)
- [Uninstalling](#uninstalling)
- [Known limitations](#known-limitations)
- [Repository layout](#repository-layout)
- [Development](#development)
- [Licence](#licence)

## How it works

The package has two parts:

1. **An ISPConfig module** (`interface/`). It adds an *Automail* tab where the administrator enters the mail settings for each mail server (table `mail_config`) and, if needed, for single domains (table `automail_domain`). It also adds [remote API functions](#remote-api).
2. **A small website** (`website/`). Mail clients send their requests to it. It looks up the settings through the ISPConfig remote API and returns them as XML.

```
mail client ──HTTP(S)──> autoconfig.* / autodiscover.*  ──SOAP──> ISPConfig remote API ──> mail_config
            <───XML────            website/                <──────      automail_get
```

The website chooses the format by the **first part of the host name**: `autoconfig.` returns the Thunderbird format and `autodiscover.` returns the Outlook format. Any other name returns `unknown mode`.

Only the domain part of the address is looked up. The domain must exist in ISPConfig as a mail domain, and its mail server must have an active Automail record. The mailbox itself is not checked.

## Requirements

- ISPConfig 3.1 or newer
- PHP 7 or newer
- A website with PHP and the extensions `soap` and `dom` (`php-soap` and `php-xml` on Debian)
- Apache with `mod_rewrite`, or nginx
- A TLS certificate for the Autodiscover host name

This version runs on Debian 13 with ISPConfig 3.4, Apache and PHP 8.4. The nginx configuration below has not been tested.

## Installation

The examples use these names:

| Name | Meaning |
|---|---|
| `example.com` | your own domain, where the Automail website runs |
| `client.com` | a customer's mail domain |
| `mail.example.com` | your mail server |

### 1. Install the ISPConfig module

Run as root on the server with the ISPConfig interface (the master, in a multi-server setup):

```bash
cd /usr/local/src
git clone https://github.com/m-sebek/ispconfig-automail.git
cd ispconfig-automail
php install.php
```

The script creates the database tables if they do not exist, and copies `interface/` to `/usr/local/ispconfig`. If something fails, it stops with an error message. The files of the website are installed later, in step 7.

### 2. Enable the module

In ISPConfig, open **System > CP Users**, edit the `admin` user and tick the module `automail`. Log out and log in again. The *Automail* tab appears.

### 3. Create a remote user

In **System > Remote Users**, add a user, for example `automail`:

- Set a long random password.
- Tick only **Automail functions**.
- Choose how the website will connect, because it decides the address in `config.php` (step 7):
  - **Website and ISPConfig interface on the same server:** leave remote access off. ISPConfig then accepts this user only from `127.0.0.1` and `::1`, so use `localhost` in `config.php`.
  - **Different servers:** allow remote access and enter the IP address of the web server. Do not leave the address list empty, because an empty list allows every address.

The remote API must be enabled: `remote_api_allowed=yes` in `/usr/local/ispconfig/security/security_settings.ini`.

### 4. Enter the mail server settings

In **Automail > Mail servers**, add one record for each mail server. Recommended values:

| Field | Value |
|---|---|
| Mailserver | the server from the list |
| Provider-ID | a unique ID, for example `example.com` |
| Display Name | a name for your service |
| Hostname IMAP/POP3 | `mail.example.com` |
| Hostname SMTP | `mail.example.com` |
| IMAP Port | `993` |
| POP3 Port | `995` |
| SMTP Port | `465` or `587` |
| SSL IMAP/POP3 | on |
| SSL SMTP | on |
| Active | on |

The host names must match the certificate of your mail server.

### 5. Create the DNS records

For your own domain, pointing to the web server (add AAAA records if you use IPv6):

```
autoconfig.example.com.          A      192.0.2.10
autodiscover.example.com.        A      192.0.2.10
```

For every mail domain:

```
autoconfig.client.com.           CNAME  autoconfig.example.com.
_autodiscover._tcp.client.com.   SRV    0 0 443 autodiscover.example.com.
```

With the SRV record you need only one certificate for all customer domains. Outlook may ask the user to confirm the redirect to `autodiscover.example.com`.

To add the records to new domains automatically, put the last two lines into your ISPConfig DNS template.

### 6. Create the website

In ISPConfig, under **Sites**:

1. Create the website `autoconfig.example.com` with PHP enabled and *Auto-Subdomain* set to *None*.
2. Create an alias domain `autodiscover.example.com` for this website, without a redirect.
3. Turn on SSL and Let's Encrypt for the website. The certificate must contain both names.
4. Leave the redirect from HTTP to HTTPS **off**. The names `autoconfig.client.com` are not in your certificate, so Thunderbird must be able to reach them over plain HTTP.
5. On the *Options* tab, add the directives for your web server.

Apache:

```apache
ServerAlias autoconfig.*
```

nginx:

```nginx
server_name autoconfig.*;

location = /config.php {
    deny all;
}

location / {
    rewrite (?i)autodiscover\.xml$ /index.php last;
    rewrite config-v1\.1\.xml$ /index.php last;
}
```

### 7. Install the website files

Run the installer again, now with the document root of the new site:

```bash
php install.php --website=/var/www/autoconfig.example.com/web
```

It installs the files from `website/` and creates `config.php`. An existing `config.php` or `index.html` is never replaced. If the website runs on a different server than the ISPConfig interface, copy the files from `website/` yourself, rename `htaccess` to `.htaccess` (nginx does not use this file), and set the permissions of `config.php` as described below.

Then edit `config.php`:

```php
<?php
$conf['remote_uri'] = 'https://localhost:8080/remote/';
$conf['remote_user'] = 'automail';
$conf['remote_password'] = 'the password from step 3';
?>
```

If the ISPConfig interface runs on a different server, use its name instead of `localhost`, for example `https://ispconfig.example.com:8080/remote/`. Keep the slash at the end.

The website checks the TLS certificate of `remote_uri`, except on `localhost`, `127.0.0.1` and `[::1]`, because the certificate of ISPConfig is not issued for these names. To change this, add one of these lines:

```php
$conf['verify_tls'] = true;   // always check the certificate
$conf['verify_tls'] = false;  // never check it, for example with a self-signed certificate
```

`config.php` contains a password, so only the user that runs PHP for this website should be able to read it. The installer creates the file this way. It never changes an existing file, but it warns you if every user of the server can read it. To set the permissions yourself, use the owner of the document root, for example `web1`:

```bash
chown web1:root config.php && chmod 640 config.php
```

If PHP runs inside Apache (*Mod-PHP*), use the group `www-data` instead of `root`. Never commit the file to a public repository.

## Settings and ports

The port decides how the connection is encrypted:

| Protocol | Port | SSL on | SSL off |
|---|---|---|---|
| IMAP | 993 | direct TLS | no encryption |
| POP3 | 995 | direct TLS | no encryption |
| SMTP | 465 | direct TLS | no encryption |
| all | any other | STARTTLS | no encryption |

In the XML, this is written as:

| | Thunderbird (Autoconfig) | Outlook (Autodiscover) |
|---|---|---|
| direct TLS | `<socketType>SSL</socketType>` | `<SSL>on</SSL>` |
| STARTTLS | `<socketType>STARTTLS</socketType>` | `<SSL>off</SSL>` and `<Encryption>TLS</Encryption>` |
| no encryption | `<socketType>plain</socketType>` | `<SSL>off</SSL>` |

More details:

- **To leave out a protocol, set its port to `0`.** For example, POP3 port `0` offers only IMAP and SMTP.
- The user name is always the full e-mail address, which is the usual ISPConfig setup.
- Clients are told to use normal password authentication, so keep SSL on.
- Use one record per mail server. If a server has more active records, only one of them is used.

## Settings for single domains

By default, a domain gets the settings of its mail server. In **Automail > Domain settings** you can add a record for a domain that needs something else, for example a different server name or no POP3.

- **Empty fields use the settings of the mail server.** Fill in only what is different.
- The port `0` means that the protocol is not offered to this domain.
- The mail server must still have an active record, and the domain must be a mail domain in ISPConfig.
- If you enter a different server name, the certificate of your mail server must contain it. Otherwise, mail clients show a warning. The module does not create certificates.

## DNS status

**Automail > DNS status** shows for each active mail domain:

| Column | What is checked |
|---|---|
| Mail delivery (MX) | an MX record leads to the mail server of the domain |
| Thunderbird | `autoconfig.` + domain leads to the Automail website |
| Outlook | the SRV record `_autodiscover._tcp` leads to the Automail website on port 443, or `autodiscover.` + domain is a name of this website |

| Result | Meaning |
|---|---|
| OK | the record is correct |
| Found | there is a record, but the Automail website is not in this ISPConfig, so the record cannot be compared |
| Missing | there is no record |
| Leads elsewhere | the record leads to the server that is shown. This can be intended, for example with a spam filter in front of your server. |
| No answer | no DNS server answered |

The page finds the website by its name: an active website or alias domain in ISPConfig whose name starts with `autoconfig.` or `autodiscover.`.

The records are read from the public name servers of each domain, not from the DNS server of your system, so you see what mail clients see. To find these name servers, the page asks the public DNS servers `1.1.1.1` and `8.8.8.8`. To use others, add this line to `/usr/local/ispconfig/interface/lib/config.inc.local.php`:

```php
$conf['automail_dns_servers'] = array('9.9.9.9');
```

The ISPConfig server needs outgoing DNS (UDP port 53). The page only reads records and never changes them.

## Testing

**Autoconfig:**

```bash
curl "http://autoconfig.client.com/mail/config-v1.1.xml?emailaddress=test@client.com"
```

Expected answer (shortened):

```xml
<?xml version="1.0" encoding="UTF-8"?>
<clientConfig version="1.1">
  <emailProvider id="example.com">
    <domain>client.com</domain>
    <displayName>Example Mail</displayName>
    <displayShortName>example.com</displayShortName>
    <incomingServer type="imap">
      <hostname>mail.example.com</hostname>
      <port>993</port>
      <socketType>SSL</socketType>
      <authentication>password-cleartext</authentication>
      <username>%EMAILADDRESS%</username>
    </incomingServer>
    ...
    <outgoingServer type="smtp">
      <hostname>mail.example.com</hostname>
      <port>465</port>
      <socketType>SSL</socketType>
      <authentication>password-cleartext</authentication>
      <username>%EMAILADDRESS%</username>
    </outgoingServer>
  </emailProvider>
</clientConfig>
```

**Autodiscover:**

```bash
curl -H "Content-Type: text/xml" \
  --data "<Autodiscover><Request><EMailAddress>test@client.com</EMailAddress></Request></Autodiscover>" \
  https://autodiscover.example.com/autodiscover/autodiscover.xml
```

Expected answer (shortened):

```xml
<Protocol>
  <SSL>on</SSL>
  <Type>IMAP</Type>
  <LoginName>test@client.com</LoginName>
  <Server>mail.example.com</Server>
  <Port>993</Port>
  <SPA>off</SPA>
  <AuthRequired>on</AuthRequired>
  <DomainRequired>off</DomainRequired>
</Protocol>
```

**DNS:**

```bash
dig +short CNAME autoconfig.client.com
dig +short SRV _autodiscover._tcp.client.com
```

**Password file.** This must return 403:

```bash
curl -o /dev/null -w "%{http_code}\n" http://autoconfig.example.com/config.php
```

## Remote API

A remote user with the permission *Automail functions* can call:

| Function | Result |
|---|---|
| `automail_get($session_id, $domain)` | the active settings for a mail domain as an array, or the text `no data found`. The settings of the domain are already included. |
| `automail_add($session_id, $client_id, $params)` | adds a record for a mail server and returns its ID |

Example:

```php
$session_id = $client->login('automail', 'password');
$id = $client->automail_add($session_id, 0, array(
    'server_id'      => 1,
    'email_provider' => 'example.com',
    'display_name'   => 'Example Mail',
    'in_hostname'    => 'mail.example.com',
    'out_hostname'   => 'mail.example.com',
    'imap_port'      => 993,
    'pop3_port'      => 995,
    'smtp_port'      => 465,
    'use_ssl_in'     => 'y',
    'use_ssl_out'    => 'y',
    'active'         => 'y',
));
$client->logout($session_id);
```

Use the client ID `0` to create the record as the administrator.

## Troubleshooting

| Problem | Likely cause |
|---|---|
| `no data` | The domain is not a mail domain in ISPConfig, its mail server has no active Automail record, or the remote API call failed. A failed call writes a line with `Automail:` and the reason to the PHP error log. Check `config.php`, the permissions of the remote user and its allowed IP addresses. Without remote access, only `localhost` works in `remote_uri` (see step 3). |
| `no data`, and the log says `Could not connect to host` | The server or port in `remote_uri` is wrong or blocked, or its certificate is self-signed, expired or issued for a different name. For the certificate, use the right name or see `verify_tls` in [step 7](#7-install-the-website-files). |
| `unknown mode` | The host name does not start with `autoconfig.` or `autodiscover.`. |
| An HTML page instead of XML | The request has no e-mail address, or it reached the start page `index.html`. |
| HTTP 500 for `config-v1.1.xml`, and the log says `Failed opening required 'config.php'` | The user that runs PHP cannot read `config.php`, see [step 7](#7-install-the-website-files). |
| HTTP 500 for every page, and the log says `Invalid command 'Deny'` | The `.htaccess` is from version 1.4.0 or older. Replace it with [`website/htaccess`](website/htaccess). |
| 404 for `config-v1.1.xml` or `autodiscover.xml` | The rewrite rules are not active: `.htaccess` is missing or still named `htaccess`, `mod_rewrite` is off, or the nginx directives are missing. |
| *No answer* for all domains in the DNS status | A firewall blocks outgoing DNS from the ISPConfig server. |
| HTTP 500, `Class "SoapClient" not found` in the log | The PHP extension `soap` is missing. |
| The client finds the settings, but cannot connect | The mail server does not offer the encryption that belongs to the port, see [Settings and ports](#settings-and-ports). |
| Thunderbird or Outlook does not find the settings | A DNS record is missing or wrong, see [DNS status](#dns-status). |
| Only Outlook does not find the settings | The SRV record is missing or has a wrong port (it must be 443), or `autodiscover.example.com` is not in the certificate. |
| PHP messages before the XML | `display_errors` is on. Turn it off for this website. |

To see the request, the API answer and the result, set `$debug = true` in `autoconfig.inc.php`. The script then writes to `output.log` in its folder, if PHP can write there. The file contains e-mail addresses and API session IDs and can be downloaded from the web, so turn debugging off and delete the file when you finish.

## Upgrading

This works for the original package 1.3 and for older versions of this repository. Your settings, `config.php` and `index.html` stay as they are.

1. In the folder of the repository, run as root:

```bash
git pull
php install.php --website=/var/www/autoconfig.example.com/web
```

If you do not have the repository yet, get it as in [step 1](#1-install-the-ispconfig-module).

2. If the installer says that your `.htaccess` was not replaced, compare it with [`website/htaccess`](website/htaccess).
3. When you upgrade from a version older than 1.4.0: if `remote_uri` in `config.php` points to another server or uses a public host name, that name must have a valid certificate. Otherwise, set [`verify_tls`](#7-install-the-website-files).
4. Log out of ISPConfig and log in again, and run the commands from [Testing](#testing).

**Going back:** the installer saves the previous files in `/var/backups` and prints the name of the archive. This restores them:

```bash
tar -C / -xzpf /var/backups/ispconfig-automail-20261229-120000.tgz
```

The archive contains `config.php` with the password, so only root can read it. Delete old archives when you do not need them any more.

Installing the original package again would remove the fixes.

## Uninstalling

1. In **System > CP Users**, untick the module `automail` for every user that has it.
2. Delete the remote user, the website and the DNS records.
3. Remove the files, as root:

```bash
rm -r /usr/local/ispconfig/interface/web/automail
rm /usr/local/ispconfig/interface/lib/classes/remote.d/automail.inc.php
```

4. Drop the tables from the ISPConfig database. This deletes the Automail settings:

```sql
DROP TABLE mail_config, automail_domain;
```

## Known limitations

- The module does not manage certificates for the server names of single domains.
- STARTTLS for IMAP and POP3 in Outlook follows the [Microsoft specification](https://learn.microsoft.com/en-us/openspecs/exchange_server_protocols/ms-oxdscli/38864ab9-2b31-4b6e-ba28-7844e22e17f6), but it has not been tested with Outlook itself.
- Most translations have not been checked by native speakers. Corrections are welcome.

## Repository layout

| Path | Contents |
|---|---|
| `install.php` | installs the ISPConfig module and creates the table |
| `interface/` | the ISPConfig module and the remote API functions |
| `sql/automail_db.sql` | definition of the database tables |
| `website/` | the website that answers the mail clients |
| `website/config.php` | access to the remote API (example values) |
| `tests/` | tests of the website and of the DNS check |

The first commit is the unmodified original package, so `git log -p` shows every change to the code.

## Development

The tests start the website with a stand-in for the ISPConfig remote API, and the DNS check with a small DNS server, so they do not need ISPConfig or the internet. They need Linux and the PHP extensions `soap`, `dom` and `openssl`:

```bash
php tests/run.php
```

## Licence

BSD licence, see [LICENSE](LICENSE). Copyright (c) 2018 Florian Schaal, schaal @it UG. The changes in this repository are published under the same licence.
