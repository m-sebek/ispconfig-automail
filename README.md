# ISPConfig Automail (fixed)

Automatic mail account setup for domains hosted on an [ISPConfig](https://www.ispconfig.org) server. The user types an e-mail address and a password, and the mail client gets the server names, ports and encryption from your server:

- **Autoconfig** for Thunderbird and other clients that use the same format
- **Autodiscover** for Outlook (IMAP/POP3/SMTP accounts only, not Exchange)

This is a modified copy of [ISPConfig Automail 1.3](https://schaal-it.com/ispconfig-automail) by Florian Schaal, schaal @it UG. It fixes the answers for Outlook and Thunderbird, makes the module work with current ISPConfig versions and PHP 8, and adds translations. See [CHANGELOG.md](CHANGELOG.md) for details. This copy is not maintained or endorsed by schaal @it or by the ISPConfig project.

## Contents

- [How it works](#how-it-works)
- [Requirements](#requirements)
- [Installation](#installation)
- [Settings and ports](#settings-and-ports)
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

1. **An ISPConfig module** (`interface/`). It adds an *Automail* tab where the administrator enters the mail settings for each mail server. They are stored in the table `mail_config`. It also adds [remote API functions](#remote-api).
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

The script creates the table `mail_config` if it does not exist, and copies `interface/` to `/usr/local/ispconfig`. If something fails, it stops with an error message.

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

In the *Automail* tab, add one record for each mail server. Recommended values:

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

If the ISPConfig interface runs on a different server, use its name instead of `localhost`, for example `https://ispconfig.example.com:8080/remote/`. Keep the slash at the end.

The website checks the TLS certificate of `remote_uri`, except on `localhost`, `127.0.0.1` and `[::1]`, because the certificate of ISPConfig is not issued for these names. To change this, add one of these lines:

```php
$conf['verify_tls'] = true;   // always check the certificate
$conf['verify_tls'] = false;  // never check it, for example with a self-signed certificate
```

`config.php` contains a password, so make sure other users of the server cannot read it, and never commit it to a public repository.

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
| `automail_get($session_id, $domain)` | the active settings for a mail domain as an array, or the text `no data found` |
| `automail_add($session_id, $client_id, $params)` | adds a record and returns its ID |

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
| `no data`, and the log says `Could not connect to host` | The server or port in `remote_uri` is wrong or blocked, or its certificate is self-signed, expired or issued for a different name. For the certificate, use the right name or see `verify_tls` in [step 7](#7-upload-the-website-files). |
| `unknown mode` | The host name does not start with `autoconfig.` or `autodiscover.`. |
| An HTML page instead of XML | The request has no e-mail address, or it reached the start page `index.html`. |
| 404 for `config-v1.1.xml` or `autodiscover.xml` | The rewrite rules are not active: `.htaccess` is missing or still named `htaccess`, `mod_rewrite` is off, or the nginx directives are missing. |
| HTTP 500, `Class "SoapClient" not found` in the log | The PHP extension `soap` is missing. |
| The client finds the settings, but cannot connect | The mail server does not offer the encryption that belongs to the port, see [Settings and ports](#settings-and-ports). |
| Outlook does not find the settings | The SRV record is missing or has a wrong port (it must be 443), or `autodiscover.example.com` is not in the certificate. |
| PHP messages before the XML | `display_errors` is on. Turn it off for this website. |

To see the request, the API answer and the result, set `$debug = true` in `autoconfig.inc.php`. The script then writes to `output.log` in its folder, if PHP can write there. The file contains e-mail addresses and API session IDs and can be downloaded from the web, so turn debugging off and delete the file when you finish.

## Upgrading

This works for the original package 1.3 and for older versions of this repository. Your settings and your `config.php` stay as they are.

1. Get the new version and run `php install.php` as root, as in [step 1](#1-install-the-ispconfig-module). If you already have the repository, run `git pull` first.
2. Back up `autoconfig.inc.php` on your Automail website and replace it with the new [`website/autoconfig.inc.php`](website/autoconfig.inc.php).
3. If `remote_uri` in `config.php` points to another server or uses a public host name, that name must now have a valid certificate. Otherwise, set [`verify_tls`](#7-upload-the-website-files).
4. Run the commands from [Testing](#testing).

Records with IMAP port 143 or POP3 port 110 now work with Outlook too, but direct TLS on 993 and 995 is recommended.

Installing the original package again would remove the fixes.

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

- There is one set of settings per mail server. All domains on that server get the same answer.
- STARTTLS for IMAP and POP3 in Outlook follows the [Microsoft specification](https://learn.microsoft.com/en-us/openspecs/exchange_server_protocols/ms-oxdscli/38864ab9-2b31-4b6e-ba28-7844e22e17f6), but it has not been tested with Outlook itself.
- Most translations have not been checked by native speakers. Corrections are welcome.

## Repository layout

| Path | Contents |
|---|---|
| `install.php` | installs the ISPConfig module and creates the table |
| `interface/` | the ISPConfig module and the remote API functions |
| `sql/automail_db.sql` | definition of the table `mail_config` |
| `website/` | the website that answers the mail clients |
| `website/config.php` | access to the remote API (example values) |
| `tests/` | tests of the website |

The first commit is the unmodified original package, so `git log -p` shows every change to the code.

## Development

The tests start the website with a stand-in for the ISPConfig remote API, so they do not need ISPConfig. They need Linux and the PHP extensions `soap`, `dom` and `openssl`:

```bash
php tests/run.php
```

## Licence

BSD licence, see [LICENSE](LICENSE). Copyright (c) 2018 Florian Schaal, schaal @it UG. The changes in this repository are published under the same licence.
