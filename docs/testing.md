# Testing

## 1. Offline tests (no network, no WHMCS)

```bash
php tests/parse-test.php
php tests/module-test.php
php tests/lang-test.php
php tests/xml-validate.php /path/to/epp-schemas
```

- `parse-test.php` parses CentralNic-style response frames (domain:info with RGP and secDNS,
  contact:info with `loc` and `int` forms and a `pendingDelete` status) and tests the helpers
  (transliteration, phone, IDN, contact data, authInfo rules, contact ids), the TLS context options
  (verification on, TLS 1.2+, client certificate, `ssl://` hosts only), authInfo masking for the
  module log, the postcode / email restrictions, and the date comparison that recognises an already
  executed renewal.
- `module-test.php` runs the WHMCS functions against a fake EPP client and WHMCS stand-ins
  (`tests/whmcs-stubs.php`): contact saving (only address, phone and email in place, and only for the
  client's own contact; another name or organisation gets another contact on this domain only; a contact
  of another or unknown client, or on a domain moved to another client, is never edited; shared contact split, takeover of foreign
  contacts, registrar tech contact kept), registration (double-call guard, contacts reused per
  client only, "object exists" accepted only for this order's fresh domain), renew,
  restore + renew from the old expiry date, a renewal whose answer was lost (not sent twice), the session
  (one `<hello>` when idle, new connection after a transport failure), the management check, registrar lock after registration and transfer (a failed
  lock only logged), TransferDomain / TransferSync takeover (also with domain-only params read from
  WHMCS; lost answers and retries; domains held by another client), Sync (auto-deleted domain →
  expired; 2201 is an error, not a transfer), CheckAvailability (premium, claims and reserved
  names → reserved), and suffixes without contacts (registration without contacts, retry with the
  other model when the list is stale, 2302 check, contact pages, transfer takeover skipped).
- `lang-test.php` checks that every language file has the same keys and placeholders, and that the keys
  used in `dnssec.tpl` and in the PHP code exist.
- `xml-validate.php` builds every EPP command the module sends (login, contact create/update,
  domain check/create/renew/transfer/transfer query/restore/update/delete, DS update, host
  create/update, info) and validates it against CentralNic's XSD bundle. The bundle is downloaded
  from the Registrar Console and is not kept in this repository: pass its folder (the one with
  `epp.xsd`) as the argument or in `CENTRALNIC_XSD_DIR`; without it the test prints `SKIP`.

The TLS verification was also checked against a local self-signed server (2026-11-15): the
module's context refuses it, Metaregistrar's `enableCertification(..., false)` context accepts it,
and the module's context accepts it once the test certificate is trusted.

Results: all three passed on 2026-11-15 (PHP 8.5, metaregistrar 1.0.16; the schema validation with
the bundle downloaded that day, before the fee extension was removed from the module).

## 2. OT&E smoke test (no WHMCS)

Needs an OT&E account (Registrar Console → *Test*; up to 3 hours until it works) and a client
certificate uploaded in the OT&E console ([certificates.md](certificates.md)). Our OT&E account is
accredited for the SLDs and ccTLDs we sell, not for gTLDs such as `.xyz` (`domain:check` answers
"not accredited"; many new gTLDs do not exist on OT&E at all).

```bash
CENTRALNIC_OTE_USER=... CENTRALNIC_OTE_PASS='...' CENTRALNIC_OTE_CERT=/etc/whmcs/centralnic/centralnic-ote-client.crt CENTRALNIC_OTE_KEY=/etc/whmcs/centralnic/centralnic-ote-client.key php bin/ote-smoke.php
```

Optional variables: `CENTRALNIC_OTE_TLD` (default `fm`, a suffix with contacts; `uk.com` runs the
test on a suffix without contacts and skips the contact change steps), `CENTRALNIC_OTE_LOG` (raw EPP log file),
`CENTRALNIC_OTE_KEYPASS`, `CENTRALNIC_OTE_HOST`, and a second account for the transfer test:
`CENTRALNIC_OTE_USER2`, `CENTRALNIC_OTE_PASS2`, `CENTRALNIC_OTE_CERT2`, `CENTRALNIC_OTE_KEY2`,
`CENTRALNIC_OTE_KEYPASS2`. Put the password in single quotes so the shell does not interpret `$`,
`!` or backticks.

Steps, in order (a failed required step stops the run):

1. login + hello
2. contacts: create with accented input (sent transliterated), company with `&`, info, update clearing org
3. `domain:check`, out-of-zone host
4. domain create and info (secDNS and RGP getters together)
5. glue host with IPv4 + IPv6, added as NS; host IP change
6. DS add and remove
7. lock on/off, authInfo change, registrant + admin change in one update, the unlinked contact's status
8. renew; extra domain create + delete within the Add Grace Period
9. transfer to the second account: request, query, approve by the first account, new clID
10. probes: `domain:info` of a domain of another registrar, transfer query of our own domain

Exit code 0 means every step passed. The run leaves fictitious test objects in OT&E.

Results on 2026-11-20 (our OT&E account): all steps passed on `fm` (with contacts) and
on `uk.com` (without contacts); the transfer test was skipped (no second account). Findings:

- Contacts depend on the suffix: 15 of the 31 suffixes we sell refuse every contact, the others
  need a registrant ([centralnic-epp.md](centralnic-epp.md#suffixes-with-and-without-contacts)).
- New contacts get `serverTransferProhibited`; a contact removed from its domain showed no
  `pendingDelete` right after.
- A delete in the Add Grace Period answers 1001; the domain is then "in the drop queue".
- `domain:check` reasons are cut to 32 characters (e.g. "Suffix for 'whmcs-probe-x.bar' d").
- `nic.<suffix>` does not exist on OT&E, so the probe of a domain of another registrar told nothing.
- `transfer op=query` of our own domain without a pending transfer: 2301 "There are no transfer
  requests for this domain name".

Results on 2026-12-23, a new `uk.com` domain of our own: `domain:info` and `transfer op=request` with a
wrong auth code both answer 2202; with the right one `domain:info` answers 1000 and the transfer request
2304 "You are already the sponsor for this domain".

Same day, a delete outside the Add Grace Period (`fm` and `uk.com`): `serverHold`, `pendingDelete` and rgp
`redemptionPeriod`; a restore brings back `ok` at once with the **same expiry date**, and `domain:renew`
right after it is accepted.

## 3. WHMCS on OT&E

In a development WHMCS with the module in *Test environment* mode:

- [ ] register a domain for an individual and for a company (accented names → ASCII in the registry)
- [ ] a second registration with the same registrant reuses the contact (no new id in the module log)
- [ ] change nameservers; register, modify, delete a child nameserver
- [ ] change contact details: another address in every role → `contact:update`; another name → new contact on
      this domain only; only the registrant different
- [ ] registrar lock on/off, *Get EPP Code*; a new registration and a completed transfer are locked
- [ ] renew; renew a domain in redemption
- [ ] transfer in from a second OT&E account; contacts replaced after TransferSync
- [ ] a premium name (OT&E has the production premium data) shows as unavailable in the order form
- [ ] client area DNSSEC page: add and remove a DS record
- [ ] domain sync and transfer sync cron; transfer order of a client with a `&` in the company name, and one with
      another contact as the registrant: the new registrant contact has the right data
- [ ] cut the connection during a renewal, run the domain sync, retry it in the module queue: not charged again
- [ ] the OT&E account's renewal policy is *auto-delete*, like production
- [ ] a domain left unpaid after expiry goes to `pendingDelete` / redemption; Sync marks it expired;
      a WHMCS renewal afterwards restores and renews it (new expiry = old expiry + the ordered years)
- [ ] `bin/sync-contacts.php --dry-run`, then a real run, `--prune`

Every EPP command is in *Utilities → Logs → Module Log*.

## 4. Open questions

Settle them with the OT&E run or CentralNic support:

| Question | Current behaviour | How to check |
|---|---|---|
| Is the `CLIENTAREA` constant defined on client area module calls (management check, generic errors)? | the management check runs unless `ADMINAREA` or the command line is recognised; the generic errors only when `CLIENTAREA` is defined | change nameservers as a client on a non-Active domain row |
| Does the WHMCS Smarty accept `nofilter` in `dnssec.tpl`? | expected (Smarty 3.1) | open the DNSSEC page |
| Exactly when does an unrenewed domain go to pendingDelete on auto-delete (at the expiry time, or at a daily run)? | a renewal before the expiry date is assumed to be in time; after that RenewDomain restores | let an OT&E domain expire |
| Exact `domain:check` reasons for reserved, blocked, premium and claims names (CentralNic cuts reasons to 32 characters) | matched by keywords → *reserved*; any other unavailable reason → *registered* (also unavailable) | check such names on OT&E |
| Does `domain:info` of a non-sponsored domain return the clID (Sync), or 2201? | another registrar's clID → *transferred away*; 2201 → error | `domain:info` of a domain of a second OT&E account |
| Does `transfer op=query` work for the gaining registrar without authInfo? | if not, TransferSync waits until the domain is ours | step 9 of the smoke test |
| Does the auth code stay valid after a transfer to us? | not assumed: after a lost answer a domain that is ours counts by its transfer date; a later retry is refused (2202) if the code was changed | the probe after step 9 of the smoke test |
| How soon are unlinked contacts purged? | contacts on `pendingDelete` are never reused | status probe in step 7 (no `pendingDelete` right after the unlink) |
| Do existing domains on a suffix without contacts (registered before, or transferred in) still carry contacts? | contacts shown and saved as usual if the domain has a registrant; the registry may refuse the save | `domain:info` of such a domain in production |
