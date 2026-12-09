<?php
// Runs the WHMCS registrar functions against a fake EPP client and WHMCS stand-ins (tests/whmcs-stubs.php).
// Usage: php tests/module-test.php   (each run is one process: centralnicepp_settings() is cached per process)
if (PHP_SAPI !== 'cli') {
    exit;
}
$root = dirname(__DIR__);
require __DIR__ . '/whmcs-stubs.php';
require $root . '/centralnicepp.php';

use CentralNicEpp\Epp\Client;
use CentralNicEpp\Epp\InfoContactResponse;
use CentralNicEpp\Epp\InfoDomainResponse;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppDomain;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppException;
use WHMCS\Database\Capsule;

class FakeClient extends Client {
    public $domains = []; public $contacts = []; public $calls = []; public $seq = 0;
    public function __construct() { parent::__construct(['username' => 'H1234567', 'password' => 'x']); }
    private function xml($inner, $ext = '') { return '<?xml version="1.0"?><epp xmlns="urn:ietf:params:xml:ns:epp-1.0"><response><result code="1000"><msg>ok</msg></result><resData>' . $inner . '</resData>' . ($ext ? "<extension>$ext</extension>" : '') . '<trID><svTRID>x</svTRID></trID></response></epp>'; }
    private function load($class, $xml) { $r = new $class(); $r->loadXML($xml); $r->setXpath(['urn:ietf:params:xml:ns:domain-1.0' => 'domain', 'urn:ietf:params:xml:ns:contact-1.0' => 'contact', 'urn:ietf:params:xml:ns:host-1.0' => 'host']); $r->setXpath(['urn:ietf:params:xml:ns:secDNS-1.1' => 'secDNS', 'urn:ietf:params:xml:ns:rgp-1.0' => 'rgp']); return $r; }
    public function domainInfo(string $domain, ?string $authInfo = null): InfoDomainResponse {
        $this->calls[] = "info $domain";
        if ($this->authErrors) throw new eppException('Authorization error', 2201);
        if (!isset($this->domains[$domain])) throw new eppException('Object does not exist', 2303);
        $d = $this->domains[$domain];
        $c = ''; foreach ($d['contacts'] as $t => $ids) foreach ($ids as $id) $c .= "<domain:contact type=\"$t\">$id</domain:contact>";
        $s = ''; foreach ($d['status'] ?? ['ok'] as $st) $s .= "<domain:status s=\"$st\"/>";
        $rgp = ''; foreach ($d['rgp'] ?? [] as $st) $rgp .= "<rgp:rgpStatus s=\"$st\"/>";
        return $this->load(InfoDomainResponse::class, $this->xml("<domain:infData xmlns:domain=\"urn:ietf:params:xml:ns:domain-1.0\"><domain:name>$domain</domain:name>$s" . ($d['registrant'] !== '' ? "<domain:registrant>{$d['registrant']}</domain:registrant>" : '') . "$c<domain:clID>{$d['clID']}</domain:clID><domain:crDate>" . ($d['crDate'] ?? '2020-01-01T00:00:00.0Z') . "</domain:crDate><domain:exDate>{$d['exDate']}T23:59:59.0Z</domain:exDate></domain:infData>",
            $rgp ? "<rgp:infData xmlns:rgp=\"urn:ietf:params:xml:ns:rgp-1.0\">$rgp</rgp:infData>" : ''));
    }
    public function contactInfo(string $id): InfoContactResponse {
        $this->calls[] = "cinfo $id";
        $c = $this->contacts[strtoupper($id)] ?? null;
        if (!$c) throw new eppException('Object does not exist', 2303);
        if ($c['clID'] !== 'H1234567') throw new eppException('Authorization error', 2201);
        $e = function ($v) { return htmlspecialchars((string) $v); };
        $streets = ''; foreach ($c['streets'] as $st) $streets .= '<contact:street>' . $e($st) . '</contact:street>';
        $status = ''; foreach ($c['status'] ?? ['ok'] as $st) $status .= "<contact:status s=\"$st\"/>";
        return $this->load(InfoContactResponse::class, $this->xml("<contact:infData xmlns:contact=\"urn:ietf:params:xml:ns:contact-1.0\"><contact:id>$id</contact:id>$status<contact:postalInfo type=\"int\"><contact:name>{$e($c['name'])}</contact:name>" . ($c['org'] !== '' ? "<contact:org>{$e($c['org'])}</contact:org>" : '') . "<contact:addr>$streets<contact:city>{$e($c['city'])}</contact:city>" . ($c['sp'] !== '' ? "<contact:sp>{$e($c['sp'])}</contact:sp>" : '') . "<contact:pc>{$e($c['pc'])}</contact:pc><contact:cc>{$c['cc']}</contact:cc></contact:addr></contact:postalInfo>" . ($c['voice'] !== '' ? "<contact:voice>{$c['voice']}</contact:voice>" : '') . "<contact:email>{$c['email']}</contact:email><contact:clID>{$c['clID']}</contact:clID></contact:infData>"));
    }
    public function contactCreate(array $data): string { $id = 'NEW-' . (++$this->seq); $this->calls[] = "ccreate $id"; $this->contacts[$id] = $data + ['clID' => 'H1234567']; return $id; }
    public function contactUpdate(string $id, array $data) { $this->calls[] = "cupdate $id"; $this->contacts[strtoupper($id)] = $data + ['clID' => 'H1234567']; }
    public function domainUpdate(string $domain, ?eppDomain $add = null, ?eppDomain $remove = null, ?eppDomain $change = null) {
        $desc = [];
        foreach ([[$remove, 'rem'], [$add, 'add']] as [$obj, $op]) {
            if (!$obj) continue;
            foreach ((array) $obj->getContacts() as $h) {
                $t = $h->getContactType(); $id = $h->getContactHandle();
                if ($op === 'rem') $this->domains[$domain]['contacts'][$t] = array_values(array_diff($this->domains[$domain]['contacts'][$t] ?? [], [$id]));
                else $this->domains[$domain]['contacts'][$t][] = $id;
                $desc[] = "$op $t $id";
            }
        }
        foreach ([[$remove, 'rem'], [$add, 'add']] as [$obj, $op]) {
            if (!$obj) continue;
            foreach ((array) $obj->getStatuses() as $st) {
                if ($this->lockErrors) throw new eppException('Status prohibits operation', 2304);
                $cur = array_values(array_diff($this->domains[$domain]['status'] ?? ['ok'], ['ok', $st]));
                $this->domains[$domain]['status'] = $op === 'add' ? array_merge($cur, [$st]) : ($cur ?: ['ok']);
                $desc[] = "$op status $st";
            }
        }
        if ($change && $change->getRegistrant()) { $this->domains[$domain]['registrant'] = $change->getRegistrant(); $desc[] = 'chg registrant ' . $change->getRegistrant(); }
        $this->domains[$domain]['contacts'] = array_filter($this->domains[$domain]['contacts'] ?? []);
        $this->calls[] = "dupdate $domain: " . implode(', ', $desc);
    }
    public $reasons = [];
    public $authErrors = false; public $lockErrors = false; public $transferResult = 1000;
    public function domainTransfer(string $domain, string $authInfo, int $years = 1): \CentralNicEpp\Vendor\Metaregistrar\EPP\eppTransferResponse {
        $this->calls[] = "dtransfer $domain $years";
        if ($this->transferResult === 1000) $this->domains[$domain]['clID'] = 'H1234567'; else $this->domains[$domain]['status'] = ['pendingTransfer'];
        return $this->load(\CentralNicEpp\Vendor\Metaregistrar\EPP\eppTransferResponse::class, str_replace('code="1000"', 'code="' . $this->transferResult . '"', $this->xml('')));
    }
    public function domainCheck(array $domains): array { $o = []; foreach ($domains as $d) { $reason = $this->reasons[$d] ?? (isset($this->domains[$d]) ? 'Domain exists' : null); $o[$d] = ['available' => $reason === null, 'reason' => $reason]; } return $o; }
    public function ensureHosts(array $nameservers, string $domain): void { $this->calls[] = 'ensureHosts ' . implode(',', $nameservers); }
    public $noContacts = null;   // suffixes the fake registry takes without contacts (default: the module's list)
    public function domainCreate(string $domain, int $years, string $registrant, array $contacts, array $nameservers, string $authInfo, array $dsRecords = []) {
        $has = true; foreach ($this->noContacts ?? CENTRALNICEPP_NO_CONTACT_SUFFIXES as $sfx) if (substr($domain, -strlen($sfx) - 1) === ".$sfx") $has = false;
        if (isset($this->domains[$domain])) throw new eppException('Object exists', 2302);
        if ($has && $registrant === '') throw new eppException("Error 2003: The 'registrant' contact is empty or missing", 2003);
        if (!$has && ($registrant !== '' || $contacts)) throw new eppException('Error 2004: Contacts are prohibited for this suffix', 2004);
        $this->calls[] = "dcreate $domain $years reg=$registrant " . json_encode($contacts);
        $this->domains[$domain] = ['registrant' => $registrant, 'contacts' => $contacts, 'clID' => 'H1234567', 'exDate' => date('Y-m-d', strtotime("+$years years")), 'crDate' => gmdate('Y-m-d\TH:i:s.0\Z')];
    }
    public function domainRenew(string $domain, string $currentExpiry, int $years) { $this->calls[] = "drenew $domain $currentExpiry $years"; }
    public function domainRestore(string $domain) { $this->calls[] = "drestore $domain"; }
}

