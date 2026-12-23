#!/usr/bin/env php
<?php
/**
 * Runs the module's EPP commands against the CentralNic OT&E server (epp-ote.centralnic.com).
 * Needs no WHMCS.
 *
 *   CENTRALNIC_OTE_USER=... CENTRALNIC_OTE_PASS=... CENTRALNIC_OTE_CERT=... CENTRALNIC_OTE_KEY=... php bin/ote-smoke.php
 *
 * Optional: CENTRALNIC_OTE_TLD (suffix of the test domains, default fm; uk.com tests a suffix without contacts), CENTRALNIC_OTE_HOST
 * (default ssl://epp-ote.centralnic.com), CENTRALNIC_OTE_LOG (raw EPP log file),
 * CENTRALNIC_OTE_KEYPASS,
 * CENTRALNIC_OTE_USER2 / CENTRALNIC_OTE_PASS2 (a second OT&E account, adds a transfer test; its
 * certificate in CENTRALNIC_OTE_CERT2 / CENTRALNIC_OTE_KEY2 / CENTRALNIC_OTE_KEYPASS2).
 *
 * Creates test contacts, hosts and domains with fictitious data in the OT&E database (billed to
 * the OT&E account's test balance).
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../helpers.php';

use CentralNicEpp\Epp\Client;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppDomain;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppHost;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppTransferRequest;

$user = getenv('CENTRALNIC_OTE_USER');
$pass = getenv('CENTRALNIC_OTE_PASS');
if (!$user || $pass === false) {
    fwrite(STDERR, "Set CENTRALNIC_OTE_USER and CENTRALNIC_OTE_PASS (an OT&E account: Registrar Console -> Test).\n");
    exit(2);
}
if (!getenv('CENTRALNIC_OTE_CERT')) {
    fwrite(STDERR, "Warning: CENTRALNIC_OTE_CERT is not set; CentralNic requires a client certificate uploaded in the OT&E console.\n");
}

$host = getenv('CENTRALNIC_OTE_HOST') ?: Client::OTE_HOST;
$tld = strtolower(ltrim(getenv('CENTRALNIC_OTE_TLD') ?: 'fm', '.'));

$newClient = function (string $user, string $pass, string $suffix = '') use ($host): Client {
    return new Client([
        'hostname' => $host,
        'username' => $user,
        'password' => $pass,
        'logFile' => getenv('CENTRALNIC_OTE_LOG') ?: null,
        'certFile' => getenv('CENTRALNIC_OTE_CERT' . $suffix) ?: null,
        'keyFile' => getenv('CENTRALNIC_OTE_KEY' . $suffix) ?: null,
        'certPassword' => getenv('CENTRALNIC_OTE_KEYPASS' . $suffix) ?: null,
    ]);
};
$client = $newClient($user, $pass);

$failures = 0;
$step = function (string $name, callable $fn, bool $required = false) use (&$failures) {
    try {
        $result = $fn();
        echo "OK    $name" . (is_string($result) && $result !== '' ? "  ($result)" : '') . "\n";
        return $result;
    } catch (\Throwable $e) {
        $failures++;
        echo "FAIL  $name  " . trim(preg_replace('/\s+/', ' ', $e->getMessage())) . "\n";
        if ($required) {
            echo "Stopping: later steps depend on this one.\n";
            exit(1);
        }
        return null;
    }
};
$probe = function (string $name, callable $fn) {
    try {
        $result = $fn();
        echo "INFO  $name: " . (is_string($result) && $result !== '' ? $result : 'accepted') . "\n";
    } catch (\Throwable $e) {
        echo "INFO  $name: rejected  " . trim(preg_replace('/\s+/', ' ', $e->getMessage())) . "\n";
    }
};
$assert = function ($condition, string $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$suffix = strtolower(substr(bin2hex(random_bytes(4)), 0, 8));
$domain = "whmcs-ote-$suffix.$tld";
$extraDomain = "whmcs-ote-$suffix-del.$tld";
$externalNs = "ns1.whmcs-ote-$suffix.example.net";
$glueNs = "ns1.$domain";
// Suffixes such as uk.com take no contacts at all (CENTRALNICEPP_NO_CONTACT_SUFFIXES).
$withContacts = centralnicepp_suffixHasContacts($domain);

echo "CentralNic OT&E smoke test on $host as $user, test domain $domain (" . ($withContacts ? 'with' : 'without') . " contacts)\n";

$step('login + hello', function () use ($client) {
    $client->hello();
}, true);

// --- Contacts -------------------------------------------------------------------------------

// Accented input: the module sends the int postal info only, transliterated to ASCII.
$personData = centralnicepp_contactData('János', 'Kovács', '', ['Fő utca 1.'], 'Győr', '', '9021', 'HU', '+36.96123456', 'janos@example.com');
$companyData = centralnicepp_contactData('Anna', 'Nagy', 'Példa & Társa Kft.', ['Váci út 2.'], 'Budapest', '', '1132', 'HU', '+36.11234567', 'anna@example.com');

$personId = $step('contact:create (person, transliterated)', function () use ($client, $personData) {
    return $client->contactCreate($personData + ['id' => Client::newContactId('OTE'), 'authInfo' => Client::randomPassword()]);
}, true);

$companyId = $step('contact:create (company with &)', function () use ($client, $companyData) {
    return $client->contactCreate($companyData + ['id' => Client::newContactId('OTE'), 'authInfo' => Client::randomPassword()]);
}, true);

$step('contact:info -> clID, int data', function () use ($client, $personId, $companyId, $personData, $companyData, $assert) {
    $person = $client->contactInfo($personId);
    $assert($client->isOurs($person->getContactClientId()), 'clID is ' . $person->getContactClientId() . ', not ' . $client->getRegistrarId());
    $assert(centralnicepp_contactMatches($person, $personData), 'person data differs: ' . $person->getDecodedName() . ', ' . $person->getContactCity());
    $company = $client->contactInfo($companyId);
    $assert($company->getDecodedCompanyname() === 'Pelda & Tarsa Kft.', 'org is ' . $company->getDecodedCompanyname());
    $assert(centralnicepp_contactMatches($company, $companyData), 'company data differs');
    return 'status ' . implode(',', $person->getStatusNames());
});

$step('contact:update (address, clear org)', function () use ($client, $companyId, $companyData, $assert) {
    $changed = array_merge($companyData, ['org' => '', 'streets' => ['Bajcsy-Zsilinszky ut 3.']]);
    $client->contactUpdate($companyId, $changed);
    $info = $client->contactInfo($companyId);
    $assert($info->getDecodedCompanyname() === '', 'org still ' . $info->getDecodedCompanyname());
    $assert($info->getDecodedStreets() === ['Bajcsy-Zsilinszky ut 3.'], 'street is ' . implode(' / ', $info->getDecodedStreets()));
});

// --- Hosts and domains ----------------------------------------------------------------------

$step('domain:check', function () use ($client, $domain, $assert) {
    $result = $client->domainCheck([$domain]);
    $assert(!empty($result[$domain]['available']), "$domain is not available: " . ($result[$domain]['reason'] ?? 'no answer'));
}, true);

$step('host:create (external nameserver)', function () use ($client, $externalNs) {
    $client->ensureHosts([$externalNs], 'unrelated.example');
}, true);

$step('domain:create', function () use ($client, $domain, $personId, $companyId, $externalNs, $withContacts) {
    $client->domainCreate($domain, 1, $withContacts ? $personId : '', $withContacts ? ['admin' => [$personId], 'tech' => [$companyId]] : [],
        [$externalNs], Client::randomPassword());
}, true);

$step('domain:info (secDNS + rgp response mapping)', function () use ($client, $domain, $personId, $assert, $withContacts) {
    $info = $client->domainInfo($domain);
    if ($withContacts) {
        $assert(strcasecmp((string) $info->getDomainRegistrant(), $personId) === 0, 'registrant is ' . $info->getDomainRegistrant());
    } else {
        $assert(!centralnicepp_domainHasContacts($info), 'contacts on a suffix without contacts: ' . $info->getDomainRegistrant() . ' ' . json_encode($info->getContactIdsByType()));
    }
    $assert($client->isOurs($info->getDomainClientId()), 'clID is ' . $info->getDomainClientId());
    return 'status ' . implode(',', $info->getStatusNames()) . ', rgp ' . implode(',', $info->getRgpStatuses())
        . ', exDate ' . $info->getDomainExpirationDate();
});

$step('host:create glue nameserver under the domain', function () use ($client, $glueNs) {
    $client->hostCreate($glueNs, ['192.0.2.10', '2001:db8::10']);
});

$step('domain:update add glue nameserver', function () use ($client, $domain, $glueNs, $assert) {
    $add = new eppDomain($domain);
    $add->addHost(new eppHost($glueNs));
    $client->domainUpdate($domain, $add);
    $assert(in_array($glueNs, $client->domainInfo($domain)->getNameserverNames(), true), 'nameserver not on the domain');
});

$step('host:update change IP', function () use ($client, $glueNs) {
    $client->hostUpdate($glueNs, ['192.0.2.11'], ['192.0.2.10']);
});

$ds = ['keyTag' => '12345', 'alg' => '13', 'digestType' => '2', 'digest' => str_repeat('A1B2C3D4', 8)];
$step('DNSSEC add DS', function () use ($client, $domain, $ds, $assert) {
    $client->domainUpdateDs($domain, [$ds], []);
    $records = $client->domainInfo($domain)->getDsRecords();
    $assert(count($records) === 1 && $records[0]['keyTag'] === '12345', 'DS record not returned by domain:info');
});
$step('DNSSEC remove DS', function () use ($client, $domain, $ds, $assert) {
    $client->domainUpdateDs($domain, [], [$ds]);
    $assert($client->domainInfo($domain)->getDsRecords() === [], 'DS record still there');
});

$step('lock (clientTransferProhibited) on and off', function () use ($client, $domain, $assert) {
    $status = new eppDomain($domain);
    $status->addStatus(Client::status('clientTransferProhibited'));
    $client->domainUpdate($domain, $status);
    $assert($client->domainInfo($domain)->hasStatus('clientTransferProhibited'), 'lock not set');
    $status = new eppDomain($domain);
    $status->addStatus(Client::status('clientTransferProhibited'));
    $client->domainUpdate($domain, null, $status);
    $assert(!$client->domainInfo($domain)->hasStatus('clientTransferProhibited'), 'lock not removed');
});

$authInfo = Client::randomPassword();
$step('authInfo change (24 characters, all classes)', function () use ($client, $domain, $authInfo) {
    $change = new eppDomain($domain);
    $change->setAuthorisationCode($authInfo);
    $client->domainUpdate($domain, null, null, $change);
});

if (!$withContacts) {
    echo "SKIP  registrant + admin change, contact link status (suffix without contacts)\n";
} else {
$step('registrant + admin change in one update', function () use ($client, $domain, $companyId, $assert) {
    $info = $client->domainInfo($domain);
    centralnicepp_epp($client);
    centralnicepp_setDomainContacts($domain, $info, ['registrant' => $companyId, 'admin' => $companyId]);
    $info = $client->domainInfo($domain);
    $assert(strcasecmp((string) $info->getDomainRegistrant(), $companyId) === 0, 'registrant not changed');
    $assert(array_map('strtoupper', $info->getContactIdsByType()['admin'] ?? []) === [strtoupper($companyId)], 'admin not changed');
});

$step('contact no longer linked -> status', function () use ($client, $personId) {
    return 'status ' . implode(',', $client->contactInfo($personId)->getStatusNames());
});
}

$step('domain:renew 1 year', function () use ($client, $domain) {
    $before = $client->domainInfo($domain)->getDomainExpirationDate();
    $client->domainRenew($domain, centralnicepp_date($before), 1);
    return $before . ' -> ' . $client->domainInfo($domain)->getDomainExpirationDate();
});

$step('extra domain create + delete (in the Add Grace Period)', function () use ($client, $extraDomain, $companyId, $externalNs, $withContacts) {
    $client->domainCreate($extraDomain, 1, $withContacts ? $companyId : '', $withContacts ? ['admin' => [$companyId], 'tech' => [$companyId]] : [],
        [$externalNs], Client::randomPassword());
    $response = $client->domainDelete($extraDomain);
    try {
        $info = $client->domainInfo($extraDomain);
        return 'result ' . $response->getResultCode() . ', after delete: status ' . implode(',', $info->getStatusNames()) . ', rgp ' . implode(',', $info->getRgpStatuses());
    } catch (\Throwable $e) {
        return 'result ' . $response->getResultCode() . ', after delete: ' . trim($e->getMessage());
    }
});

// --- Transfer (optional, needs a second OT&E account) ---------------------------------------

$user2 = getenv('CENTRALNIC_OTE_USER2');
$pass2 = getenv('CENTRALNIC_OTE_PASS2');
if ($user2 && $pass2 !== false) {
    $other = $newClient($user2, $pass2, '2');
    $step("transfer request by $user2", function () use ($other, $domain, $authInfo) {
        return 'result ' . $other->domainTransfer($domain, $authInfo, 1)->getResultCode();
    });
    $step('transfer query by the gaining registrar', function () use ($other, $domain) {
        return 'trStatus ' . $other->domainTransferQuery($domain)->getTransferStatus();
    });
    $step("transfer approve by $user", function () use ($client, $domain) {
        $client->request(new eppTransferRequest(eppTransferRequest::OPERATION_APPROVE, new eppDomain($domain)));
    });
    $step("domain is now $user2's", function () use ($other, $domain, $assert) {
        $info = $other->domainInfo($domain);
        $assert($other->isOurs($info->getDomainClientId()), 'clID is still ' . $info->getDomainClientId());
        return 'exDate ' . $info->getDomainExpirationDate() . ', contacts ' . json_encode($info->getContactIdsByType());
    });
    $probe('domain:info with the auth code of the transfer (still valid afterwards?)', function () use ($other, $domain, $authInfo) {
        $other->domainInfo($domain, $authInfo);
    });
    $probe("contact:info of $user's contact by $user2 (after the transfer)", function () use ($other, $companyId) {
        return 'clID ' . $other->contactInfo($companyId)->getContactClientId();
    });
} else {
    echo "SKIP  transfer (set CENTRALNIC_OTE_USER2 / CENTRALNIC_OTE_PASS2 to test it)\n";
}

// --- Probes ---------------------------------------------------------------------------------

$probe('domain:info of a domain of another registrar (nic.' . $tld . ')', function () use ($client, $tld) {
    $info = $client->domainInfo('nic.' . $tld);
    return 'clID ' . $info->getDomainClientId() . ', status ' . implode(',', $info->getStatusNames());
});

$probe('transfer query of our own domain without authInfo', function () use ($client, $domain, $user2) {
    if ($user2) {
        return 'skipped (transferred away)';
    }
    return 'trStatus ' . $client->domainTransferQuery($domain)->getTransferStatus();
});

echo $failures === 0 ? "All steps passed.\n" : "$failures step(s) failed.\n";
exit($failures === 0 ? 0 : 1);
