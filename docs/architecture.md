# Architecture

## Design rules

- **Live data only.** Every status, date, nameserver and contact comes from an EPP call at the time
  WHMCS asks. There are no local mirror tables of domains or statuses.
- **One local table:** `mod_centralnicepp_contacts` remembers the contacts the module created or
  synced, so a new registration for the same person reuses the existing contact.
  A renewal that got no answer is also noted for 30 days (`centralniceppLostRenewal` in WHMCS's `tbldomains_extra`).
- **`vendor/` is never patched.** Fixes and additions to metaregistrar/php-epp-client live in
  `lib/CentralNicEpp/Epp/`, so `composer update` is safe.
- **Own namespace for the library.** All WHMCS modules share one PHP process, and Metaregistrar's
  class names are global: the first module to load `eppConnection` would decide the version for all
  of them. `bin/scope-vendor.php` (run by Composer after install/update) therefore copies the library
  to `vendor-scoped/` with the namespace `CentralNicEpp\Vendor\Metaregistrar\EPP` and its own classmap
  autoloader; `vendor/metaregistrar/` is excluded from the Composer autoloader. The copy is generated,
  never edited by hand. Other modules that scope the library should use their own prefix, not
  this one, so each module can move to another Metaregistrar version on its own.
- **WHMCS-independent core.** `CentralNicEpp\Epp\Client` knows nothing about WHMCS; the CLI smoke test
  and the offline tests use it directly.
- **Standard prices only.** The fee extension is not announced at login, so the registry refuses
  every billable command on premium and Early Access names; nothing is bought above the base price.

## Files

```
centralnicepp.php                  WHMCS registrar functions (centralnicepp_RegisterDomain, ...)
helpers.php                     WHMCS glue: settings, client factory, contact data, contact reuse
dnssec.tpl                      client area DNSSEC page
logo.png                        125x40 module logo for the WHMCS admin (source: docs/assets/logo-wide.svg)
lang/*.inc.php                  english, hungarian, german, slovenian, spanish, polish, czech, romanian, chinese, slovak, croatian, italian strings (DNSSEC page, client area errors)
lib/CentralNicEpp/Epp/
  Client.php                    session handling and one method per EPP command
  Connection.php                eppConnection + secDNS, rgp and corrected response mapping
  InfoDomainResponse.php        domain:info with secDNS and RGP getters
  InfoContactResponse.php       contact:info with decoded getters and statuses
vendor-scoped/                  generated: metaregistrar/php-epp-client as CentralNicEpp\Vendor\Metaregistrar\EPP
bin/scope-vendor.php            builds vendor-scoped/ from vendor/metaregistrar/ (run by Composer)
bin/sync-contacts.php           fills mod_centralnicepp_contacts from the registry
bin/ote-smoke.php               OT&E test run without WHMCS
bin/generate-cert.sh            creates a self-signed TLS client certificate
bin/build-release.sh            builds the release zip (also run by .github/workflows/release.yml)
tests/                          offline tests (no network, no WHMCS)
certs/                          TLS client certificates (content git-ignored)
docs/                           this documentation; docs/assets/ the project icon (512x512) and logo sources
```

## EPP client

`helpers.php: centralnicepp_epp()` builds one `Client` per PHP process from the registrar settings:
*Test environment* selects OT&E; environment variables `CENTRALNIC_OTE_HOST`, `CENTRALNIC_OTE_PORT`,
`CENTRALNIC_PROD_HOST`, `CENTRALNIC_PROD_PORT` override the hosts (e.g. for a tunnel).

`Client` connects and logs in on the first command, keeps the session for the rest of the request or
cron run, sends `<hello>` after 240 s idle (CentralNic drops sessions after 300 s) and logs out in
its destructor. Each answer is awaited once, for 30 s without data (the library's 5 further reads are
switched off). After a transport failure (a timeout, a closed connection, a failed `<hello>`) or a 25xx
answer the connection is closed without a logout and the next command opens a new one, so it cannot read
the late answer of the failed command. A failed command is never repeated: the registry may have executed
it. Every command is written to the WHMCS module log (`logModuleCall`) with the password
masked. *Raw EPP log file* additionally writes the library's raw traffic log.

`domainCheck()` splits long lists into commands of 50 names (the registry limit); a command that
fails as a whole is repeated name by name, and names that still fail are reported as unknown.

Ownership checks (`Client::isOurs()`) compare an object's clID with the registrar ID,
case-insensitively. EPP errors are thrown as `eppException` with the EPP result code; connection
problems as an `eppException` with a code below 2000 or a `RuntimeException`
(`Client::isTransportError()`). The WHMCS functions turn both into `['error' => ...]`.

Domain and nameserver names are sent as lower-case ASCII, an IDN as its A-label
(`centralnicepp_asciiDomain()`); searches in `tbldomains` accept both forms (`centralnicepp_domainForms()`).

## Contact data

- Taken from WHMCS's `original` params (the top-level ones have accents stripped by WHMCS) and
  transliterated by `centralnicepp_ascii()` (`Any-Latin; Latin-ASCII`, iconv as fallback): CentralNic
  wants the `int` postal info in 7-bit ASCII, and the module sends only `int`.
- name = first + last name (the company when there is no person), org = company.
- Phone normalised to E.164a (`+36.301234567`) or left out; `UK` becomes `GB`.
- Mandatory at the registry: name, city, country, email — checked before sending.
- No `contact:disclose`: CentralNic hides every element by default.

## Contact reuse (`centralnicepp_contactFor`)

Contacts belong to one WHMCS client (`mod_centralnicepp_contacts.userid`). They are never shared
between clients: a contact shared by two clients would let one client's edit rewrite the other's
domains, and show one client's data to the other.

1. Rows of `mod_centralnicepp_contacts` of the same WHMCS client with the same email, newest first.
2. For each, `contact:info`: reuse it if it is ours, not on `pendingDelete` (unlinked contacts are
   purged by CentralNic) and its data still matches.
3. Otherwise create `PREFIX-XXXXXXXX`; on 2302 (id taken) retry with a new id, up to 3×.
4. Store the new contact. Within one request the same data always maps to the same contact.

New domain: registrant from the client details, admin from the WHMCS admin params (the client or
the default contact, as WHMCS is configured; deduplicated with the registrant), tech = the *Tech
contact ID* setting, else the admin contact. No billing contact.

## Suffixes without contacts

Some suffixes take no contacts at all ([centralnic-epp.md](centralnic-epp.md#suffixes-with-and-without-contacts));
`CENTRALNICEPP_NO_CONTACT_SUFFIXES` lists them and `centralnicepp_suffixHasContacts()` decides for a name.

- **RegisterDomain** creates no contacts for them and sends `domain:create` without any. If the
  registry answers 2004 "Contacts are prohibited" (contacts sent) or 2003 "registrant … missing"
  (none sent), it retries once with the other model and writes an activity log line asking to
  update the list. On 2302 for such a domain there is no registrant to compare, so it counts as
  this order's only when it is ours, has no contacts, was created in the last 30 minutes, and no
  other live WHMCS row holds the name.
- A domain with no registrant has no contacts (`centralnicepp_domainHasContacts()`): GetContactDetails
  and SaveContactDetails return a message (`centralnicepp_error_nocontacts`), and the transfer contact
  takeover does nothing.

## Saving contact details

A contact is usually on more domains of its client, so a change in place reaches all of them.
`centralnicepp_SaveContactDetails` groups the domain's roles by contact, and checks and plans everything
before the first change:

- only the **address, phone and email** are ever **updated in place**, and only in a contact of ours that
  is **this WHMCS client's alone** and whose every role is saved with the same data; the name and
  organisation are sent as the registry has them;
- any other role (another name or organisation, a contact shared with a role that gets other data, of
  another or unknown WHMCS client, or another registrar's) gets **a contact of this client** with its data
  (reused or new), on this domain only, all role changes in one `domain:update`;
- the configured registrar tech contact is never changed.

"This client's alone" (`centralnicepp_contactEditableBy()`): recorded for exactly this client, and the
domain it was created for does not belong to another client now. EPP cannot tell which domains use a
contact, so Sync compares the contacts of every domain with their recorded client and marks those of
another client as shared (`userid` 0). Until the first Sync after a domain is moved between clients only
the contact's own first domain is recognised; `bin/sync-contacts.php --domain=NAME` closes that gap at once.

`GetContactDetails` shows another registrar's contact (after a transfer) as an empty form, so saving
it replaces the contact.

## Premium, Early Access and claims names

Not sold. The registrar account treats premium and claims names as unavailable (Registrar Console
account settings), so `domain:check` reports them unavailable and `CheckAvailability` shows them as
reserved. Because the login announces neither the fee nor the launch extension, the registry also
refuses a create, renew or transfer of such a name sent by the module (for example a premium domain
transferred in by hand).

## Renewal policy

The module requires CentralNic's **auto-delete** policy: at the expiry date a
domain that was not renewed goes to `pendingDelete` with the `redemptionPeriod` RGP status; nothing
is renewed or billed by the registry.

- **RenewDomain** sends `domain:renew` before expiry; a domain already in redemption is restored
  first (`rgp:restore`, effective at once), then renewed from its old expiry date.
- **Sync** reports `pendingDelete` / redemption as expired.
- **RequestDelete** is only needed to drop a domain before its expiry date.

Only this policy is supported. On auto-renew (the CentralNic default) the registry renews and bills
every domain at expiry, and a domain not paid in WHMCS would have to be deleted within the 45-day
Auto-Renew Grace Period to get the renewal credited; the module does not do that.

## Security measures

- **TLS**: own stream context, server certificate and name verified, TLS 1.2+, client certificate
  (see [certificates.md](certificates.md#configuring)); `ssl://` / `tls://` hosts only.
- **Logs**: the module log masks the EPP password and every authInfo code of request and response
  (`Client::authInfoValues()`). The optional raw EPP log must be an absolute path outside the WHMCS
  directory and is created with mode 0600.
- **Client area**: state-changing functions (nameservers, child nameservers, lock, contacts, EPP
  code, DNSSEC) first check that the WHMCS row is this module's, Active, and the newest live row of
  its name (`centralnicepp_assertClientMayManage()`). Only the admin area (`ADMINAREA`) and the command
  line are exempt; an environment that is not recognised (e.g. the WHMCS API) is checked like the client
  area. Child nameservers must be under the domain.
  Clients see registry answers, validation messages and the warnings against repeating a renewal
  (`CentralNicEppNotice`), but connection or configuration errors
  only as a generic message (details in the activity log, `centralnicepp_error()`).
- **DNSSEC page**: POST + `check_token()` for every change, strict DS validation, records removed
  by value, every template variable escaped, the confirmation text JSON-encoded.
- **Registration**: an "object exists" answer counts as success only for a domain of ours with this
  order's registrant, created in the last 30 minutes (a retried order), never for another domain.
- **Transfer**: a failed request counts as success only if the transfer is pending with us as the
  requester, or the domain is ours with a transfer date in the last 7 days (so a domain already with us
  cannot be ordered away). After a transport error or a refused login nobody has checked the auth code: a domain of ours must
  then have been transferred since the request (a transfer may change the code), and for a pending transfer
  a `domain:info` with the code checks it (a wrong one is refused with 2202).
  Never when the auth code was refused or another WHMCS row or client holds the
  domain (not even a Pending or Expired one). TransferSync does not take over a domain that another live row or client holds either.
- **Input**: postcodes and emails are restricted before they reach the EPP library, which does not
  escape those two elements.
- **Web access**: deny-all `.htaccess` in the module root (only `logo.png` is served) and in each
  subfolder; [nginx.conf](nginx.conf) for nginx. The TLS key belongs outside the web root.

## WHMCS functions

| Function | EPP |
|---|---|
| RegisterDomain | host check/create for out-of-zone NS; contact reuse/create (only where the suffix takes contacts); `domain:create`, retried once with the other contact model on 2004 / 2003. Guards against WHMCS calling it twice in one request; on 2302 checks whether this order created the domain. Then `domain:update` adds `clientTransferProhibited` (failure only logged) |
| TransferDomain | `domain:transfer op=request` with the EPP code and the period; if executed at once (1000), finished at once (see TransferSync). After an error `domain:info` and `transfer op=query` tell whether it was executed all the same, see *Security measures*; if there was no answer and they cannot tell, the error says how to finish it by hand (*Pending Transfer* in WHMCS) |
| RenewDomain | `domain:info`; `rgp:restore` first if in redemption; `domain:renew` from the registry expiry date, unless that date (after a restore) is already the ordered years later than `tbldomains.expirydate` (14 days tolerance) and still in the future: then an earlier renewal was executed and its answer lost, and the error asks to correct the WHMCS date instead of charging again. If `domain:renew` itself gets no answer, one `domain:info` follows at once: a moved expiry date is a success, anything else an error that asks to check the date before retrying. That renewal is remembered for 30 days: if the registry date has moved by then, the first retry sends nothing and says so, even after the domain sync has moved the WHMCS date (WHMCS keeps the failed renewal in its module queue) |
| Get/SaveNameservers | `domain:info`, then add/remove the difference; missing out-of-zone hosts created |
| Register/Modify/DeleteNameserver | `host:create` / `host:update` / `host:delete` |
| Get/SaveRegistrarLock | `clientTransferProhibited` |
| GetContactDetails | `contact:info` of registrant, admin, tech (and billing if present); a domain without contacts → a message instead |
| SaveContactDetails | see above; a domain without contacts → a message instead |
| GetEPPCode | sets a new random authInfo (write-only at CentralNic) and returns it |
| RequestDelete | `domain:delete` |
| Sync | `domain:info`: another registrar's clID → transferred away (an error instead on a 2201 refusal, or if our recorded registrant contact belongs to that same registrar, i.e. the EPP username is not our clID; domains without contacts cannot be told apart this way); contacts recorded for another client are marked shared; `pendingDelete`/redemption → expired; else active + expiry date |
| TransferSync | `domain:info`: ours (an error if another live WHMCS row or client holds the domain) → `clientTransferProhibited` added if missing and contacts of the old registrar replaced (none on a domain without contacts; failures only logged), completed. The registrant data come from the params, or from WHMCS (`GetClientsDetails`, HTML-decoded, or the order's registrant contact; admin = registrant) when the params have only the domain fields, as from the WHMCS cron; else `transfer op=query`: rejected / cancelled → failed; otherwise no change |
| GetDomainInformation | nameservers, expiry, lock, restorable flag |
| CheckAvailability | `domain:check` (50 per command) for every TLD WHMCS asks; reserved / blocked / premium / claims reasons → reserved |
| dnssec (client area) | `domain:info` DS list; secDNS add/remove |

## Upstream notes (metaregistrar 1.0.16)

| Issue | Handling |
|---|---|
| secDNS and rgp both map domain:info to their own response class | `Connection` maps it to `InfoDomainResponse`, which reads both |
| `eppCreateContactRequest` / `eppUpdateContactRequest` send only the first postal info | the module sends only `int` anyway |
| `eppInfoContactRequest` with an authInfo in CDATA mode passes a DOM node as element text (TypeError) | `Client::contactInfo()` sends no authInfo |
| `enableCertification($cert, $pw, false)` turns `verify_peer` off (`isset(false)` is true) | not used: `Client::sslContextOptions()` builds the context |
| `contact:pc` and `contact:email` are not escaped (a `&` creates an entity reference) | postcode limited to letters, digits, space, `-`; email validated |
| `eppUpdateDomainRequest` passes a null status message to `createElement()` (deprecated) | `Client::status()` sets an empty message |
| after a timeout the library reads 5 more times (6 × 30 s), and the next command would read a late answer | `Client` sets the retries to 0 and closes the connection after a transport failure |
| an answer that is not XML ends in a TypeError when other code has turned on `libxml_use_internal_errors()`; otherwise the library's error handler stays installed | `Connection::writeandread()` throws an `eppException` and restores the error handler |
| random authInfo helpers may lack a digit or symbol | `Client::randomPassword()` always includes every class (CentralNic rule) |