function person($first, $last, $email, $city = 'Budapest') { return ['First Name' => $first, 'Last Name' => $last, 'Company Name' => '', 'Email Address' => $email, 'Address 1' => 'Fo utca 1', 'Address 2' => '', 'City' => $city, 'State' => '', 'Postcode' => '1011', 'Country' => 'HU', 'Phone Number' => '+36.301234567']; }
function cdata($first, $last, $email, $city = 'Budapest') { return centralnicepp_contactDataFromDetails(person($first, $last, $email, $city)); }
function owned($id, $userid, $email) { Capsule::$data['mod_centralnicepp_contacts'][] = ['EPPid' => $id, 'email' => $email, 'name' => 'x', 'userid' => $userid]; }

$fail = 0;
$check = function ($name, $cond, $info = '') use (&$fail) { if ($cond) echo "OK    $name\n"; else { $fail++; echo "FAIL  $name $info\n"; } };
$fresh = function (array $settings = []) {
    Capsule::$data = ['tblregistrars' => [], 'mod_centralnicepp_contacts' => []];
    foreach ($settings + ['TestMode' => '', 'ClientCert' => '/x', 'TechContact' => '', 'ContactPrefix' => 'WH'] as $k => $v) Capsule::$data['tblregistrars'][] = ['registrar' => 'centralnicepp', 'setting' => $k, 'value' => $v];
    $c = new FakeClient(); centralnicepp_epp($c); return $c;
};
$onlyD = in_array('--only-d', $argv, true);
$base = ['sld' => 'example', 'tld' => 'xyz', 'domainid' => 7, 'regperiod' => 1, 'userid' => 5];
$only = function (array $calls, string $prefix) { return array_values(array_filter($calls, function ($c) use ($prefix) { return strpos($c, $prefix) === 0; })); };

