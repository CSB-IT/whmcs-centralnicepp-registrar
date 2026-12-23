<?php
/**
 * WHMCS registrar module for the CentralNic registry (the gTLDs, ccTLDs and SLDs on the CentralNic
 * platform, e.g. .xyz, .online, .site, .uk.com) via EPP.
 *
 * Built on metaregistrar/php-epp-client: every fact comes from a live EPP call, and the only local state is mod_centralnicepp_contacts, the contacts the module
 * created, so later registrations of the same person can reuse them.
 *
 * Copyright (C) 2026 CSB IT Bt.
 * SPDX-License-Identifier: GPL-3.0-or-later
 * This program is free software: you can redistribute it and/or modify it under the terms of the
 * GNU General Public License as published by the Free Software Foundation, either version 3 of the
 * License, or (at your option) any later version. It is distributed WITHOUT ANY WARRANTY; see the
 * LICENSE file for details.
 */

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/helpers.php';

use CentralNicEpp\Epp\Client;
use CentralNicEpp\Epp\InfoContactResponse;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppDomain;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppException;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppHost;
use WHMCS\Application\Support\Facades\App;
use WHMCS\Carbon;
use WHMCS\Database\Capsule;
use WHMCS\Domains\DomainLookup\ResultsList;
use WHMCS\Domains\DomainLookup\SearchResult;

function centralnicepp_MetaData()
{
    return [
        'DisplayName' => 'CentralNic (EPP)',
        'APIVersion' => '1.1',
    ];
}

function centralnicepp_getConfigArray()
{
    return [
        'FriendlyName' => [
            'Type' => 'System',
            'Value' => 'CentralNic (EPP)',
        ],
        'Description' => [
            'Type' => 'System',
            'Value' => 'CentralNic registry EPP module (gTLDs, ccTLDs and SLDs on the CentralNic platform). Add this server\'s IP addresses to the access list and upload the TLS client certificate in the CentralNic Registrar Console (Settings).',
        ],
        'Username' => [
            'FriendlyName' => 'Registrar ID',
            'Type' => 'text',
            'Size' => '25',
            'Description' => 'The EPP login, e.g. H1234567. For the test environment, the OT&E account (Registrar Console → Test).',
        ],
        'Password' => [
            'FriendlyName' => 'EPP password',
            'Type' => 'password',
            'Size' => '25',
            'Description' => 'Set on the Passwords page of the Registrar Console (not the console login password).',
        ],
        'TestMode' => [
            'FriendlyName' => 'Test environment (OT&E)',
            'Type' => 'yesno',
            'Description' => 'Use epp-ote.centralnic.com instead of epp.centralnic.com',
        ],
        'ClientCert' => [
            'FriendlyName' => 'Client certificate (PEM)',
            'Type' => 'text',
            'Size' => '60',
            'Description' => 'Required by CentralNic: full path of the TLS client certificate (or certificate + key) uploaded in the Registrar Console (Settings → SSL Certificates). Keep it outside the web root.',
        ],
        'ClientKey' => [
            'FriendlyName' => 'Client certificate key',
            'Type' => 'text',
            'Size' => '60',
            'Description' => 'Full path of the private key of the client certificate. Empty if the key is in the certificate file.',
        ],
        'ClientKeyPassword' => [
            'FriendlyName' => 'Key passphrase',
            'Type' => 'password',
            'Size' => '25',
            'Description' => 'Only for an encrypted private key.',
        ],
        'ContactPrefix' => [
            'FriendlyName' => 'Contact ID prefix',
            'Type' => 'text',
            'Size' => '7',
            'Default' => 'WH',
            'Description' => 'At most 7 characters (A-Z, 0-9, _). New contacts get PREFIX-XXXXXXXX ids.',
        ],
        'TechContact' => [
            'FriendlyName' => 'Tech contact ID',
            'Type' => 'text',
            'Size' => '16',
            'Description' => 'Optional: an existing contact of yours to use as the tech contact of new and transferred domains. Empty: the admin contact.',
        ],
        'DebugLog' => [
            'FriendlyName' => 'Raw EPP log file',
            'Type' => 'text',
            'Size' => '60',
            'Description' => 'Optional, for debugging only: absolute path of a file for the raw EPP traffic, outside the WHMCS / web directory (it holds personal data; created with mode 0600). Commands are in the WHMCS module log either way, with passwords and auth codes masked.',
        ],
    ];
}

