#!/usr/bin/env php
<?php

// This file sits inside the web root; never let it run from a browser.
if (PHP_SAPI !== 'cli') {
    header('Location: /');
    exit;
}

$options = getopt('', ['dry-run', 'prune', 'domain:', 'help']);

if (isset($options['help'])) {
    echo "Usage: php " . basename(__FILE__) . " [--dry-run] [--prune] [--domain=example.xyz]\n"
        . "Copies the contacts of the domains of the centralnicepp registrar module from CentralNic into\n"
        . "mod_centralnicepp_contacts, so new registrations of the same person reuse them instead of creating\n"
        . "new contacts. EPP cannot list contacts, so the script reads the registrant, admin, tech and\n"
        . "billing contacts of the Active, Pending Transfer, Grace and Redemption domains in WHMCS.\n"
        . "Each contact is stored with the WHMCS client of its domains; a contact found on the domains of\n"
        . "more than one client is stored as shared (userid 0): never reused, never edited in place.\n"
        . "  --dry-run      only print what would be written\n"
        . "  --prune        also delete the rows of contacts that no longer exist at CentralNic (2303)\n"
        . "                 or are on pendingDelete (unlinked contacts are purged by the registry)\n"
        . "  --domain=NAME  only this domain (no --prune)\n"
        . "Exit codes: 0 done, 1 some domains or contacts could not be read, 2 could not run.\n";
    exit(0);
}

require __DIR__ . '/../../../../init.php';

use CentralNicEpp\Epp\Client;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppException;
use WHMCS\Database\Capsule;

$registrar = new \WHMCS\Module\Registrar();
$registrar->load('centralnicepp');

if (!function_exists('centralnicepp_epp')) {
    fwrite(STDERR, "The centralnicepp registrar module could not be loaded.\n");
    exit(2);
}

$dryRun = isset($options['dry-run']);
$prune = isset($options['prune']) && !isset($options['domain']);
$onlyDomain = isset($options['domain']) ? centralnicepp_asciiDomain($options['domain']) : null;

$oneLine = function ($text) {
    return trim(preg_replace('/\s+/', ' ', (string) $text));
};

// An EPP error answer is 2000+; anything else is a transport failure every further command would hit too.
$abortOnTransportError = function (\Throwable $e) use ($oneLine) {
    if (!$e instanceof eppException || (int) $e->getCode() < 2000) {
        fwrite(STDERR, "Aborting, CentralNic EPP is not reachable: " . $oneLine($e->getMessage()) . "\n");
        exit(2);
    }
};

try {
    $client = centralnicepp_epp();
    if (!$dryRun) {
        centralnicepp_ensureContactsTable();
    }
} catch (\Throwable $e) {
    fwrite(STDERR, "Could not start: " . $oneLine($e->getMessage()) . "\n");
    exit(2);
}

$techContact = strtoupper(trim((string) (centralnicepp_settings()['TechContact'] ?? '')));

$query = Capsule::table('tbldomains')
    ->where('registrar', 'centralnicepp')
    ->whereIn('status', ['Active', 'Pending Transfer', 'Grace', 'Redemption'])
    ->orderBy('domain');
if ($onlyDomain !== null) {
    $query->where('domain', $onlyDomain);
}
$domains = $query->get(['id', 'userid', 'domain']);

echo "Reading the contacts of " . count($domains) . " domains from CentralNic" . ($dryRun ? ' (dry run)' : '') . "...\n";

$counts = ['stored' => 0, 'unchanged' => 0, 'foreign' => 0, 'shared' => 0, 'pruned' => 0, 'error' => 0];
$seen = [];      // EPPid => true (ours, linked) | false (not ours / unreadable)
$found = [];     // EPPid => ['data' => ..., 'domain' => ..., 'userid' => WHMCS client, 0 when several]

