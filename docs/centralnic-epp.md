# The CentralNic EPP interface

What this module relies on: the registry's behaviour as CentralNic documents it for registrars, in
our own summary. The authoritative documents (the *Registrar Operations Manual*, the GDPR and
Registry Lock notes, the EPP XSD bundle) are in the Registrar Console; they are not kept in this
repository. Points not yet confirmed on OT&E are listed in [testing.md](testing.md#4-open-questions).

## Environments

| | Production | OT&E |
|---|---|---|
| EPP | `epp.centralnic.com:700` (TLS) | `epp-ote.centralnic.com:700` (TLS) |
| Console | <https://registrar-console.centralnic.com/> | <https://ote-console.centralnic.com/> |
| Whois | `whois.centralnic.com` | `whois-ote.centralnic.com` |
| IP restriction | yes: *Settings → Access list* (single IPs or CIDR up to /16; up to 10 minutes to apply) | none |
| Accounts | registrar ID, e.g. `H12345` | created on the console's *Test* page, any number; changes take up to 3 hours |

OT&E is a copy of production with its own database, premium price data included. No OT&E
certification is needed before production. OT&E has two special TLDs: `.eclipse` (registrations
wait in `pendingCreate`; names ending in `-reject.eclipse` are rejected, the rest approved) and
`.eaptest1` (a repeating two-day Early Access period followed by one day of general availability).

**Server certificate**: the production EPP server presents a publicly trusted certificate for
`epp.centralnic.com` (Sectigo DV, the one in use in 2026 is valid until 2027-03-14). The module
verifies it against the system CA store; there is nothing to pin. CentralNic announces certificate
changes to the registrar's operations e-mail address.

## Credentials and sessions

- Login with the registrar ID and the **EPP password**, which is set on the console's *Passwords*
  page and is separate from the console login (mixed case, a digit and a symbol are required).
- A **TLS client certificate is required** for EPP: CA-issued or self-signed, uploaded in PEM on
  *Settings → SSL Certificates*. See [certificates.md](certificates.md).
- At most 100 concurrent sessions; at most 50 objects in one `<check>`; an idle session is closed
  after 300 seconds (the module sends `<hello>` after 240 s of idle time).
- A `domain:create` that fails with 2302 (object exists) is answered after at least 2 seconds, to
  slow down drop-catching.
- Around a TLD's general availability launch CentralNic limits registrars to a few sessions and
  5 creates per second per session.
- Every frame is validated against the registry's schemas; an invalid frame is refused.
- Transform commands are logged and visible in the console (*Daily EPP Log*); queries are not.

### Login services and extensions used by the module

| URI | Use |
|---|---|
| `urn:ietf:params:xml:ns:domain-1.0`, `contact-1.0`, `host-1.0` | objects (RFC 5731–5733) |
| `urn:ietf:params:xml:ns:secDNS-1.1` | DS records, DS data interface only (RFC 5910) |
| `urn:ietf:params:xml:ns:rgp-1.0` | RGP status and restore (RFC 3915) |

Deliberately not announced:

- **fee** – billable commands on premium names (and on every name during an Early Access period)
  need the fee extension with the exact registry price. Without it the registry refuses them, so the
  module can never buy a domain above the standard price. See *Premium, Early Access and claims names*.
- **launch** – sunrise, landrush and trademark-claims registrations.
- **idn** – optional; once announced at login it becomes mandatory for every IDN create.

## Domains

- Labels of 1–63 characters from A–Z, 0–9 and `-`; IDNs as A-labels (`xn--…`).
- Registration period 1–10 years; renewals up to 10 years ahead.
- 0–13 nameservers. A domain without nameservers is allowed (it may then resolve to a wildcard page).
- **Contacts depend on the suffix** (tested on OT&E on 2026-11-20, see below): most suffixes need
  a registrant (admin and tech were accepted alongside it), but some take **no contacts
  at all**.
- A domain cannot be given a contact sponsored by another registrar (a GDPR measure since 2018).
- Statuses a registrar can set: `clientHold`, `clientTransferProhibited`, `clientRenewProhibited`,
  `clientUpdateProhibited`, `clientDeleteProhibited`.
- `pendingCreate`: some TLDs review registrations out of band; the domain exists in the database
  but not in the DNS until approved, and the result arrives as a poll message.
- **authInfo is write-only**: `info` never returns it. A new one must be 16–48 characters long and
  contain upper and lower case letters, a digit and a non-alphanumeric character. The module
  generates 24 characters.
- Wrong authInfo codes on `info` and `transfer` (2202) are rate limited; too many lock the account
  out of transfers until CentralNic unlocks it.

### Renewal model

Every registrar account has one of two renewal models:

- **Auto-renew** (the default for new accounts): when a domain reaches its expiry date, the
  registry renews it for one year and bills the renewal. A domain deleted within the 45-day
  Auto-Renew Grace Period after that is credited.
- **Auto-delete**: a domain that was not explicitly renewed goes to pendingDelete at expiry and can
  be restored during the Redemption Grace Period.

The model is the *Renewal Policy* in the console's account settings. On a new account only the
auto-renew option is visible; CentralNic support can make auto-delete available, after which the
setting shows both options. This module needs **auto-delete**.

On auto-delete, a renewal must reach the registry before the expiry date; after it, the domain has
to be restored (and renewed). On auto-renew, a domain the customer does not renew is still renewed
and billed by the registry at expiry unless it is deleted within 45 days after the expiry date;
during the Auto-Renew Grace Period `domain:info` shows the new expiry date and the
`autoRenewPeriod` RGP status. The module supports only auto-delete.

### Grace and hold periods

| Period | Length |
|---|---|
| Add Grace Period: a delete is credited in full (an AGP limits policy may apply) | 5 days |
| Renew Grace Period | 5 days |
| Auto-Renew Grace Period | 45 days |
| Transfer Grace Period (only when the transfer included a renewal) | 5 days |
| Redemption Grace Period: restorable | 30 days, then 5 days Pending Delete, then purged |
| Registration and transfer hold: no transfer | 60 days after registration or transfer |

### Deletion and restore

- In the Add Grace Period a delete is credited; OT&E answers it with 1001 and puts the domain in
  the drop queue (`domain:info` then gives 2303 "is in the drop queue and will shortly be
  purged"). Otherwise the domain goes to `pendingDelete` with the `redemptionPeriod` RGP status.
- A restore (`rgp:restore op="request"`) takes effect **at once; no restore report is needed**.
  It does not move the expiry date (OT&E, 2026-12-23), so a renewal is a separate command.
  Restoring an expired domain needs a renewal of at least one year; some TLDs charge a restore fee.
- When a deleted domain is finally purged, a poll message confirms it.

### Transfers

1. The registrant gets the authInfo from the losing registrar, and the transfer lock removed.
2. The gaining registrar sends `transfer op="request"` with it; the answer is 1001 (pending).
3. The losing registrar has five days to approve or reject it; then it is approved automatically.
4. After approval the domain moves within a minute, together with its subordinate hosts.

gTLD transfers add at least one year. **Contacts do not move**: the gaining registrar creates its
own, which the module does once the transfer completes. Both sides get poll messages about the
transfer (`pending`, `clientApproved`, `serverApproved`, `clientRejected`, `serverRejected`,
`clientCancelled`).

## Contacts

### Suffixes with and without contacts

Some suffixes refuse every contact on `domain:create`, even the registrant (2004 "Contacts are
prohibited for this suffix"); their domains carry no contact data at the registry. The others
refuse a create without a registrant (2003 "The 'registrant' contact is empty or missing"). Of the
suffixes tested, these take no contacts (OT&E, 2026-11-20): `ae.org`, `br.com`, `cn.com`,
`com.de`, `de.com`, `eu.com`, `gb.net`, `hu.net`, `jpn.com`, `mex.com`, `se.net`, `uk.com`,
`uk.net`, `us.com`, `us.org`.
The others (the remaining `.com`/`.net`/`.org` SLDs such as `co.com`, `gr.com`,
`jp.net`, `ru.com`, `sa.com`, `za.com`, plus `co.nl`, `co.no`, `com.se`, `radio.am`, `radio.fm`
and the ccTLDs `fm`, `fo`, `gd`, `gl`, `vg`) need contacts. The module keeps the list in
`CENTRALNICEPP_NO_CONTACT_SUFFIXES` (`helpers.php`).

Contact objects themselves exist registry-wide; CentralNic creates them with the
`serverTransferProhibited` status.

### Fields

| Field | Limit | Required |
|---|---|---|
| name | 255 | yes, not blank |
| org | 255 | – |
| street | 1–3 lines × 255 | – |
| city | 255 | yes, not blank |
| sp (state / province) | 255 | – |
| pc (postcode) | 16 | – |
| cc (country) | 2 letters; `UK` is stored as `GB` | yes |
| voice, fax | E.164a, `+CC.NUMBER` | – |
| email | 100 (longer addresses announced) | yes |

- The **`int` postal info is mandatory and must be 7-bit ASCII**; a `loc` form may carry UTF-8, but
  a frame that contains `loc` creates only `loc`. The module sends `int` only, with accented text
  transliterated (`Kovács` → `Kovacs`).
- Contact ids are case-insensitive: `abc-1` and `ABC-1` are the same object.
- Whois / RDAP disclosure: every contact element is **hidden by default**; `contact:disclose
  flag="1"` would opt elements in. The module sends no disclose element.
- `contact:info` on another registrar's contact is refused without that contact's authInfo (or the
  authInfo of a linked domain).
- **Unused contacts are purged**: a contact that loses its last domain link gets `pendingDelete`
  and is deleted later. An empty `contact:update` (`<contact:chg/>`) cancels that. The purge can
  be turned off for an account through support.

## Hosts

- Hosts outside the CentralNic zones (out-of-bailiwick) can be created freely; IP addresses given
  for them are ignored.
- A host under a CentralNic zone (in-bailiwick) can only be created by the sponsor of its parent
  domain, and needs at least one IPv4 or IPv6 address.
- Renaming a host is restricted and changes the NS records of every domain using it.
- Subordinate hosts are deleted with their parent domain and removed from other domains' delegation.

## DNSSEC

All CentralNic zones are signed. Registrars send DS records with `secDNS:dsData`; `keyData` is
stored but not used, `maxSigLife` is ignored. Whois shows `signedDelegation` for a domain with DS
records.

## Premium, Early Access and claims names

- A premium name is any name not billed at the TLD's base price. Registering, renewing or
  transferring one requires the fee extension with the exact price.
- During an Early Access period every registration carries an extra, non-refundable fee that
  changes daily, and therefore also requires the fee extension.
- During a TLD's trademark claims period, names matching a registered mark need a claims notice
  acknowledged through the launch extension.

**Our policy: none of these are sold.** The account settings in the console are *Always treat
premium domains as unavailable* and *Always treat domains which require claims acknowledgements as
unavailable*, so `domain:check` reports them as unavailable; the module shows such names as
reserved in WHMCS. As the module announces neither the fee nor the launch extension, the registry
also refuses to create, renew or transfer them through the module.

## Registry Lock

A paid, per-domain registry service that sets `serverUpdateProhibited`, `serverTransferProhibited`,
`serverDeleteProhibited` (and `serverRenewProhibited`, which does not stop auto-renewal). Unlocking
needs a support ticket and a phone verification; the lock returns after 24 hours. Not offered by
this module; a locked domain shows these statuses and refuses changes.

## Other interfaces (not used by the module)

- **Account balance and settings** as JSON: `https://registrar-console.centralnic.com/json/balance`
  and `/json/settings`, with HTTP basic auth (registrar ID and EPP password). `settings` shows
  `billing.auto-renew-enabled`.
- **FTP** (`registrar-ftp.centralnic.com`, FTPS only): drop lists, unavailable names, premium
  prices, billable transactions, zone files.
- **Message queue** (`<poll>`): transfer notices, pendingCreate results, purge confirmations. WHMCS
  status comes from `domain:info` instead.
- **RDAP**: OT&E at `https://rdap-ote.centralnic.com/{tld}/domain/{name}`; production through the
  IANA RDAP bootstrap registry.