function centralnicepp_RegisterDomain($params)
{
    // WHMCS can call RegisterDomain twice for the same domain in one request; the second call returns
    // the first call's result instead of sending a second domain:create.
    static $registered = [];

    $domain = centralnicepp_domainName($params);
    if (isset($registered[$domain])) {
        return $registered[$domain];
    }

    try {
        $client = centralnicepp_epp();
        $years = (int) $params['regperiod'];

        $nameservers = centralnicepp_nameserversFromParams($params);
        $client->ensureHosts($nameservers, $domain);

        // Contacts only where the suffix takes them (CENTRALNICEPP_NO_CONTACT_SUFFIXES). If the registry
        // answers that it wants the other model, retry once with it.
        $withContacts = centralnicepp_suffixHasContacts($domain);
        $contacts = null;
        $existing = null;
        for ($attempt = 0; ; $attempt++) {
            if ($withContacts && $contacts === null) {
                $contacts = centralnicepp_contactsFromParams($params, $domain);
            }
            try {
                $client->domainCreate($domain, $years, $withContacts ? $contacts['registrant'] : '',
                    $withContacts ? ['admin' => [$contacts['admin']], 'tech' => [$contacts['tech']]] : [],
                    $nameservers, Client::randomPassword());
                break;
            } catch (eppException $e) {
                if ($attempt === 0 && centralnicepp_isContactModelError($e, $withContacts)) {
                    logActivity('centralnicepp RegisterDomain ' . $domain . ': CentralNic wants this suffix '
                        . ($withContacts ? 'without' : 'with') . ' contacts, unlike CENTRALNICEPP_NO_CONTACT_SUFFIXES in helpers.php;'
                        . ' retried accordingly. Update the list.');
                    $withContacts = !$withContacts;
                    continue;
                }
                // 2302: the domain exists. Success only if this very order created it moments ago (a
                // lost response, a retry): ours, created in the last 30 minutes, and with this order's
                // registrant contact - or, on a suffix without contacts, no contacts and no other live
                // WHMCS row of the name. Any other existing domain - even one of ours, e.g. registered
                // meanwhile by another client - must not be handed to this order.
                if (!centralnicepp_isEppError($e, Client::OBJECT_EXISTS)) {
                    throw $e;
                }
                $existing = $client->domainInfo($domain);
                $created = strtotime((string) $existing->getDomainCreateDate());
                $thisOrder = $client->isOurs($existing->getDomainClientId()) && $created !== false && time() - $created <= 1800
                    && ($withContacts
                        ? strcasecmp((string) $existing->getDomainRegistrant(), $contacts['registrant']) === 0
                        : !centralnicepp_domainHasContacts($existing) && !centralnicepp_otherLiveDomainRow($params, $domain));
                if (!$thisOrder) {
                    throw new RuntimeException($domain . ' is already registered (EPP 2302); it was not registered by this order.');
                }
                break;
            }
        }

        // On an accepted 2302 retry the earlier call may have stopped before the lock.
        centralnicepp_lockNewDomain($client, $domain, $existing, 'RegisterDomain');

        return $registered[$domain] = ['success' => true];
    } catch (\Exception $e) {
        logActivity('centralnicepp RegisterDomain ' . $domain . ': ' . $e->getMessage());
        return centralnicepp_error($e);
    }
}