if ($onlyD) {
// D: configured registrar tech contact is never changed
$c = $fresh(['TechContact' => 'REG-TECH']);
$c->contacts['WH-X'] = cdata('Janos', 'Kovacs', 'd1@example.com') + ['clID' => 'H1234567'];
owned('WH-X', 5, 'd1@example.com');
$c->contacts['REG-TECH'] = cdata('Host', 'Master', 'noc@registrar.example') + ['clID' => 'H1234567'];
$c->domains['example.xyz'] = ['registrant' => 'WH-X', 'contacts' => ['admin' => ['WH-X'], 'tech' => ['REG-TECH']], 'clID' => 'H1234567', 'exDate' => '2027-01-10'];
$p = person('Janos', 'Kovacs', 'd1@example.com', 'Szeged');
$r = centralnicepp_SaveContactDetails($base + ['contactdetails' => ['Registrant' => $p, 'Admin' => $p, 'Tech' => person('Evil', 'Change', 'x@example.com')]]);
$check('D tech kept, WH-X updated', ($r['success'] ?? false) && $only($c->calls, 'cupdate') === ['cupdate WH-X'] && !$only($c->calls, 'dupdate') && $c->contacts['REG-TECH']['email'] === 'noc@registrar.example', json_encode([$r, $c->calls]));

    echo $fail ? "$fail failed\n" : "all passed\n";
    exit($fail ? 1 : 0);
}

