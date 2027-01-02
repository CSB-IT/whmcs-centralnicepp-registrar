<img src="docs/assets/logo.png" alt="" width="96" align="right">

# centralnicepp – WHMCS registrar module for the CentralNic registry

Registers and manages domains in the TLDs and SLDs run on the CentralNic registry platform
(gTLDs such as `.xyz`, `.online`, `.site`, ccTLDs, and SLDs such as `.uk.com`) through the
CentralNic EPP server (`epp.centralnic.com:700`, OT&E: `epp-ote.centralnic.com:700`). Built on
[metaregistrar/php-epp-client](https://github.com/metaregistrar/php-epp-client) 1.0.16+. Every fact comes from a live EPP call; the only local table is
`mod_centralnicepp_contacts` (contacts the module created or synced, so registrations of the same
person reuse them).

Detailed documentation is in [docs/](docs/README.md): the CentralNic EPP interface, the TLS client
certificate, the module architecture and testing.

## Install

1. Download `centralnicepp-<version>.zip` from the
   [Releases](https://github.com/CSB-IT/whmcs-centralnicepp-registrar/releases) page and unzip it in
   `[WHMCS]/modules/registrars/`; it holds the `centralnicepp/` folder, dependencies included, without
   the tests and development scripts. From a clone, copy the repository folder (with `vendor/` and
   `vendor-scoped/`) to `[WHMCS]/modules/registrars/centralnicepp/` instead.
   To rebuild the dependencies: `composer install --no-dev` (it also runs `bin/scope-vendor.php`).
   The module uses its own copy of metaregistrar/php-epp-client under the
   `CentralNicEpp\Vendor\Metaregistrar\EPP` namespace (`vendor-scoped/`), so other WHMCS modules that
   bundle a different Metaregistrar version neither break it nor get its
   version. `vendor/metaregistrar/` is only the source of that copy and is left out of the Composer
   autoloader.
2. In the CentralNic Registrar Console: add the server's IP addresses (*Settings → Access list*),
   upload a TLS client certificate (*Settings → SSL Certificates*, required; self-signed is fine,
   create it outside the web root, see [docs/certificates.md](docs/certificates.md)) and set the
   EPP password (*Passwords*).
   Keep *Always treat premium domains as unavailable* and *Always treat domains which require
   claims acknowledgements as unavailable* switched on (see below).
3. Activate **CentralNic** under *System Settings → Domain Registrars*: registrar ID (e.g. `H1234567`),
   EPP password, certificate paths. *Test environment* uses OT&E (an OT&E account from the console's
   *Test* page, with its own certificate upload).
4. Language strings: include `lang/<language>.inc.php` from `[WHMCS]/lang/overrides/<language>.php`
   (english, hungarian, german, slovenian, spanish, polish, czech,
   romanian, chinese, slovak, croatian, italian), e.g. in `english.php`:
   `include __DIR__ . '/../../modules/registrars/centralnicepp/lang/english.inc.php';`. Each
   language needs its own include: WHMCS does not fall back to the override of another language, and the
   module then shows its built-in English texts.
5. Web access: the module folder carries a deny-all `.htaccess` (only `logo.png` is served) for
   Apache with `AllowOverride` enabled. On nginx, include [docs/nginx.conf](docs/nginx.conf) in the
   WHMCS `server { }` block. Copy the module without `.DS_Store` files and without `certs/` keys.
6. Assign the TLDs to the module under *Domain Pricing*.

No additional domain fields are needed: the registry has no registrant identity extension.

## Renewal model: auto-delete

The module requires CentralNic's **auto-delete** renewal policy (*Renewal Policy: Automatically
delete expired domains*). The default is auto-renew: ask CentralNic support to make auto-delete
available for the account, then select it in the Registrar Console. A domain that is not renewed before its expiry date is not renewed or billed by the registry: it goes
to *Pending Deletion* (Redemption Grace Period) at expiry and can be restored for 30 days.

What this means in WHMCS:

- The renewal has to reach the registry **before** the expiry date. WHMCS sends it when the renewal
  invoice is paid, so generate renewal invoices early enough.
- A renewal paid after the expiry date still works: RenewDomain restores the domain first, then
  renews it (CentralNic may charge a restore fee).
- Sync reports a domain on `pendingDelete` / in redemption as expired.
- Under *Domain Pricing*, set the TLDs' **Grace Period to 0 days** (the registry has no grace period
  after expiry on this policy) and the **Redemption Grace Period to 30 days**, with a fee that covers
  the restore.
- Keep the policy on *auto-delete* in the OT&E account too, so tests behave like production.

The module supports only this policy. On auto-renew the registry would renew and bill every
unrenewed domain at expiry; the module has no handling for that, so do not use it with an auto-renew account.

## Supported functions

Register, transfer (contacts replaced with ours once it completes), registrar lock turned on
automatically after registration and transfer, renew (RGP restore first when
in redemption), nameservers,
child nameservers, registrar lock (`clientTransferProhibited`), contact details (registrant, admin,
tech, billing), EPP code (a new auth code each time – CentralNic never returns the old one), delete,
Sync, TransferSync, GetDomainInformation, CheckAvailability (EPP `domain:check`), and a client area
DNSSEC page (DS records).