function centralnicepp_TransferDomain($params)
{
    $domain = centralnicepp_domainName($params);

    try {
        $authInfo = trim((string) ($params['eppcode'] ?? $params['transfersecret'] ?? ''));
        if ($authInfo === '') {
            return ['error' => 'The EPP / auth code is required for a transfer.'];
        }

        $client = centralnicepp_epp();
        $years = max(1, (int) ($params['regperiod'] ?? 1));

        // 1001: pending until the losing registrar approves it, or five days pass; TransferSync then
        // finishes it (lock, contacts). 1000: done at once, so it is finished now.
        $requestedAt = time();
        try {
            $completed = (int) $client->domainTransfer($domain, $authInfo, $years)->getResultCode() === 1000;
        } catch (\Exception $e) {
            // The request may have been executed all the same: its answer, or that of an earlier try, was lost.
            $completed = centralnicepp_transferDoneAnyway($client, $domain, $authInfo, $params, $e, $requestedAt);
            if ($completed === null) {
                if (Client::isTransportError($e)) {
                    logActivity('centralnicepp TransferDomain ' . $domain . ': ' . $e->getMessage());
                    throw new CentralNicEppNotice('No answer from CentralNic to the transfer request of ' . $domain . '. Check it at CentralNic: if it is pending'
                        . ' transfer to us or ours already, set the domain to Pending Transfer in WHMCS and the transfer sync finishes it; a repeated'
                        . ' request may be refused for its auth code then. Otherwise request the transfer again.', 0, $e);
                }
                throw $e;
            }
            logActivity('centralnicepp TransferDomain ' . $domain . ': ' . $e->getMessage() . ' The domain is '
                . ($completed ? 'already ours' : 'pending transfer to us') . ' at CentralNic, so the transfer counts as requested.');
        }

        if ($completed) {
            try {
                $info = $client->domainInfo($domain);
            } catch (\Exception $e) {
                $info = null;
                logActivity('centralnicepp TransferDomain ' . $domain . ': transferred; lock and contacts are left to TransferSync: ' . $e->getMessage());
            }
            if ($info) {
                centralnicepp_finishTransfer($client, $domain, $info, $params, 'TransferDomain');
            }
        }

        return ['success' => true];
    } catch (\Exception $e) {
        logActivity('centralnicepp TransferDomain ' . $domain . ': ' . $e->getMessage());
        return centralnicepp_error($e);
    }
}

function centralnicepp_RenewDomain($params)
{
    $domain = centralnicepp_domainName($params);

    try {
        $client = centralnicepp_epp();
        $info = $client->domainInfo($domain);
        $years = max(1, min(10, (int) $params['regperiod']));

        // A domain in the Redemption Grace Period is restored first (no restore report needed). On
        // the auto-delete policy this is every domain renewed after its expiry date; the renewal
        // then counts from the old expiry date.
        if ($info->isInRedemption()) {
            $client->domainRestore($domain);
            $info = $client->domainInfo($domain);
        }

        // Checked after the restore, on the date it left: a restore whose renewal failed is renewed by
        // the retry, a renewal whose answer was lost is not sent (and charged) again. A date that has passed
        // is not that of a lost renewal: a domain can be restored for 30 days only, a renewal adds a year.
        $registryExpiry = centralnicepp_date($info->getDomainExpirationDate());
        $domainId = (int) ($params['domainid'] ?? 0);
        $stored = (string) Capsule::table('tbldomains')->where('id', $domainId)->value('expirydate');
        $inFuture = $registryExpiry > gmdate('Y-m-d');
        if ($inFuture && centralnicepp_alreadyRenewed($registryExpiry, $stored, $years)) {
            throw new CentralNicEppNotice('No renewal was sent: ' . $domain . ' already expires on ' . $registryExpiry . ' at CentralNic, but on '
                . substr($stored, 0, 10) . ' in WHMCS, so this ' . $years . '-year renewal was probably done earlier and its answer lost.'
                . ' Correct the expiry date in WHMCS instead of retrying (the domain sync does it if the domain is Active);'
                . ' renewing again after that adds and charges further years.');
        }
        // Said once: whoever runs it again after this wants a further renewal.
        if ($inFuture && centralnicepp_lostRenewalDone($domainId, $registryExpiry)) {
            centralnicepp_setLostRenewal($domainId, null);
            throw new CentralNicEppNotice('No renewal was sent: ' . $domain . ' expires on ' . $registryExpiry . ' at CentralNic, so its earlier'
                . ' renewal that got no answer was done (or it was renewed at the registry since). Run the renewal again only to add and be charged for further years.');
        }

        try {
            $client->domainRenew($domain, $registryExpiry, $years);
        } catch (\Exception $e) {
            if (!centralnicepp_renewedAnyway($client, $domainId, $domain, $registryExpiry, $years, $e)) {
                throw $e;
            }
            logActivity('centralnicepp RenewDomain ' . $domain . ': ' . $e->getMessage()
                . ' The expiry date at CentralNic has moved, so the renewal counts as done.');
        }
        centralnicepp_setLostRenewal($domainId, null);

        return ['success' => true];
    } catch (\Exception $e) {
        logActivity('centralnicepp RenewDomain ' . $domain . ': ' . $e->getMessage());
        return centralnicepp_error($e);
    }
}