// A: one shared contact, every role saved with the same new data -> update in place
$c = $fresh();
$c->contacts['WH-X'] = cdata('Janos', 'Kovacs', 'a1@example.com') + ['clID' => 'H1234567'];
owned('WH-X', 5, 'a1@example.com');
$c->domains['example.xyz'] = ['registrant' => 'WH-X', 'contacts' => ['admin' => ['WH-X'], 'tech' => ['WH-X']], 'clID' => 'H1234567', 'exDate' => '2027-01-10'];
$new = person('Janos', 'Kovacs', 'a1@example.com', 'Debrecen');
$r = centralnicepp_SaveContactDetails($base + ['contactdetails' => ['Registrant' => $new, 'Admin' => $new, 'Tech' => $new]]);
$check('A success', ($r['success'] ?? false) === true, json_encode($r));
$check('A one update in place', $only($c->calls, 'cupdate') === ['cupdate WH-X'] && !$only($c->calls, 'dupdate') && !$only($c->calls, 'ccreate'), json_encode($c->calls));

// A2: the same contact owned by ANOTHER client (shared through reuse) -> never edited in place
foreach (['other client' => 99, 'unknown owner' => null] as $label => $owner) {
    $c = $fresh();
    $c->contacts['WH-X'] = cdata('Janos', 'Kovacs', 'a2@example.com') + ['clID' => 'H1234567'];
    if ($owner !== null) owned('WH-X', $owner, 'a2@example.com');
    $c->domains['example.xyz'] = ['registrant' => 'WH-X', 'contacts' => ['admin' => ['WH-X'], 'tech' => ['WH-X']], 'clID' => 'H1234567', 'exDate' => '2027-01-10'];
    $new = person('Evil', 'Rewrite', 'a2-' . str_replace(' ', '-', $label) . '@example.com');
    $r = centralnicepp_SaveContactDetails($base + ['contactdetails' => ['Registrant' => $new, 'Admin' => $new, 'Tech' => $new]]);
    $d = $c->domains['example.xyz'];
    $check("A2 $label: new contact, WH-X untouched", ($r['success'] ?? false) && !$only($c->calls, 'cupdate') && $d['registrant'] === 'NEW-1'
        && $d['contacts'] == ['admin' => ['NEW-1'], 'tech' => ['NEW-1']] && $c->contacts['WH-X']['email'] === 'a2@example.com', json_encode([$r, $d, $c->calls]));
}

// B: shared contact, only the registrant changes -> new registrant contact, admin/tech keep WH-X
$c = $fresh();
$c->contacts['WH-X'] = cdata('Janos', 'Kovacs', 'b1@example.com') + ['clID' => 'H1234567'];
$c->domains['example.xyz'] = ['registrant' => 'WH-X', 'contacts' => ['admin' => ['WH-X'], 'tech' => ['WH-X']], 'clID' => 'H1234567', 'exDate' => '2027-01-10'];
$old = person('Janos', 'Kovacs', 'b1@example.com');
$r = centralnicepp_SaveContactDetails($base + ['contactdetails' => ['Registrant' => person('Anna', 'Nagy', 'b2@example.com'), 'Admin' => $old, 'Tech' => $old]]);
$d = $c->domains['example.xyz'];
$check('B registrant swapped, others kept', ($r['success'] ?? false) && $d['registrant'] === 'NEW-1' && $d['contacts']['admin'] === ['WH-X'] && $d['contacts']['tech'] === ['WH-X'] && !$only($c->calls, 'cupdate'), json_encode([$r, $d, $c->calls]));

// C: transferred domain, all contacts foreign -> one new contact of ours for all roles, billing untouched by save
$c = $fresh();
$c->contacts['OLD-R'] = cdata('X', 'Y', 'old@example.com') + ['clID' => 'H999'];
$c->domains['example.xyz'] = ['registrant' => 'OLD-R', 'contacts' => ['admin' => ['OLD-R'], 'tech' => ['OLD-T']], 'clID' => 'H1234567', 'exDate' => '2027-01-10'];
$g = centralnicepp_GetContactDetails($base);
$check('C foreign contacts shown blank', isset($g['Registrant'], $g['Admin'], $g['Tech']) && $g['Registrant']['Email Address'] === '' && !isset($g['Billing']), json_encode($g));
$p = person('Janos', 'Kovacs', 'c1@example.com');
$r = centralnicepp_SaveContactDetails($base + ['contactdetails' => ['Registrant' => $p, 'Admin' => $p, 'Tech' => $p]]);
$d = $c->domains['example.xyz'];
$check('C replaced with one contact of ours', ($r['success'] ?? false) && $d['registrant'] === 'NEW-1' && $d['contacts'] == ['admin' => ['NEW-1'], 'tech' => ['NEW-1']] && count($only($c->calls, 'ccreate')) === 1 && count($only($c->calls, 'dupdate')) === 1, json_encode([$r, $d, $c->calls]));

