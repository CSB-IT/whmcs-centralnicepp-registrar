# TLS client certificate

CentralNic **requires** a TLS client certificate for EPP (Operations Manual 10.6). It may be issued
by a CA or self-signed; a self-signed one is used only after it is uploaded (PEM) on the
*Settings → SSL Certificates* page of the Registrar Console. Production and OT&E have separate
consoles (`registrar-console.centralnic.com`, `ote-console.centralnic.com`), so upload the
certificate in each one where it is used. Without a *Client certificate* setting the module does
not try to connect and reports the missing certificate.

## Files

Keep the key **outside the web root**: everything inside the module folder is under the web root,
and its `.htaccess` protects nothing on nginx, or on Apache with `AllowOverride None`. A good place
is e.g. `/etc/whmcs/centralnic/`, readable by the PHP group only. (`certs/` in the module is only
for a development copy; its content is git-ignored.)

| File | What it is | Where it goes |
|---|---|---|
| `*.crt` | public certificate (PEM) | upload in the Registrar Console of that account |
| `*.key` | private key, RSA 4096, unencrypted | WHMCS server only, mode `600`, never upload |
| `*.pem` | certificate + key in one file | alternative to the two files above |

## Generating a certificate

`bin/generate-cert.sh` creates a self-signed certificate (RSA 4096, SHA-256, `clientAuth`, two
years by default) instead of the SHA-1, one-year command the console suggests:

```bash
sudo bin/generate-cert.sh prod --dir /etc/whmcs/centralnic --group www-data
```

It writes `centralnic-prod-client.key`, `.crt` (to upload) and `.pem` (both in one file) into
`--dir`, checks that the key matches the certificate, and prints the fingerprint and the WHMCS
paths. The key and `.pem` are mode 600, or 640 with `--group` (the PHP process's group, so PHP can
read them without making them world-readable). `--dir` is required, and a folder inside the module
is refused unless `--inside-module` is given (development copies only). Other options: `--days N`
(1–3650), `--force` (replace existing files; it never overwrites without it).

Check that the key belongs to the certificate by hand (both lines must be identical):

```bash
openssl x509 -in /etc/whmcs/centralnic/centralnic-prod-client.crt -noout -pubkey | openssl sha256; openssl pkey -in /etc/whmcs/centralnic/centralnic-prod-client.key -pubout | openssl sha256
```

Use a separate certificate for production; do not reuse the OT&E key.

## Uploading

1. Registrar Console (OT&E: `https://ote-console.centralnic.com/`) → *Settings → SSL Certificates*.
2. *Upload certificate* → the `.crt` file (PEM, starts with `-----BEGIN CERTIFICATE-----`).
3. Production only: add the WHMCS server's IP addresses on *Settings → Access list* (OT&E is not
   IP-restricted). Changes take up to 10 minutes.

## Configuring

**WHMCS** (*System Settings → Domain Registrars → CentralNic*):

- *Client certificate (PEM)* (required): full path of the `.crt` (or the combined `.pem`)
- *Client certificate key*: full path of the `.key` (empty with the combined `.pem`)
- *Key passphrase*: only for an encrypted key

Keep the files outside the web root, readable by the PHP user only. A missing or unreadable file
stops the connection with an error naming the file (shown to admins only; clients see a generic
message).

**OT&E smoke test:**

```bash
CENTRALNIC_OTE_USER=... CENTRALNIC_OTE_PASS=... CENTRALNIC_OTE_CERT=/etc/whmcs/centralnic/centralnic-ote-client.crt CENTRALNIC_OTE_KEY=/etc/whmcs/centralnic/centralnic-ote-client.key php bin/ote-smoke.php
```

**Server certificate verification.** The module builds the TLS stream context itself
(`Client::sslContextOptions()`): `verify_peer` and `verify_peer_name` on, `peer_name` = the EPP
host, no self-signed server certificates, TLS 1.2 or newer, plus the client certificate. It does
not use Metaregistrar's `enableCertification()`, because that switches `verify_peer` off whenever
its `$selfsigned` argument is set at all, even to `false` (`isset(false)` is true): with it, any
self-signed certificate for `epp.centralnic.com` would be accepted, and a man in the middle would
get the EPP password and every auth code. CentralNic's server certificate (Sectigo DV, the 2026
one valid until 2027-03-14) is publicly trusted, so the system CA store verifies it. The EPP host
must start with `ssl://` or `tls://`.

## Renewing

Before the certificate expires: generate a new one, upload it next to the old one, switch the
WHMCS paths, test, then remove the old certificate from the console.

```bash
openssl x509 -in /etc/whmcs/centralnic/centralnic-prod-client.crt -noout -enddate
```

CentralNic announces changes of its own server certificates to the registrar's operations e-mail
address (console guide, *Server SSL Certificates*).