function centralnicepp_GetNameservers($params)
{
    try {
        $nameservers = [];
        foreach (centralnicepp_epp()->domainInfo(centralnicepp_domainName($params))->getNameserverNames() as $index => $host) {
            $nameservers['ns' . ($index + 1)] = $host;
        }
        return $nameservers;
    } catch (\Exception $e) {
        return centralnicepp_error($e);
    }
}

function centralnicepp_SaveNameservers($params)
{
    $domain = centralnicepp_domainName($params);

    try {
        centralnicepp_assertClientMayManage($params);
        $client = centralnicepp_epp();
        $wanted = centralnicepp_nameserversFromParams($params);

        $current = $client->domainInfo($domain)->getNameserverNames();
        $toAdd = array_values(array_diff($wanted, $current));
        $toRemove = array_values(array_diff($current, $wanted));
        if (!$toAdd && !$toRemove) {
            return ['success' => true];
        }

        $client->ensureHosts($toAdd, $domain);

        $add = null;
        if ($toAdd) {
            $add = new eppDomain($domain);
            foreach ($toAdd as $host) {
                $add->addHost(new eppHost($host));
            }
        }
        $remove = null;
        if ($toRemove) {
            $remove = new eppDomain($domain);
            foreach ($toRemove as $host) {
                $remove->addHost(new eppHost($host));
            }
        }

        $client->domainUpdate($domain, $add, $remove);

        return ['success' => true];
    } catch (\Exception $e) {
        return centralnicepp_error($e);
    }
}

function centralnicepp_GetRegistrarLock($params)
{
    try {
        return centralnicepp_epp()->domainInfo(centralnicepp_domainName($params))->hasStatus('clientTransferProhibited') ? 'locked' : 'unlocked';
    } catch (\Exception $e) {
        return centralnicepp_error($e);
    }
}

function centralnicepp_SaveRegistrarLock($params)
{
    $domain = centralnicepp_domainName($params);

    try {
        centralnicepp_assertClientMayManage($params);
        $client = centralnicepp_epp();
        $lock = ($params['lockenabled'] ?? '') === 'locked';
        $isLocked = $client->domainInfo($domain)->hasStatus('clientTransferProhibited');

        if ($lock !== $isLocked) {
            $status = new eppDomain($domain);
            $status->addStatus(Client::status('clientTransferProhibited'));
            $client->domainUpdate($domain, $lock ? $status : null, $lock ? null : $status);
        }

        return ['success' => true];
    } catch (\Exception $e) {
        return centralnicepp_error($e);
    }
}

function centralnicepp_GetContactDetails($params)
{
    try {
        $client = centralnicepp_epp();
        $info = $client->domainInfo(centralnicepp_domainName($params));
        if (!centralnicepp_domainHasContacts($info)) {
            return ['error' => centralnicepp_lang('centralnicepp_error_nocontacts', CENTRALNICEPP_NO_CONTACTS_MESSAGE)];
        }
        $types = $info->getContactIdsByType();

        $blank = [
            'First Name' => '', 'Last Name' => '', 'Company Name' => '', 'Email Address' => '',
            'Address 1' => '', 'Address 2' => '', 'Address 3' => '', 'City' => '', 'State' => '',
            'Postcode' => '', 'Country' => '', 'Phone Number' => '',
        ];

        $cache = [];
        $result = [];
        foreach (CENTRALNICEPP_ROLES as $role => $type) {
            $id = $type === 'registrant' ? trim((string) $info->getDomainRegistrant()) : ($types[$type][0] ?? '');
            if ($id === '') {
                // No billing contact: no Billing section. A missing required role: an empty form to fill.
                if ($type !== 'billing') {
                    $result[$role] = $blank;
                }
                continue;
            }
            $key = strtoupper($id);
            if (!array_key_exists($key, $cache)) {
                try {
                    $contact = $client->contactInfo($id);
                    $cache[$key] = $client->isOurs($contact->getContactClientId()) ? $contact : null;
                } catch (eppException $e) {
                    // A contact of another registrar (after a transfer) cannot be read without its auth code.
                    $cache[$key] = null;
                }
            }
            $contact = $cache[$key];
            if (!$contact) {
                // Shown empty: saving the form replaces the other registrar's contact with ours.
                $result[$role] = $blank;
                continue;
            }

            [$firstName, $lastName] = array_pad(preg_split('/\s+/u', $contact->getDecodedName(), 2), 2, '');
            $streets = $contact->getDecodedStreets();

            $result[$role] = [
                'First Name' => $firstName,
                'Last Name' => $lastName,
                'Company Name' => $contact->getDecodedCompanyname(),
                'Email Address' => (string) $contact->getContactEmail(),
                'Address 1' => $streets[0] ?? '',
                'Address 2' => $streets[1] ?? '',
                'Address 3' => $streets[2] ?? '',
                'City' => InfoContactResponse::decode($contact->getContactCity()),
                'State' => InfoContactResponse::decode($contact->getContactProvince()),
                'Postcode' => (string) $contact->getContactZipcode(),
                'Country' => (string) $contact->getContactCountrycode(),
                'Phone Number' => (string) $contact->getContactVoice(),
            ];
        }

        return $result;
    } catch (\Exception $e) {
        return centralnicepp_error($e);
    }
}