// E: renew before expiry -> plain renew from the registry expiry
$c = $fresh();
$c->domains['example.xyz'] = ['registrant' => 'WH-X', 'contacts' => [], 'clID' => 'H1234567', 'exDate' => '2027-01-10'];
$r = centralnicepp_RenewDomain(['regperiod' => 2] + $base);
$check('E renew 2 years', ($r['success'] ?? false) && $only($c->calls, 'drenew') === ['drenew example.xyz 2027-01-10 2'] && !$only($c->calls, 'drestore'), json_encode([$r, $c->calls]));

// E2: redemption -> restore then renew
$c = $fresh();
$c->domains['example.xyz'] = ['registrant' => 'WH-X', 'contacts' => [], 'clID' => 'H1234567', 'exDate' => '2026-01-10', 'rgp' => ['redemptionPeriod'], 'status' => ['pendingDelete']];
$r = centralnicepp_RenewDomain($base);
$check('E2 restore then renew from the old expiry', $only($c->calls, 'drestore') === ['drestore example.xyz'] && $only($c->calls, 'drenew') === ['drenew example.xyz 2026-01-10 1'], json_encode($c->calls));

// F: registration -> contacts created, create sent with them
$c = $fresh();
$reg = ['sld' => 'fresh', 'tld' => '.xyz', 'regperiod' => 2, 'userid' => 5, 'firstname' => 'János', 'lastname' => 'Kovács', 'email' => 'f1@example.com', 'city' => 'Győr', 'countrycode' => 'HU', 'ns1' => 'ns1.example.net'];
$r = centralnicepp_RegisterDomain($reg);
$creates = $only($c->calls, 'dcreate');
$check('F registered', ($r['success'] ?? false) && $creates === ['dcreate fresh.xyz 2 reg=NEW-1 {"admin":["NEW-1"],"tech":["NEW-1"]}'] && $c->contacts['NEW-1']['name'] === 'Janos Kovacs', json_encode([$r, $c->calls]));
$check('F registrar lock turned on right after the create', end($c->calls) === 'dupdate fresh.xyz: add status clientTransferProhibited' && $c->domains['fresh.xyz']['status'] === ['clientTransferProhibited'], json_encode($c->calls));
$r = centralnicepp_RegisterDomain($reg);
$check('F second call in the same request is not sent again', count($only($c->calls, 'dcreate')) === 1, json_encode($c->calls));
$r = centralnicepp_RegisterDomain(['sld' => 'fresh2'] + $reg);
$check('F same client, same data -> contact reused', ($r['success'] ?? false) && array_slice($only($c->calls, 'dcreate'), -1)[0] === 'dcreate fresh2.xyz 2 reg=NEW-1 {"admin":["NEW-1"],"tech":["NEW-1"]}', json_encode($c->calls));
$r = centralnicepp_RegisterDomain(['sld' => 'fresh3', 'userid' => 6] + $reg);
$check('F other client, same data -> own new contact', ($r['success'] ?? false) && array_slice($only($c->calls, 'dcreate'), -1)[0] === 'dcreate fresh3.xyz 2 reg=NEW-2 {"admin":["NEW-2"],"tech":["NEW-2"]}', json_encode($c->calls));

