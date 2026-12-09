# centralnicepp documentation

| Document | Contents |
|---|---|
| [centralnic-epp.md](centralnic-epp.md) | The CentralNic EPP interface as this module uses it: environments, sessions, objects, renewal model, registry rules, what is deliberately not supported |
| [certificates.md](certificates.md) | TLS client certificate: generating, uploading in the Registrar Console, configuring, renewing |
| [architecture.md](architecture.md) | How the module is built: files, WHMCS functions, contact handling, upstream notes |
| [testing.md](testing.md) | Offline tests, OT&E smoke test, manual test plan in WHMCS, open questions |
| [nginx.conf](nginx.conf) | nginx rules that block web access to `docs/`, `bin/`, `tests/` and `certs/` (the `.htaccess` equivalent) |
| [assets/](assets/) | project icon (`logo.svg`, `logo.png` 512×512), GitHub social preview (`social-preview.svg`, `.png` 1280×640) and the source of the 125×40 WHMCS `logo.png` (`logo-wide.svg`) |

Installation and the list of supported functions are in the [main README](../README.md).

## External references

The registry's own documents are not copied into this repository; read them at the source:

- CentralNic *Registrar Operations Manual*, GDPR and Registry Lock notes, and the EPP XSD bundle:
  Registrar Console (<https://registrar-console.centralnic.com/>)
- EPP core: RFC 5730 (protocol), RFC 5731 (domain), RFC 5732 (host), RFC 5733 (contact), RFC 5734 (TCP transport)
- DNSSEC: RFC 5910 (secDNS-1.1), RFC 4034 (DS record format)
- Redemption grace period: RFC 3915 (rgp-1.0)
- IDN tables: <https://www.centralnic.com/support/idn/tables>
- EPP client library: <https://github.com/metaregistrar/php-epp-client>