/**
 * Saves the contact details per role. Only the address, phone and email of a contact are ever changed
 * in place, and only when it is this WHMCS client's alone and every role it holds is saved with the same
 * new data. Any other role (another name or organisation, a contact shared with a role that gets other
 * data, of unknown or another client's ownership, or another registrar's) gets a contact of this client
 * with its data (reused or new) instead, on this domain only: a contact is usually on more domains, and
 * none of the others may get another registrant. The configured registrar tech contact is never changed
 * from here.
 */
function centralnicepp_SaveContactDetails($params)
{
    $domain = centralnicepp_domainName($params);

    try {
        centralnicepp_assertClientMayManage($params);
        $client = centralnicepp_epp();
        $info = $client->domainInfo($domain);
        if (!centralnicepp_domainHasContacts($info)) {
            return ['error' => centralnicepp_lang('centralnicepp_error_nocontacts', CENTRALNICEPP_NO_CONTACTS_MESSAGE)];
        }
        $details = $params['contactdetails'] ?? [];
        $userid = (int) ($params['userid'] ?? 0);
        $techContact = strtoupper(trim((string) (centralnicepp_settings()['TechContact'] ?? '')));
        $types = $info->getContactIdsByType();

        // contact id => the roles it holds
        $holders = [];
        foreach (CENTRALNICEPP_ROLES as $role => $type) {
            $ids = $type === 'registrant' ? [trim((string) $info->getDomainRegistrant())] : ($types[$type] ?? []);
            foreach (array_filter($ids) as $id) {
                $holders[strtoupper($id)]['id'] = $id;
                $holders[strtoupper($id)]['roles'][] = $role;
            }
        }

        $data = [];
        foreach (CENTRALNICEPP_ROLES as $role => $type) {
            if (!empty($details[$role]) && is_array($details[$role])) {
                $data[$role] = centralnicepp_contactDataFromDetails($details[$role]);
                centralnicepp_validateContactData($data[$role], strtolower($role));
            }
        }

        $updates = [];  // contact id => new data, in place
        $replace = [];  // roles that need another contact
        $assigned = []; // roles already handled

        foreach ($holders as $key => $holder) {
            $roles = array_values(array_intersect($holder['roles'], array_keys($data)));
            if (!$roles) {
                continue;
            }
            if ($techContact !== '' && strtoupper($holder['id']) === $techContact) {
                $assigned = array_merge($assigned, $roles);
                continue;
            }

            try {
                $contact = $client->contactInfo($holder['id']);
                if (!$client->isOurs($contact->getContactClientId())) {
                    $contact = null;
                }
            } catch (eppException $e) {
                if (!centralnicepp_isEppError($e, Client::AUTHORIZATION_ERROR) && !centralnicepp_isEppError($e, Client::OBJECT_DOES_NOT_EXIST)) {
                    throw $e;
                }
                $contact = null;
            }

            $distinct = array_unique(array_map(function ($role) use ($data) {
                return json_encode($data[$role]);
            }, $roles));

            // Update in place: ours, this WHMCS client's alone, the same person and organisation, every role
            // it holds is being saved, all with the same data.
            if ($contact && count($distinct) === 1 && count($roles) === count($holder['roles'])
                && centralnicepp_contactIsPerson($contact, $data[$roles[0]]) && centralnicepp_contactEditableBy($holder['id'], $userid)) {
                if (!centralnicepp_contactMatches($contact, $data[$roles[0]])) {
                    // contact:update sends the whole postal info: name and organisation as the registry has them.
                    $updates[$key] = ['name' => $contact->getDecodedName(), 'org' => $contact->getDecodedCompanyname()] + $data[$roles[0]];
                }
                $assigned = array_merge($assigned, $roles);
                continue;
            }

            foreach ($roles as $role) {
                $assigned[] = $role;
                if (!$contact || !centralnicepp_contactMatches($contact, $data[$role])) {
                    $replace[] = $role;
                }
            }
        }

        // Roles with no contact yet (e.g. no billing contact) are left alone; a missing admin or tech
        // contact is added.
        foreach (array_keys($data) as $role) {
            if (!in_array($role, $assigned, true) && in_array(CENTRALNICEPP_ROLES[$role], ['registrant', 'admin', 'tech'], true)) {
                $replace[] = $role;
            }
        }

        // Everything is checked and planned: now the changes. Contacts about to be updated are not reused.
        $changing = array_map('strval', array_keys($updates));
        $wanted = [];
        foreach ($replace as $role) {
            $wanted[CENTRALNICEPP_ROLES[$role]] = centralnicepp_contactFor($data[$role], strtolower($role), $domain, $userid, $changing);
        }
        if ($wanted) {
            centralnicepp_setDomainContacts($domain, $info, $wanted);
        }
        foreach ($updates as $key => $new) {
            $id = $holders[$key]['id'];
            $client->contactUpdate($id, $new);
            centralnicepp_storeContact($id, $new, null, $userid);
        }

        return ['success' => true];
    } catch (\Exception $e) {
        logModuleCall('centralnicepp', 'SaveContactDetails', $params['contactdetails'] ?? [], $e->getMessage());
        return centralnicepp_error($e);
    }
}