// F2: 2302 on create: only this order's fresh domain counts as success
$c = $fresh();
$c->domains['taken.xyz'] = ['registrant' => 'SOMEONE', 'contacts' => [], 'clID' => 'H1234567', 'exDate' => '2028-01-01', 'crDate' => gmdate('Y-m-d\TH:i:s.0\Z')];
$r = centralnicepp_RegisterDomain(['sld' => 'taken', 'email' => 'f2@example.com'] + $reg);
$check('F2 ours but other registrant -> error', isset($r['error']) && strpos($r['error'], 'not registered by this order') !== false, json_encode($r));
$c->domains['taken.xyz']['registrant'] = 'NEW-1';
$c->domains['taken.xyz']['crDate'] = '2020-01-01T00:00:00.0Z';
$r = centralnicepp_RegisterDomain(['sld' => 'taken', 'email' => 'f2@example.com'] + $reg);
$check('F2 same registrant but old -> error', isset($r['error']), json_encode($r));
$c->domains['taken.xyz']['crDate'] = gmdate('Y-m-d\TH:i:s.0\Z', time() - 120);
$r = centralnicepp_RegisterDomain(['sld' => 'taken', 'email' => 'f2@example.com', 'regperiod' => 1] + $reg);
$check('F2 same registrant, created 2 min ago -> success', ($r['success'] ?? false) === true, json_encode($r));
$check('F2 retry turns on the missing lock', $c->domains['taken.xyz']['status'] === ['clientTransferProhibited'], json_encode($c->calls));

// F3: a failing lock is logged, the registration still succeeds
$c = $fresh();
$c->lockErrors = true;
$GLOBALS['activity'] = [];
$r = centralnicepp_RegisterDomain(['sld' => 'lockfail'] + $reg);
$check('F3 lock failure -> success, logged', ($r['success'] ?? false) === true && preg_grep('/turning on the registrar lock failed/', $GLOBALS['activity']), json_encode([$r, $GLOBALS['activity']]));

// H: TransferSync completed -> foreign contacts replaced, foreign billing removed
$c = $fresh();
$c->contacts['OLD-R'] = cdata('X', 'Y', 'old@example.com') + ['clID' => 'H999'];
$c->domains['moved.xyz'] = ['registrant' => 'OLD-R', 'contacts' => ['admin' => ['OLD-R'], 'tech' => ['OLD-T'], 'billing' => ['OLD-B']], 'clID' => 'H1234567', 'exDate' => '2028-03-01'];
$r = centralnicepp_TransferSync(['sld' => 'moved'] + $reg);
$d = $c->domains['moved.xyz'];
$check('H completed + takeover + lock', ($r['completed'] ?? false) && $r['expirydate'] === '2028-03-01' && $d['registrant'] === 'NEW-1' && $d['contacts'] == ['admin' => ['NEW-1'], 'tech' => ['NEW-1']] && $d['status'] === ['clientTransferProhibited'], json_encode([$r, $d, $c->calls]));
$c->calls = [];
centralnicepp_TransferSync(['sld' => 'moved'] + $reg);
$check('H TransferSync again -> nothing sent', !$only($c->calls, 'dupdate') && !$only($c->calls, 'ccreate'), json_encode($c->calls));

// H2: TransferSync with domain fields only (as the WHMCS sync docs list them) -> client from GetClientsDetails
$c = $fresh();
$c->contacts['OLD-R'] = cdata('X', 'Y', 'old@example.com') + ['clID' => 'H999'];
$c->domains['moved.xyz'] = ['registrant' => 'OLD-R', 'contacts' => ['admin' => ['OLD-R'], 'tech' => ['OLD-T']], 'clID' => 'H1234567', 'exDate' => '2028-03-01'];
Capsule::$data['tbldomains'] = [['id' => 8, 'domain' => 'moved.xyz', 'registrar' => 'centralnicepp', 'status' => 'Pending Transfer', 'userid' => 5]];
$GLOBALS['localapi'] = ['GetClientsDetails' => [5 => ['result' => 'success', 'client' => ['firstname' => 'Éva', 'lastname' => 'Kiss', 'companyname' => '', 'email' => 'eva@example.com',
    'address1' => 'Fő utca 2', 'address2' => '', 'city' => 'Pécs', 'state' => '', 'postcode' => '7621', 'countrycode' => 'HU', 'phonenumberformatted' => '+36.301112222']]]];
$r = centralnicepp_TransferSync(['domainid' => 8, 'sld' => 'moved', 'tld' => 'xyz', 'domain' => 'moved.xyz', 'regperiod' => 1]);
$d = $c->domains['moved.xyz'];
$new = $c->contacts[$d['registrant']] ?? [];
$check('H2 domain-only params -> data from WHMCS, contacts replaced, locked', ($r['completed'] ?? false) && $d['registrant'] === 'NEW-1' && ($new['email'] ?? '') === 'eva@example.com'
    && ($new['voice'] ?? '') === '+36.301112222' && centralnicepp_contactOwner('NEW-1') === 5 && $d['contacts'] == ['admin' => ['NEW-1'], 'tech' => ['NEW-1']] && $d['status'] === ['clientTransferProhibited'], json_encode([$r, $d, $new, $c->calls]));