foreach ($domains as $row) {
    $domain = centralnicepp_asciiDomain($row->domain);

    try {
        $info = $client->domainInfo($domain);
    } catch (\Throwable $e) {
        $abortOnTransportError($e);
        $counts['error']++;
        echo "ERROR    $domain  " . $oneLine($e->getMessage()) . "\n";
        continue;
    }

    if (!$client->isOurs($info->getDomainClientId())) {
        echo "SKIP     $domain  sponsored by " . $info->getDomainClientId() . ", not by us\n";
        continue;
    }

    $ids = [strtoupper((string) $info->getDomainRegistrant())];
    foreach ($info->getContactIdsByType() as $typeIds) {
        foreach ($typeIds as $id) {
            $ids[] = strtoupper($id);
        }
    }
    $ids = array_values(array_unique(array_filter($ids)));

    foreach ($ids as $id) {
        if ($id === $techContact) {
            continue;
        }
        if (array_key_exists($id, $seen)) {
            if ($seen[$id] && $found[$id]['userid'] !== (int) $row->userid) {
                $found[$id]['userid'] = 0;
            }
            continue;
        }

        try {
            $contact = $client->contactInfo($id);
        } catch (\Throwable $e) {
            $abortOnTransportError($e);
            $seen[$id] = false;
            if (centralnicepp_isEppError($e, Client::AUTHORIZATION_ERROR)) {
                $counts['foreign']++;
                echo "FOREIGN  $id ($domain)  another registrar's contact (save the domain's contact details in WHMCS to replace it)\n";
            } else {
                $counts['error']++;
                echo "ERROR    $id ($domain)  " . $oneLine($e->getMessage()) . "\n";
            }
            continue;
        }

        if (!$client->isOurs($contact->getContactClientId())) {
            $seen[$id] = false;
            $counts['foreign']++;
            echo "FOREIGN  $id ($domain)  sponsored by " . $contact->getContactClientId() . "\n";
            continue;
        }
        $seen[$id] = true;
        $found[$id] = [
            'data' => ['name' => $contact->getDecodedName(), 'email' => (string) $contact->getContactEmail()],
            'domain' => $domain,
            'userid' => (int) $row->userid,
        ];
    }
}

foreach ($found as $id => $entry) {
    $data = $entry['data'];
    $existing = Capsule::schema()->hasTable('mod_centralnicepp_contacts')
        ? Capsule::table('mod_centralnicepp_contacts')->where('EPPid', $id)->first()
        : null;
    $userid = $entry['userid'];
    if ($existing && isset($existing->userid) && (int) $existing->userid > 0 && (int) $existing->userid !== $userid) {
        $userid = 0;   // the table knows it for another client: shared
    }
    if ($userid === 0) {
        $counts['shared']++;
        echo "SHARED   $id  {$data['name']} <{$data['email']}>  used by more than one WHMCS client: never reused or edited in place\n";
    }
    if ($existing && $existing->email === $data['email'] && $existing->name === mb_substr($data['name'], 0, 255)
        && isset($existing->userid) && (int) $existing->userid === $userid) {
        $counts['unchanged']++;
        continue;
    }

    $counts['stored']++;
    printf("%s  %s  %s <%s>  client %s\n", $existing ? 'UPDATE  ' : 'ADD     ', $id, $data['name'], $data['email'], $userid ?: 'shared');
    if (!$dryRun) {
        centralnicepp_storeContact($id, $data, $entry['domain'], $userid);
    }
}

if ($prune && Capsule::schema()->hasTable('mod_centralnicepp_contacts')) {
    $rows = Capsule::table('mod_centralnicepp_contacts')->orderBy('EPPid')->get(['EPPid', 'name', 'email']);
    foreach ($rows as $row) {
        $id = strtoupper($row->EPPid);
        if (!empty($seen[$id])) {
            continue;
        }
        $why = null;
        try {
            if ($client->contactInfo($row->EPPid)->hasStatus('pendingDelete')) {
                $why = 'on pendingDelete at CentralNic (unlinked, will be purged)';
            }
        } catch (\Throwable $e) {
            $abortOnTransportError($e);
            if (centralnicepp_isEppError($e, Client::OBJECT_DOES_NOT_EXIST)) {
                $why = 'no longer exists at CentralNic';
            } else {
                $counts['error']++;
                echo "ERROR    {$row->EPPid}  " . $oneLine($e->getMessage()) . "\n";
                continue;
            }
        }
        if ($why === null) {
            continue;
        }
        $counts['pruned']++;
        echo "PRUNE    {$row->EPPid}  {$row->name} <{$row->email}>  $why\n";
        if (!$dryRun) {
            Capsule::table('mod_centralnicepp_contacts')->where('EPPid', $row->EPPid)->delete();
            logActivity("centralnicepp: removed contact {$row->EPPid} ({$row->email}) from mod_centralnicepp_contacts, $why");
        }
    }
}

printf(
    "Done: %d contacts %s, %d unchanged, %d shared between clients, %d of other registrars%s, %d errors.%s\n",
    $counts['stored'],
    $dryRun ? 'to add or update' : 'added or updated',
    $counts['unchanged'],
    $counts['shared'],
    $counts['foreign'],
    $prune ? ", {$counts['pruned']} " . ($dryRun ? 'to prune' : 'pruned') : '',
    $counts['error'],
    $dryRun ? ' Nothing was written (dry run).' : ''
);

exit($counts['error'] > 0 ? 1 : 0);