function centralnicepp_GetEPPCode($params)
{
    $domain = centralnicepp_domainName($params);

    try {
        centralnicepp_assertClientMayManage($params);
        // CentralNic never returns the auth code (it is write-only), so a new one is set each time.
        $authInfo = Client::randomPassword();
        $change = new eppDomain($domain);
        $change->setAuthorisationCode($authInfo);
        centralnicepp_epp()->domainUpdate($domain, null, null, $change);

        return ['eppcode' => $authInfo];
    } catch (\Exception $e) {
        return centralnicepp_error($e);
    }
}

function centralnicepp_RegisterNameserver($params)
{
    try {
        centralnicepp_assertClientMayManage($params);
        centralnicepp_epp()->hostCreate(centralnicepp_childNameserver($params), [trim((string) $params['ipaddress'])]);
        return ['success' => true];
    } catch (\Exception $e) {
        return centralnicepp_error($e);
    }
}

function centralnicepp_ModifyNameserver($params)
{
    try {
        centralnicepp_assertClientMayManage($params);
        $current = trim((string) $params['currentipaddress']);
        $new = trim((string) $params['newipaddress']);
        centralnicepp_epp()->hostUpdate(
            centralnicepp_childNameserver($params),
            $new !== '' ? [$new] : [],
            $current !== '' ? [$current] : []
        );
        return ['success' => true];
    } catch (\Exception $e) {
        return centralnicepp_error($e);
    }
}

function centralnicepp_DeleteNameserver($params)
{
    try {
        centralnicepp_assertClientMayManage($params);
        centralnicepp_epp()->hostDelete(centralnicepp_childNameserver($params));
        return ['success' => true];
    } catch (\Exception $e) {
        return centralnicepp_error($e);
    }
}

function centralnicepp_RequestDelete($params)
{
    try {
        // Within the Add Grace Period the domain is deleted at once (and credited); otherwise it goes
        // to pendingDelete / redemptionPeriod and can be restored for 30 days.
        centralnicepp_epp()->domainDelete(centralnicepp_domainName($params));
        return ['success' => true];
    } catch (\Exception $e) {
        return centralnicepp_error($e);
    }
}