Capsule::$data['tbldomains'] = [];

// T: TransferDomain 1000 -> finished at once; 1001 -> nothing until TransferSync
$c = $fresh();
$c->contacts['OLD-R'] = cdata('X', 'Y', 'old@example.com') + ['clID' => 'H999'];
$c->domains['moved.xyz'] = ['registrant' => 'OLD-R', 'contacts' => ['admin' => ['OLD-R'], 'tech' => ['OLD-T']], 'clID' => 'H999', 'exDate' => '2028-03-01'];
$r = centralnicepp_TransferDomain(['sld' => 'moved', 'eppcode' => 'Auth1'] + $reg);
$d = $c->domains['moved.xyz'];
$check('T immediate transfer -> locked, contacts replaced', ($r['success'] ?? false) && in_array('dtransfer moved.xyz 2', $c->calls, true) && $d['status'] === ['clientTransferProhibited'] && $d['registrant'] === 'NEW-1', json_encode([$r, $d, $c->calls]));
$c = $fresh();
$c->transferResult = 1001;
$c->domains['moved.xyz'] = ['registrant' => 'OLD-R', 'contacts' => ['admin' => ['OLD-R']], 'clID' => 'H999', 'exDate' => '2028-03-01'];
$r = centralnicepp_TransferDomain(['sld' => 'moved', 'eppcode' => 'Auth1'] + $reg);
$check('T pending transfer -> nothing changed yet', ($r['success'] ?? false) && !$only($c->calls, 'dupdate') && !$only($c->calls, 'ccreate'), json_encode([$r, $c->calls]));

// I: Sync
$c = $fresh();
$c->domains['example.xyz'] = ['registrant' => 'A', 'contacts' => [], 'clID' => 'H999', 'exDate' => '2027-01-10'];
$check('I transferred away', centralnicepp_Sync($base) === ['transferredAway' => true]);
$c->domains['example.xyz']['clID'] = 'h1234567';
$check('I active (clID case-insensitive)', centralnicepp_Sync($base) === ['active' => true, 'expirydate' => '2027-01-10']);
$c->domains['example.xyz'] += ['rgp' => ['redemptionPeriod'], 'status' => ['pendingDelete']];
$check('I auto-deleted (redemption) -> expired', centralnicepp_Sync($base) === ['expired' => true, 'expirydate' => '2027-01-10'], json_encode(centralnicepp_Sync($base)));
$c->domains = [];
$c->authErrors = true;
$check('I 2201 -> error, not transferred away', isset(centralnicepp_Sync($base)['error']));

// J: CheckAvailability: available, registered, premium / claims / reserved names -> reserved
$c = $fresh();
$c->domains['taken.xyz'] = ['registrant' => 'A', 'contacts' => [], 'clID' => 'H999', 'exDate' => '2027-01-10'];
$res = centralnicepp_CheckAvailability(['searchTerm' => 'taken', 'tldsToInclude' => ['.xyz', '.online']]);
$by = []; foreach ($res as $sr) $by[$sr->tld] = $sr;
$check('J statuses', $by['.xyz']->status === 'registered' && $by['.online']->status === 'available', json_encode($by));
foreach (['reserved' => 'Reserved name', 'premium' => 'Premium domain', 'claims' => 'Claims acknowledgement required'] as $label => $reason) {
    $c = $fresh();
    $c->reasons = ['word.xyz' => $reason];
    $res = centralnicepp_CheckAvailability(['searchTerm' => 'word', 'tldsToInclude' => ['xyz']]);
    $check("J $label -> reserved", $res[0]->status === 'reserved', json_encode($res[0]));
}

