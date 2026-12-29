# ISPConfig Automail (fixed)

Automatic mail account setup for domains hosted on an [ISPConfig](https://www.ispconfig.org) server. The user types an e-mail address and a password, and the mail client gets the server names, ports and encryption from your server:

- **Autoconfig** for Thunderbird and other clients that use the same format
- **Autodiscover** for Outlook (IMAP/POP3/SMTP accounts only, not Exchange)

This is a modified copy of [ISPConfig Automail 1.3](https://schaal-it.com/ispconfig-automail) by Florian Schaal, schaal @it UG. It fixes the answers sent to Outlook, adds SMTP on port 465 for Thunderbird, and removes the deprecation messages on PHP 8. See [CHANGELOG.md](CHANGELOG.md) for details. This copy is not maintained or endorsed by schaal @it or by the ISPConfig project.

## Contents

- [How it works](#how-it-works)
- [Requirements](#requirements)
- [Installation](#installation)
- [Settings and ports](#settings-and-ports)
- [Testing](#testing)
- [Troubleshooting](#troubleshooting)
- [Upgrading from the original package](#upgrading-from-the-original-package)
- [Uninstalling](#uninstalling)
- [Known limitations](#known-limitations)
- [Repository layout](#repository-layout)
- [Licence](#licence)

## How it works

The package has two parts:

1. **An ISPConfig module** (`interface/`). It adds an *Automail* tab where the administrator enters the mail settings for each mail server. They are stored in the table `mail_config`. It also adds the remote API function `automail_get`.
2. **A small website** (`website/`). Mail clients send their requests to it. It looks up the settings through the ISPConfig remote API and returns them as XML.

```
mail client ──HTTP(S)──> autoconfig.* / autodiscover.*  ──SOAP──> ISPConfig remote API ──> mail_config
            <───XML────            website/                <──────      automail_get
```

The website chooses the format by the **first part of the host name**: `autoconfig.` returns the Thunderbird format and `autodiscover.` returns the Outlook format. Any other name returns `unknown mode`.

Only the domain part of the address is looked up. The domain must exist in ISPConfig as a mail domain, and its mail server must have an active Automail record. The mailbox itself is not checked.

## Requirements

- ISPConfig 3.1 or newer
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

The script copies `interface/` to `/usr/local/ispconfig` and creates the table `mail_config` if it does not exist.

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

In the *Automail* tab, add one record for each mail server. These values work with both Thunderbird and Outlook:

| Field | Value |
|---|---|
| Mailserver | the server from the list |
| Provider-ID | a unique ID, for example `example.com` |
| Display Name | a name for your service, without the character `&` |
| Hostname IMAP/POP3 | `mail.example.com` |
| Hostname SMTP | `mail.example.com` |
| IMAP Port | `993` |
| POP3 Port | `995` |
| SMTP Port | `465` or `587` |
| SSL IMAP/POP3 | on |
| SSL SMTP | on |
| Active | on |

> **Change the default IMAP and POP3 ports.** The form offers 143 and 110. With these ports and SSL on, Outlook tries direct TLS on a port that expects STARTTLS, and the connection fails.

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

### 7. Upload the website files

Copy the files from `website/` to the document root of the new site. On Apache, rename `htaccess` to `.htaccess`. On nginx, leave it out.

Then edit `config.php`:

```php
<?php
$conf['remote_uri'] = 'https://localhost:8080/remote/';
$conf['remote_user'] = 'automail';
$conf['remote_password'] = 'the password from step 3';
?>
```

If the ISPConfig interface runs on a different server, use its name instead of `localhost`, for example `https://ispconfig.example.com:8080/remote/`. Keep the slash at the end. The file contains a password, so make sure other users of the server cannot read it, and never commit it to a public repository.

## Settings and ports

What the clients receive for each combination:

**Thunderbird (Autoconfig)**

| Protocol | Port | SSL on | SSL off |
|---|---|---|---|
| IMAP | 993 | `SSL` | `plain` |
| IMAP | other | `STARTTLS` | `plain` |
| POP3 | 995 | `SSL` | `plain` |
| POP3 | other | `STARTTLS` | `plain` |
| SMTP | 465 | `SSL` | `plain` |
| SMTP | other | `STARTTLS` | `plain` |

**Outlook (Autodiscover)**

| Protocol | Port | SSL on | SSL off |
|---|---|---|---|
| IMAP, POP3 | any | `SSL=on` (direct TLS) | `SSL=off` |
| SMTP | 587 | `SSL=off`, `Encryption=TLS` (STARTTLS) | the same |
| SMTP | other | `SSL=on` (direct TLS) | `SSL=off` |

More details:

- **To leave out a protocol, set its port to `0`.** For example, POP3 port `0` offers only IMAP and SMTP.
- The user name is always the full e-mail address, which is the usual ISPConfig setup.
- Clients are told to use normal password authentication. The connection should therefore always be encrypted.
- Use one record per mail server. If a server has more active records, only one of them is used.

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

## Troubleshooting

| Problem | Likely cause |
|---|---|
| `no data` | The domain is not a mail domain in ISPConfig, its mail server has no active Automail record, or the remote API call failed. Check `config.php`, the permissions of the remote user and its allowed IP addresses. Without remote access, only `localhost` works in `remote_uri` (see step 3). |
| `unknown mode` | The host name does not start with lowercase `autoconfig.` or `autodiscover.`. |
| An HTML page instead of XML | The request has no e-mail address, or it reached the start page `index.html`. |
| 404 for `config-v1.1.xml` or `autodiscover.xml` | The rewrite rules are not active: `.htaccess` is missing or still named `htaccess`, `mod_rewrite` is off, or the nginx directives are missing. |
| HTTP 500, `Class "SoapClient" not found` in the log | The PHP extension `soap` is missing. |
| Thunderbird works, Outlook cannot connect | IMAP or POP3 is set to port 143 or 110. Use 993 and 995. |
| Outlook does not find the settings | The SRV record is missing or has a wrong port (it must be 443), or `autodiscover.example.com` is not in the certificate. |
| Warnings before the XML | `display_errors` is on. Turn it off for this website. |

To see the request, the API answer and the result, set `$debug = true` in `autoconfig.inc.php`. The script then writes to `output.log` in its folder, if PHP can write there. The file contains e-mail addresses and API session IDs and can be downloaded from the web, so turn debugging off and delete the file when you finish.

## Upgrading from the original package

The ISPConfig module is the same as in the original package 1.3. Only one file is different:

1. Back up `autoconfig.inc.php` on your Automail website.
2. Replace it with [`website/autoconfig.inc.php`](website/autoconfig.inc.php) from this repository.
3. In the *Automail* tab, change the IMAP and POP3 ports to `993` and `995`, if your records still use 143 and 110.

Your `config.php` and your settings stay as they are. Installing the original package again would remove the fixes.

## Uninstalling

1. In **System > CP Users**, untick the module `automail` for every user that has it.
2. Delete the remote user, the website and the DNS records.
3. Remove the files, as root:

```bash
rm -r /usr/local/ispconfig/interface/web/automail
rm /usr/local/ispconfig/interface/lib/classes/remote.d/automail.inc.php
```

4. Drop the table `mail_config` from the ISPConfig database. This deletes the Automail settings:

```sql
DROP TABLE mail_config;
```

## Known limitations

These come from the original code and are not changed here:

- The website **does not verify the TLS certificate** of the ISPConfig remote API. This is not a problem when both run on the same server. Otherwise, use a trusted network between them.
- The remote function `automail_add` does not pass the client ID that the ISPConfig API needs, so it is not expected to work. Add records in the *Automail* tab.
- The character `&` in *Display Name* results in an empty name.
- With SMTP port 587, Outlook is always told to use STARTTLS, even if *SSL SMTP* is off.
- Except for German, all language files contain English texts.
- The *Info* page of the module looks up the latest version of the **original** package with a DNS query to `schaal-it.net`.

## Repository layout

| Path | Contents |
|---|---|
| `install.php` | installs the ISPConfig module and creates the table |
| `interface/` | the ISPConfig module and the remote API functions |
| `sql/automail_db.sql` | definition of the table `mail_config` |
| `sql/lib/`, `sql/incremental/` | leftovers from the original package; nothing uses them, and `mysql.lib.php` does not load on PHP 8 |
| `website/` | the website that answers the mail clients |
| `website/config.php` | access to the remote API (example values) |

The first commit is the unmodified original package, so `git log -p website/autoconfig.inc.php` shows every change to the code.

## Licence

BSD licence, see [LICENSE](LICENSE). Copyright (c) 2018 Florian Schaal, schaal @it UG. The changes in this repository are published under the same licence.