function centralnicepp_Sync($params)
{
    $domain = centralnicepp_domainName($params);

    try {
        $client = centralnicepp_epp();
        $info = $client->domainInfo($domain);

        if (!$client->isOurs($info->getDomainClientId())) {
            $registrar = trim((string) $info->getDomainClientId());
            if (centralnicepp_isOurOtherId($client, $registrar, trim((string) $info->getDomainRegistrant()))) {
                return ['error' => 'CentralNic names ' . $registrar . ' as the registrar of ' . $domain . ' and of our own contact on it, but the module logs in as '
                    . $client->getRegistrarId() . ': check the EPP username. The domain was not marked as transferred away.'];
            }
            return ['transferredAway' => true];
        }

        $userid = centralnicepp_domainUserId($params);
        if ($userid > 0 && !centralnicepp_domainHeldElsewhere($params, $domain)) {
            centralnicepp_noteSharedContacts($info, $userid);
        }

        $expiry = centralnicepp_date($info->getDomainExpirationDate());

        if ($info->hasStatus('pendingDelete') || $info->isInRedemption()) {
            return ['expired' => true, 'expirydate' => $expiry];
        }

        return ['active' => true, 'expirydate' => $expiry];
    } catch (\Exception $e) {
        if (centralnicepp_isEppError($e, Client::AUTHORIZATION_ERROR)) {
            // Not proof of a transfer (a session or account problem gives it too): only a domain:info
            // that names another registrar marks the domain as transferred away.
            return ['error' => 'CentralNic refused domain:info for ' . $domain . ' (2201): check whether it was transferred away.'];
        }
        if (centralnicepp_isEppError($e, Client::OBJECT_DOES_NOT_EXIST)) {
            return ['error' => $domain . ' does not exist at CentralNic.'];
        }
        return centralnicepp_error($e);
    }
}

function centralnicepp_TransferSync($params)
{
    $domain = centralnicepp_domainName($params);

    try {
        $client = centralnicepp_epp();

        try {
            $info = $client->domainInfo($domain);
        } catch (eppException $e) {
            if (!centralnicepp_isEppError($e, Client::AUTHORIZATION_ERROR)) {
                throw $e;
            }
            $info = null;
        }

        if ($info && $client->isOurs($info->getDomainClientId())) {
            // Ours, but not through this order: its contacts and WHMCS row belong to someone else.
            if (centralnicepp_domainHeldElsewhere($params, $domain)) {
                return ['error' => $domain . ' is ours at CentralNic, but another WHMCS domain or client holds it: the transfer was not'
                    . ' completed and nothing was changed. Close the other domain in WHMCS if it is out of date.'];
            }
            centralnicepp_finishTransfer($client, $domain, $info, $params, 'TransferSync');
            return [
                'completed' => true,
                'expirydate' => centralnicepp_date($info->getDomainExpirationDate()),
            ];
        }

        // Not ours yet: the transfer query tells pending from rejected or cancelled.
        try {
            $status = (string) $client->domainTransferQuery($domain)->getTransferStatus();
        } catch (eppException $e) {
            $status = '';
        }
        $reasons = [
            'clientRejected' => 'The losing registrar rejected the transfer.',
            'serverRejected' => 'CentralNic rejected the transfer.',
            'clientCancelled' => 'The transfer request was cancelled.',
            'serverCancelled' => 'CentralNic cancelled the transfer.',
        ];
        if (isset($reasons[$status])) {
            return ['failed' => true, 'reason' => $reasons[$status]];
        }

        return [];
    } catch (\Exception $e) {
        return centralnicepp_error($e);
    }
}

function centralnicepp_GetDomainInformation($params)
{
    $domain = centralnicepp_domainName($params);

    try {
        $info = centralnicepp_epp()->domainInfo($domain);

        $nameservers = [];
        foreach ($info->getNameserverNames() as $index => $host) {
            $nameservers['ns' . ($index + 1)] = $host;
        }

        return (new \WHMCS\Domain\Registrar\Domain())
            ->setDomain($domain)
            ->setNameservers($nameservers)
            ->setExpiryDate(Carbon::createFromFormat('Y-m-d', centralnicepp_date($info->getDomainExpirationDate())))
            ->setTransferLock($info->hasStatus('clientTransferProhibited'))
            ->setRestorable($info->isInRedemption())
            ->setIsIrtpEnabled(false);
    } catch (\Exception $e) {
        return centralnicepp_error($e);
    }
}