// M: suffixes without contacts (CENTRALNICEPP_NO_CONTACT_SUFFIXES)
$c = $fresh();
$GLOBALS['activity'] = [];
$r = centralnicepp_RegisterDomain(['sld' => 'nocon', 'tld' => '.uk.com'] + $reg);
$check('M register uk.com without contacts, locked', ($r['success'] ?? false) && $only($c->calls, 'dcreate') === ['dcreate nocon.uk.com 2 reg= []'] && !$only($c->calls, 'ccreate') && $c->domains['nocon.uk.com']['status'] === ['clientTransferProhibited'], json_encode([$r, $c->calls]));
$check('M register fm with contacts', (centralnicepp_RegisterDomain(['sld' => 'withcon', 'tld' => '.fm'] + $reg)['success'] ?? false) && array_slice($only($c->calls, 'dcreate'), -1)[0] === 'dcreate withcon.fm 2 reg=NEW-1 {"admin":["NEW-1"],"tech":["NEW-1"]}', json_encode($c->calls));
$c = $fresh();
$c->noContacts = ['fm'];
$r = centralnicepp_RegisterDomain(['sld' => 'stale1', 'tld' => '.fm'] + $reg);
$check('M stale list (registry: no contacts) -> retried without', ($r['success'] ?? false) && $only($c->calls, 'dcreate') === ['dcreate stale1.fm 2 reg= []'] && strpos(end($GLOBALS['activity']), 'Update the list') !== false, json_encode([$r, $c->calls]));
$c = $fresh();
$c->noContacts = [];
$r = centralnicepp_RegisterDomain(['sld' => 'stale2', 'tld' => '.uk.com'] + $reg);
$check('M stale list (registry: contacts) -> retried with', ($r['success'] ?? false) && $only($c->calls, 'dcreate') === ['dcreate stale2.uk.com 2 reg=NEW-1 {"admin":["NEW-1"],"tech":["NEW-1"]}'], json_encode([$r, $c->calls]));

$c = $fresh();
$c->domains['lost.uk.com'] = ['registrant' => '', 'contacts' => [], 'clID' => 'H1234567', 'exDate' => '2027-01-01', 'crDate' => gmdate('Y-m-d\TH:i:s.0\Z', time() - 60)];
$lost = ['sld' => 'lost', 'tld' => '.uk.com', 'domainid' => 7] + $reg;
$check('M 2302, no contacts, fresh, no other row -> success', (centralnicepp_RegisterDomain($lost)['success'] ?? false) === true);
Capsule::$data['tbldomains'] = [['id' => 99, 'domain' => 'lost2.uk.com', 'status' => 'Active']];
$c->domains['lost2.uk.com'] = $c->domains['lost.uk.com'];
$r = centralnicepp_RegisterDomain(['sld' => 'lost2'] + $lost);
$check('M 2302, another live WHMCS row -> error', isset($r['error']) && strpos($r['error'], 'not registered by this order') !== false, json_encode($r));
Capsule::$data['tbldomains'] = [];
$c->domains['lost3.uk.com'] = ['crDate' => '2020-01-01T00:00:00.0Z'] + $c->domains['lost.uk.com'];
$check('M 2302, old domain -> error', isset(centralnicepp_RegisterDomain(['sld' => 'lost3'] + $lost)['error']));

$c = $fresh();
$c->domains['nocon.uk.com'] = ['registrant' => '', 'contacts' => [], 'clID' => 'H1234567', 'exDate' => '2027-01-01'];
$nb = ['sld' => 'nocon', 'tld' => '.uk.com', 'domainid' => 7, 'userid' => 5];
$g = centralnicepp_GetContactDetails($nb);
$check('M GetContactDetails -> no contacts message', isset($g['error']) && strpos($g['error'], 'no contact details') !== false, json_encode($g));
$p = person('Janos', 'Kovacs', 'm@example.com');
$r = centralnicepp_SaveContactDetails($nb + ['contactdetails' => ['Registrant' => $p, 'Admin' => $p, 'Tech' => $p]]);
$check('M SaveContactDetails -> message, nothing sent', isset($r['error']) && !$only($c->calls, 'ccreate') && !$only($c->calls, 'dupdate'), json_encode([$r, $c->calls]));
$r = centralnicepp_TransferSync($nb + $reg);
$check('M TransferSync completed, no contact takeover, only the lock', ($r['completed'] ?? false) && !$only($c->calls, 'ccreate') && $only($c->calls, 'dupdate') === ['dupdate nocon.uk.com: add status clientTransferProhibited'], json_encode([$r, $c->calls]));

// Scenario D in its own process (other settings).
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --only-d', $dExit);
if ($dExit !== 0) {
    $fail++;
}

echo $fail ? "$fail failed\n" : "all passed\n";
exit($fail ? 1 : 0);