**Not supported, on purpose:** premium and Early Access names (the fee extension is not used, so the
registry refuses to register, renew or transfer them through the module; with the console settings
above they show as unavailable anyway), trademark-claims and sunrise registrations (launch
extension), Registry Lock, the EPP message queue.

## Security

The module takes these measures: verified TLS to the registry (the
upstream library's certificate option silently disabled verification), contacts never shared
between WHMCS clients, no "already registered" success for someone else's domain, management
checks and generic errors in the client area, auth codes masked in logs, a safer expire script,
the TLS key outside the web root, and deny-all web access to the module folder. Details:
[docs/architecture.md](docs/architecture.md#security-measures). To report a vulnerability, see
[SECURITY.md](SECURITY.md).

## Registry rules the module follows

- **Contacts depend on the suffix**: most need registrant, admin and tech, but some SLDs (e.g.
  `uk.com`, `hu.net`, `de.com`) take no contacts at all; the module registers those without
  contacts, and their contact details page says the registry keeps none. The list is
  `CENTRALNICEPP_NO_CONTACT_SUFFIXES` in `helpers.php`; if the registry answers otherwise, registration
  retries with the other model and the activity log asks to update the list. Contact data is sent in the `int`
  (ASCII) postal form only, so accented names are transliterated (`Kovács` → `Kovacs`). Whois shows
  no contact data by default (GDPR opt-out model); the module does not opt anything in.
- **Transfers**: contacts stay with the losing registrar and cannot be assigned anew, so after a
  transfer the domain gets new contacts of ours from the client's WHMCS details (not on suffixes
  without contacts).
- **authInfo**: write-only; 16–48 characters with upper and lower case, digit and symbol (24 generated).
- **Contact changes**: only the address, phone and email of a contact are changed in place, because it may be
  on more domains of the client; another name or organisation gives this domain another contact.
- **Unused contacts are purged** by CentralNic; the module never reuses a contact on `pendingDelete`.

## CLI scripts

- `bin/sync-contacts.php [--dry-run] [--prune] [--domain=example.xyz]` – copies the contacts of the
  existing domains from CentralNic into `mod_centralnicepp_contacts`; `--prune` drops contacts that are
  gone or on `pendingDelete`.
- `bin/generate-cert.sh NAME --dir DIR [--group GROUP] [--days N] [--force]` – creates the
  self-signed TLS client certificate CentralNic requires (`DIR/centralnic-NAME-client.{crt,key,pem}`,
  outside the web root); upload the `.crt` in the Registrar Console.
- `CENTRALNIC_OTE_USER=… CENTRALNIC_OTE_PASS=… CENTRALNIC_OTE_CERT=… CENTRALNIC_OTE_KEY=… php bin/ote-smoke.php`
  – runs the module's commands on OT&E (no WHMCS needed); `CENTRALNIC_OTE_USER2`/`…_PASS2` add a
  transfer test. See [docs/testing.md](docs/testing.md).
- `bin/build-release.sh VERSION [GIT-REF]` – builds the installable package
  `dist/centralnicepp-VERSION.zip` (and `.sha256`) from the committed files of GIT-REF (default `HEAD`).
- `php tests/parse-test.php`, `php tests/module-test.php`, `php tests/lang-test.php`, `php tests/xml-validate.php DIR` –
  offline tests (response parsing, WHMCS functions against a fake EPP client, language files, schema validation
  against the XSD bundle from the Registrar Console).

## Releases

Pushing a version tag (`git tag -a v1.1 -m "…" && git push origin v1.1`) runs the
[Release workflow](.github/workflows/release.yml): it validates `composer.json` / `composer.lock`,
checks that `vendor-scoped/` matches `vendor/metaregistrar/`, runs the offline tests, builds the
package with `bin/build-release.sh`, runs the tests again on the unpacked package, and publishes a
GitHub release with `centralnicepp-<tag>.zip` and its SHA-256 checksum.

## Logos

`docs/assets/logo.png` (512×512, from `logo.svg`) is the project icon;
`docs/assets/social-preview.png` (1280×640, from `social-preview.svg`) is the GitHub social preview
image (*Settings → General → Social preview*); `logo.png` in the module root (125×40, from
`docs/assets/logo-wide.svg`) is the logo WHMCS shows for the module. Re-render after changing a source:

```bash
rsvg-convert -w 512 -h 512 docs/assets/logo.svg -o docs/assets/logo.png
rsvg-convert -w 1280 -h 640 docs/assets/social-preview.svg -o docs/assets/social-preview.png
rsvg-convert -w 125 -h 40 docs/assets/logo-wide.svg -o logo.png
```

## Status

In production use with WHMCS. The offline tests pass, and the OT&E smoke test passed on 2026-11-20
on `fm` (with contacts) and `uk.com` (without contacts). The OT&E transfer test needs a second OT&E
account; the open questions (renew after restore, check reasons, transfer query) are listed in
[docs/testing.md](docs/testing.md#4-open-questions).

## License

Copyright © 2026 CSB IT Bt. Licensed under the GNU General Public License, version 3 or (at your
option) any later version; see [LICENSE](LICENSE). The bundled metaregistrar/php-epp-client
(`vendor/`, `vendor-scoped/`) is MIT-licensed by Metaregistrar BV; its `LICENSE.md` is kept with it.

CentralNic and WHMCS are trademarks of their respective owners. This is an independent project, not
affiliated with or endorsed by CentralNic or WHMCS.