function centralnicepp_CheckAvailability($params)
{
    $results = new ResultsList();

    try {
        $sld = strtolower(trim((string) ($params['punyCodeSearchTerm'] ?? '') ?: (string) $params['searchTerm']));
        $tlds = [];
        foreach ((array) ($params['tldsToInclude'] ?? []) as $tld) {
            $tld = strtolower(trim(ltrim((string) $tld, '.')));
            if ($tld !== '' && !in_array($tld, $tlds, true)) {
                $tlds[] = $tld;
            }
        }
        if ($sld === '' || !$tlds) {
            return $results;
        }

        $client = centralnicepp_epp();
        $names = [];
        foreach ($tlds as $tld) {
            $names[$tld] = centralnicepp_asciiDomain($sld . '.' . $tld);
        }
        $checked = $client->domainCheck(array_values($names));

        foreach ($tlds as $tld) {
            $name = $names[$tld];
            $result = new SearchResult($sld, '.' . $tld);
            $check = $checked[$name] ?? null;
            if ($check === null) {
                $result->setStatus(SearchResult::STATUS_UNKNOWN);
            } elseif ($check['available']) {
                $result->setStatus(SearchResult::STATUS_NOT_REGISTERED);
            } elseif (preg_match('/reserved|blocked|banned|restricted|prohibited|not available|unavailable|premium|claims|policy/i', (string) $check['reason'])) {
                // Premium and claims names are refused as unavailable too (Registrar Console account
                // settings: "Always treat premium domains / domains which require claims
                // acknowledgements as unavailable"); WHMCS shows them as not orderable.
                $result->setStatus(SearchResult::STATUS_RESERVED);
            } else {
                $result->setStatus(SearchResult::STATUS_REGISTERED);
            }
            $results->append($result);
        }

        return $results;
    } catch (\Exception $e) {
        return centralnicepp_error($e);
    }
}

function centralnicepp_ClientAreaCustomButtonArray()
{
    return [
        centralnicepp_lang('centralnicepp_dnssec_title', 'DNSSEC') => 'dnssec',
    ];
}

/**
 * Client area DNSSEC page: lists the DS records and adds / removes them. CentralNic uses the DS data
 * interface only (Operations Manual 10.12.2): a domain with DS records is signed.
 */
function centralnicepp_dnssec($params)
{
    checkContactPermission('managedomains');

    $domain = centralnicepp_domainName($params);
    $moduleUrl = 'clientarea.php?action=domaindetails&id=' . $params['domainid'] . '&modop=custom&a=dnssec';

    $vars = [
        'success' => !empty($_REQUEST['success']),
        'ds' => [],
        'domainid' => (int) $params['domainid'],
        // A JavaScript string literal, safe inside <script> whatever the translation contains.
        'confirmDeleteJs' => json_encode(
            centralnicepp_lang('centralnicepp_dnssec_confirmdelete', 'Are you sure you want to delete this DS record?'),
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
        ),
    ];

    try {
        centralnicepp_assertClientMayManage($params);
        $client = centralnicepp_epp();
        $records = $client->domainInfo($domain)->getDsRecords();

        $task = filter_input(INPUT_POST, 'task');
        if ($task !== null && $task !== false) {
            check_token();
        }

        switch ($task) {
            case 'add':
                $record = centralnicepp_validateDs(
                    filter_input(INPUT_POST, 'keytag'),
                    filter_input(INPUT_POST, 'algorithm'),
                    filter_input(INPUT_POST, 'digest_type'),
                    filter_input(INPUT_POST, 'digest')
                );
                $client->domainUpdateDs($domain, [$record], []);
                App::fqRedirect($moduleUrl . '&success=1');
                break;
            case 'rem':
                // Identified by its values, not by its position: the list may have changed since the page was shown.
                $wanted = centralnicepp_validateDs(
                    filter_input(INPUT_POST, 'keytag'),
                    filter_input(INPUT_POST, 'algorithm'),
                    filter_input(INPUT_POST, 'digest_type'),
                    filter_input(INPUT_POST, 'digest')
                );
                $match = null;
                foreach ($records as $record) {
                    if ($record['keyTag'] === $wanted['keyTag'] && $record['alg'] === $wanted['alg']
                        && $record['digestType'] === $wanted['digestType'] && strtoupper($record['digest']) === $wanted['digest']) {
                        $match = $record;
                        break;
                    }
                }
                if ($match === null) {
                    throw new InvalidArgumentException(centralnicepp_lang('centralnicepp_dnssec_err_notfound', 'The DS record was not found.'));
                }
                $client->domainUpdateDs($domain, [], [$match]);
                App::fqRedirect($moduleUrl . '&success=1');
                break;
        }

        $vars['ds'] = $records;
    } catch (\Exception $e) {
        $vars['error'] = centralnicepp_error($e, 'dnssec ' . $domain)['error'];
    }

    return [
        'templatefile' => 'dnssec',
        'breadcrumb' => [$moduleUrl => centralnicepp_lang('centralnicepp_dnssec_title', 'DNSSEC')],
        'requirelogin' => true,
        'vars' => $vars,
    ];
}
