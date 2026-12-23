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
use CentralNicEpp\Epp\Connection;
use CentralNicEpp\Epp\InfoContactResponse;
use CentralNicEpp\Epp\InfoDomainResponse;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppDomain;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppException;
use WHMCS\Database\Capsule;

/** A Connection without a socket: records what it is asked to do, and fails as told. */
class FakeConnection extends Connection
{
    public $log = []; public $fail = [];
    public function connect($hostname = null, $port = null) { $this->log[] = 'connect'; $this->connected = true; return true; }
    public function login($usecdata = false) { $this->log[] = 'login'; $this->loggedin = true; return true; }
    public function logout() { $this->log[] = 'logout'; $this->loggedin = false; return true; }
    public function disconnect() { $this->log[] = 'disconnect'; return parent::disconnect(); }
    public function request($eppRequest) {
        $name = (new ReflectionClass($eppRequest))->getShortName();
        $this->log[] = $name;
        if (isset($this->fail[$name])) throw $this->fail[$name];
        $r = new \CentralNicEpp\Vendor\Metaregistrar\EPP\eppResponse();
        $r->loadXML('<?xml version="1.0"?><epp xmlns="urn:ietf:params:xml:ns:epp-1.0"><response><result code="1000"><msg>ok</msg></result></response></epp>');
        return $r;
    }
}

/** The library's own request handling, on an answer that is not XML. */
class UnreadableConnection extends Connection
{
    public $unreadable;
    public function __construct(string $command) { parent::__construct(); $this->unreadable = $command; }
    public function connect($hostname = null, $port = null) { return $this->connected = true; }
    public function login($usecdata = false) { return $this->unreadable === 'login' ? parent::login($usecdata) : $this->loggedin = true; }
    public function logout() { return true; }
    public function write($content) { return true; }
    public function read($nonBlocking = false) { return '<epp><respon'; }
}

class FakeClient extends Client {
    public $domains = []; public $contacts = []; public $calls = []; public $seq = 0;
    public $transferError = null; public $transferQuery = null; public $loseRenewAnswer = false; public $renewError = null; public $infoErrorAfterRenew = null; private $infoError = null;
    /** @var FakeConnection[] connections opened by commands this class does not fake (hostInfo(), hello()) */
    public $connections = []; public $nextFail = []; public $nextConnection = null;
    public $updateError = null; public $contactUpdateError = null;
    public function __construct(string $username = 'H1234567') { parent::__construct(['username' => $username, 'password' => 'x']); }
    protected function newConnection(): Connection { if ($c = $this->nextConnection) { $this->nextConnection = null; return $c; } $c = new FakeConnection(); $c->fail = $this->nextFail; $this->nextFail = []; return $this->connections[] = $c; }
    private function xml($inner, $ext = '') { return '<?xml version="1.0"?><epp xmlns="urn:ietf:params:xml:ns:epp-1.0"><response><result code="1000"><msg>ok</msg></result><resData>' . $inner . '</resData>' . ($ext ? "<extension>$ext</extension>" : '') . '<trID><svTRID>x</svTRID></trID></response></epp>'; }
    private function load($class, $xml) { $r = new $class(); $r->loadXML($xml); $r->setXpath(['urn:ietf:params:xml:ns:domain-1.0' => 'domain', 'urn:ietf:params:xml:ns:contact-1.0' => 'contact', 'urn:ietf:params:xml:ns:host-1.0' => 'host']); $r->setXpath(['urn:ietf:params:xml:ns:secDNS-1.1' => 'secDNS', 'urn:ietf:params:xml:ns:rgp-1.0' => 'rgp']); return $r; }
    public function domainInfo(string $domain, ?string $authInfo = null): InfoDomainResponse {
        $this->calls[] = "info $domain";
        if ($this->infoError) { $e = $this->infoError; $this->infoError = null; throw $e; }
        if ($this->authErrors) throw new eppException('Authorization error', 2201);
        if (!isset($this->domains[$domain])) throw new eppException('Object does not exist', 2303);
        $d = $this->domains[$domain];
        // As on OT&E: a wrong auth code is refused on our own domains too, a missing one is not.
        if ($authInfo !== null && isset($d['pw']) && $authInfo !== $d['pw']) throw new eppException('Error 2202: Invalid authorisation code.', 2202);
        $c = ''; foreach ($d['contacts'] as $t => $ids) foreach ($ids as $id) $c .= "<domain:contact type=\"$t\">$id</domain:contact>";
        $s = ''; foreach ($d['status'] ?? ['ok'] as $st) $s .= "<domain:status s=\"$st\"/>";
        $rgp = ''; foreach ($d['rgp'] ?? [] as $st) $rgp .= "<rgp:rgpStatus s=\"$st\"/>";
        return $this->load(InfoDomainResponse::class, $this->xml("<domain:infData xmlns:domain=\"urn:ietf:params:xml:ns:domain-1.0\"><domain:name>$domain</domain:name>$s" . ($d['registrant'] !== '' ? "<domain:registrant>{$d['registrant']}</domain:registrant>" : '') . "$c<domain:clID>{$d['clID']}</domain:clID><domain:crDate>" . ($d['crDate'] ?? '2020-01-01T00:00:00.0Z') . "</domain:crDate><domain:exDate>{$d['exDate']}T23:59:59.0Z</domain:exDate>" . (isset($d['trDate']) ? "<domain:trDate>{$d['trDate']}</domain:trDate>" : '') . '</domain:infData>',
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
    public function contactUpdate(string $id, array $data) { $this->calls[] = "cupdate $id"; if ($this->contactUpdateError) throw $this->contactUpdateError; $this->contacts[strtoupper($id)] = $data + ['clID' => 'H1234567']; }
    public function domainUpdate(string $domain, ?eppDomain $add = null, ?eppDomain $remove = null, ?eppDomain $change = null) {
        if ($this->updateError) throw $this->updateError;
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
        if ($this->transferError) throw $this->transferError;
        if ($this->transferResult === 1000) $this->domains[$domain]['clID'] = 'H1234567'; else $this->domains[$domain]['status'] = ['pendingTransfer'];
        return $this->load(\CentralNicEpp\Vendor\Metaregistrar\EPP\eppTransferResponse::class, str_replace('code="1000"', 'code="' . $this->transferResult . '"', $this->xml('')));
    }
    /** $transferQuery: [status, requesting registrar], null: 2301 */
    public function domainTransferQuery(string $domain, ?string $authInfo = null): \CentralNicEpp\Vendor\Metaregistrar\EPP\eppTransferResponse {
        $this->calls[] = "tquery $domain";
        if (!$this->transferQuery) throw new eppException('Object not pending transfer', 2301);
        [$status, $by] = $this->transferQuery;
        return $this->load(\CentralNicEpp\Vendor\Metaregistrar\EPP\eppTransferResponse::class, $this->xml("<domain:trnData xmlns:domain=\"urn:ietf:params:xml:ns:domain-1.0\"><domain:name>$domain</domain:name><domain:trStatus>$status</domain:trStatus><domain:reID>$by</domain:reID></domain:trnData>"));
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
    public function domainRenew(string $domain, string $currentExpiry, int $years) {
        $this->calls[] = "drenew $domain $currentExpiry $years";
        $this->infoError = $this->infoErrorAfterRenew;
        if ($this->renewError) throw $this->renewError;
        $this->domains[$domain]['exDate'] = date('Y-m-d', strtotime("$currentExpiry +$years years"));
        if ($this->loseRenewAnswer) throw new eppException('Empty XML document when receiving data!');
    }
    public function domainRestore(string $domain) { $this->calls[] = "drestore $domain"; unset($this->domains[$domain]['rgp'], $this->domains[$domain]['status']); }
}

function person($first, $last, $email, $city = 'Budapest') { return ['First Name' => $first, 'Last Name' => $last, 'Company Name' => '', 'Email Address' => $email, 'Address 1' => 'Fo utca 1', 'Address 2' => '', 'City' => $city, 'State' => '', 'Postcode' => '1011', 'Country' => 'HU', 'Phone Number' => '+36.301234567']; }
function cdata($first, $last, $email, $city = 'Budapest') { return centralnicepp_contactDataFromDetails(person($first, $last, $email, $city)); }
function owned($id, $userid, $email, $domain = null) { Capsule::$data['mod_centralnicepp_contacts'][] = ['EPPid' => $id, 'email' => $email, 'name' => 'x', 'userid' => $userid, 'domain' => $domain]; }
function row($id, $userid, $domain, $status = 'Active') { return ['id' => $id, 'userid' => $userid, 'domain' => $domain, 'registrar' => 'centralnicepp', 'status' => $status]; }

$fail = 0;
$check = function ($name, $cond, $info = '') use (&$fail) { if ($cond) echo "OK    $name\n"; else { $fail++; echo "FAIL  $name $info\n"; } };
$fresh = function (array $settings = []) {
    Capsule::$data = ['tblregistrars' => [], 'mod_centralnicepp_contacts' => [], 'tbldomains' => []];
    foreach ($settings + ['TestMode' => '', 'ClientCert' => '/x', 'TechContact' => '', 'ContactPrefix' => 'WH'] as $k => $v) Capsule::$data['tblregistrars'][] = ['registrar' => 'centralnicepp', 'setting' => $k, 'value' => $v];
    $c = new FakeClient(); centralnicepp_epp($c); return $c;
};
$onlyD = in_array('--only-d', $argv, true);
$base = ['sld' => 'example', 'tld' => 'xyz', 'domainid' => 7, 'regperiod' => 1, 'userid' => 5];
$only = function (array $calls, string $prefix) { return array_values(array_filter($calls, function ($c) use ($prefix) { return strpos($c, $prefix) === 0; })); };

if ($onlyD) {
// D: configured registrar tech contact is never changed (an id of digits only is an int as an array key)
$c = $fresh(['TechContact' => '1234567']);
$c->contacts['WH-X'] = cdata('Janos', 'Kovacs', 'd1@example.com') + ['clID' => 'H1234567'];
owned('WH-X', 5, 'd1@example.com');
$c->contacts['1234567'] = cdata('Host', 'Master', 'noc@registrar.example') + ['clID' => 'H1234567'];
$c->domains['example.xyz'] = ['registrant' => 'WH-X', 'contacts' => ['admin' => ['WH-X'], 'tech' => ['1234567']], 'clID' => 'H1234567', 'exDate' => '2027-01-10'];
$p = person('Janos', 'Kovacs', 'd1@example.com', 'Szeged');
$r = centralnicepp_SaveContactDetails($base + ['contactdetails' => ['Registrant' => $p, 'Admin' => $p, 'Tech' => person('Evil', 'Change', 'x@example.com')]]);
$check('D tech kept, WH-X updated', ($r['success'] ?? false) && $only($c->calls, 'cupdate') === ['cupdate WH-X'] && !$only($c->calls, 'dupdate') && $c->contacts['1234567']['email'] === 'noc@registrar.example', json_encode([$r, $c->calls]));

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

// B2: another name or organisation in every role -> another contact on this domain only
$own = function (string $email, array $domain = []) use ($fresh) {
    $c = $fresh();
    $c->contacts['WH-X'] = cdata('Janos', 'Kovacs', $email) + ['clID' => 'H1234567'];
    owned('WH-X', 5, $email, 'example.xyz');
    Capsule::$data['tbldomains'] = [row(7, 5, 'example.xyz')];
    $c->domains['example.xyz'] = $domain + ['registrant' => 'WH-X', 'contacts' => ['admin' => ['WH-X'], 'tech' => ['WH-X']], 'clID' => 'H1234567', 'exDate' => '2027-01-10'];
    $c->domains['second.xyz'] = $c->domains['example.xyz'];
    return $c;
};
foreach (['name' => person('Anna', 'Nagy', 'b3@example.com'), 'organisation' => ['Company Name' => 'Firma Kft.'] + person('Janos', 'Kovacs', 'b4@example.com')] as $label => $p) {
    $c = $own('b2@example.com');
    $r = centralnicepp_SaveContactDetails($base + ['contactdetails' => ['Registrant' => $p, 'Admin' => $p, 'Tech' => $p]]);
    $d = $c->domains['example.xyz'];
    $check("B2 other $label -> new contact, the old one and the other domain untouched", ($r['success'] ?? false) && !$only($c->calls, 'cupdate') && $d['registrant'] === 'NEW-1' && $d['contacts'] == ['admin' => ['NEW-1'], 'tech' => ['NEW-1']]
        && $c->domains['second.xyz']['registrant'] === 'WH-X' && $c->contacts['WH-X']['name'] === 'Janos Kovacs', json_encode([$r, $d, $c->calls]));
}
$c = $own('b5@example.com');
$p = person('JANOS', 'Kovacs', 'b5@example.com', 'Szeged');
$r = centralnicepp_SaveContactDetails($base + ['contactdetails' => ['Registrant' => $p, 'Admin' => $p, 'Tech' => $p]]);
$check('B2 address only -> in place, the name as the registry has it', ($r['success'] ?? false) && $only($c->calls, 'cupdate') === ['cupdate WH-X'] && !$only($c->calls, 'ccreate') && $c->contacts['WH-X']['name'] === 'Janos Kovacs' && $c->contacts['WH-X']['city'] === 'Szeged', json_encode([$r, $c->contacts, $c->calls]));

// B3: a domain moved to another WHMCS client keeps the contact -> the previous client cannot edit it
$p = person('Janos', 'Kovacs', 'b6@example.com', 'Pecs');
$save = ['sld' => 'second', 'domainid' => 8] + $base + ['contactdetails' => ['Registrant' => $p, 'Admin' => $p, 'Tech' => $p]];
$c = $own('b6@example.com');
Capsule::$data['tbldomains'] = [row(7, 6, 'example.xyz'), row(8, 5, 'second.xyz')];
$r = centralnicepp_SaveContactDetails($save);
$check('B3 contact created for a domain that was moved -> new contact', ($r['success'] ?? false) && !$only($c->calls, 'cupdate') && $c->domains['second.xyz']['registrant'] === 'NEW-1', json_encode([$r, $c->calls]));
$c = $own('b7@example.com');
Capsule::$data['tbldomains'] = [row(7, 5, 'example.xyz'), row(9, 6, 'second.xyz')];
centralnicepp_Sync($base);
$check('B3 Sync of the owner\'s domain -> owner kept', centralnicepp_contactOwner('WH-X') === 5);
centralnicepp_Sync(['sld' => 'second', 'domainid' => 9, 'userid' => 6] + $base);
$check('B3 Sync of the moved domain -> contact shared', centralnicepp_contactOwner('WH-X') === 0);

// B4: a contact about to be updated is not reused for another role that wants its present data
$c = $own('b8@example.com', ['registrant' => 'OLD-R', 'contacts' => ['admin' => ['WH-X']]]);
$r = centralnicepp_SaveContactDetails($base + ['contactdetails' => ['Registrant' => person('Janos', 'Kovacs', 'b8@example.com'), 'Admin' => person('Janos', 'Kovacs', 'b8@example.com', 'Eger')]]);
$check('B4 the registrant gets a contact with the entered address', ($r['success'] ?? false) && $c->domains['example.xyz']['registrant'] === 'NEW-1' && $c->contacts['NEW-1']['city'] === 'Budapest' && $c->contacts['WH-X']['city'] === 'Eger', json_encode([$r, $c->calls]));

// B5: a save that fails half-way: what is left behind, and the retry
$refused = new eppException('Object status prohibits operation', 2304);
$p = person('Anna', 'Nagy', 'b9@example.com');
$save = $base + ['contactdetails' => ['Registrant' => $p, 'Admin' => $p, 'Tech' => $p]];
$c = $own('b9-old@example.com');
$before = $c->domains['example.xyz'];
$c->updateError = $refused;
$r = centralnicepp_SaveContactDetails($save);
$check('B5 domain:update refused -> error, domain unchanged, the new contact is recorded for the client', isset($r['error']) && $c->domains['example.xyz'] === $before && count($only($c->calls, 'ccreate')) === 1 && centralnicepp_contactOwner('NEW-1') === 5, json_encode([$r, $c->calls]));
$c->updateError = null;
$r = centralnicepp_SaveContactDetails($save);
$check('B5 ... and the retry uses that contact', ($r['success'] ?? false) && $c->domains['example.xyz']['registrant'] === 'NEW-1' && count($only($c->calls, 'ccreate')) === 1, json_encode([$r, $c->calls]));
$c = $own('b10-old@example.com');
$p = person('Anna', 'Nagy', 'b10@example.com');
$c->contacts['WH-Y'] = cdata('Anna', 'Nagy', 'b10@example.com') + ['clID' => 'H1234567'];
owned('WH-Y', 5, 'b10@example.com', 'example.xyz');
$r = centralnicepp_SaveContactDetails($base + ['contactdetails' => ['Registrant' => $p, 'Admin' => $p, 'Tech' => $p]]);
$check('B5 ... in a later request too (found in the contacts table)', ($r['success'] ?? false) && $c->domains['example.xyz']['registrant'] === 'WH-Y' && !$only($c->calls, 'ccreate'), json_encode([$r, $c->calls]));
$c = $own('b11@example.com', ['registrant' => 'OLD-R']);
$c->contactUpdateError = $refused;
$moved = person('Janos', 'Kovacs', 'b11@example.com', 'Eger');
$save = $base + ['contactdetails' => ['Registrant' => person('Anna', 'Nagy', 'b11-new@example.com'), 'Admin' => $moved, 'Tech' => $moved]];
$r = centralnicepp_SaveContactDetails($save);
$check('B5 contact:update refused after the domain:update -> error, the registrant is changed already', isset($r['error']) && $c->domains['example.xyz']['registrant'] === 'NEW-1' && $c->contacts['WH-X']['city'] === 'Budapest', json_encode([$r, $c->calls]));
$c->contactUpdateError = null;
$c->calls = [];
$r = centralnicepp_SaveContactDetails($save);
$check('B5 ... and the retry sends only the missing contact:update', ($r['success'] ?? false) && !preg_grep('/^(ccreate|dupdate)/', $c->calls) && $only($c->calls, 'cupdate') === ['cupdate WH-X'] && $c->contacts['WH-X']['city'] === 'Eger', json_encode([$r, $c->calls]));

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

// U: renewal, with the WHMCS expiry date as the reference. The dates are in the future whenever this runs.
$y = (int) gmdate('Y') + 1;
$next = ($y + 1) . '-01-10';
$renew = function (string $registry, string $stored, array $domain = []) use ($fresh) {
    $c = $fresh();
    $c->domains['example.xyz'] = $domain + ['registrant' => 'WH-X', 'contacts' => [], 'clID' => 'H1234567', 'exDate' => $registry];
    Capsule::$data['tbldomains'] = [['expirydate' => $stored] + row(7, 5, 'example.xyz')];
    return $c;
};
$lost = new eppException('Empty XML document when receiving data!');
$c = $renew("$y-01-10", "$y-01-08");
$c->loseRenewAnswer = true;
$r = centralnicepp_RenewDomain($base);
$check('U answer lost, the expiry date has moved -> success, sent once', ($r['success'] ?? false) && !isset($r['error']) && $c->calls === ['info example.xyz', "drenew example.xyz $y-01-10 1", 'info example.xyz'], json_encode([$r, $c->calls]));
$c = $renew("$y-01-10", "$y-01-10");
$c->renewError = $lost;
$r = centralnicepp_RenewDomain($base);
$check('U no answer, the expiry date has not moved -> error with a warning, not repeated', strpos($r['error'] ?? '', 'No answer from CentralNic') === 0 && strpos($r['error'], 'before retrying') !== false && !isset($r['success']) && count($only($c->calls, 'drenew')) === 1, json_encode([$r, $c->calls]));
$c->renewError = null;
$check('U ... and the retry renews', (centralnicepp_RenewDomain($base)['success'] ?? false) && count($only($c->calls, 'drenew')) === 2, json_encode($c->calls));
$c = $renew("$y-01-10", "$y-01-10");
$c->renewError = new eppException('Object status prohibits operation', 2304);
$r = centralnicepp_RenewDomain($base);
$check('U EPP error -> the error, no second domain:info', isset($r['error']) && !isset($r['success']) && $c->calls === ['info example.xyz', "drenew example.xyz $y-01-10 1"], json_encode([$r, $c->calls]));
$c = $renew("$y-01-10", "$y-01-08");
$c->loseRenewAnswer = true;
$c->infoErrorAfterRenew = $lost;
$r1 = centralnicepp_RenewDomain($base);
$c->loseRenewAnswer = false;
$c->infoErrorAfterRenew = null;
$r2 = centralnicepp_RenewDomain($base);
$check('U answer lost and CentralNic cannot be asked -> error says so; retry not renewed again, message says what to do', isset($r2['error']) && strpos($r1['error'] ?? '', 'unknown whether') !== false && $only($c->calls, 'drenew') === ["drenew example.xyz $y-01-10 1"] && strpos($r2['error'], 'Correct the expiry date in WHMCS') !== false, json_encode([$r1, $r2, $c->calls]));
// The domain sync moves the WHMCS date, and WHMCS keeps the failed renewal in its module queue with a retry button.
Capsule::$data['tbldomains'][0]['expirydate'] = $next;
$r = centralnicepp_RenewDomain($base);
$check('U retry after the sync -> still not renewed again', strpos($r['error'] ?? '', 'No renewal was sent') === 0 && count($only($c->calls, 'drenew')) === 1, json_encode([$r, $c->calls]));
$r = centralnicepp_RenewDomain($base);
$check('U ... told once, a renewal after that is sent', ($r['success'] ?? false) && array_slice($only($c->calls, 'drenew'), -1) === ["drenew example.xyz $next 1"], json_encode([$r, $c->calls]));
$check('U ... and nothing is left behind', !array_filter(Capsule::$data['tbldomains_extra'] ?? []), json_encode(Capsule::$data));
$c = $renew("$y-01-10", "$y-01-10");
$c->renewError = $lost;
centralnicepp_RenewDomain($base);
$check('U lost renewal remembered with the date before it', count(Capsule::$data['tbldomains_extra']) === 1 && strpos(reset(Capsule::$data['tbldomains_extra'])['value'], "$y-01-10") !== false, json_encode(Capsule::$data));
$c->domains['example.xyz']['exDate'] = Capsule::$data['tbldomains'][0]['expirydate'] = $next;
$key = array_key_first(Capsule::$data['tbldomains_extra']);
Capsule::$data['tbldomains_extra'][$key]['value'] = json_encode(['time' => time() - 31 * 86400] + json_decode(Capsule::$data['tbldomains_extra'][$key]['value'], true));
$c->renewError = null;
$check('U a lost renewal of more than 30 days ago does not stop the next one', (centralnicepp_RenewDomain($base)['success'] ?? false), json_encode($c->calls));
// Not done, renewed by the retry, and paid for once more within the 30 days.
$c = $renew("$y-01-10", "$y-01-10");
$c->renewError = $lost;
centralnicepp_RenewDomain($base);
$c->renewError = null;
centralnicepp_RenewDomain($base);
Capsule::$data['tbldomains'][0]['expirydate'] = $next;
$r = centralnicepp_RenewDomain($base);
$check('U lost renewal made up for by the retry -> a further one is not stopped', ($r['success'] ?? false) && count($only($c->calls, 'drenew')) === 3, json_encode([$r, $c->calls]));
$c = $renew("$y-01-10", '0000-00-00');
$check('U no WHMCS date -> renewed as before', (centralnicepp_RenewDomain($base)['success'] ?? false) && count($only($c->calls, 'drenew')) === 1);
$c = $renew("$y-01-10", "$y-01-10", ['rgp' => ['redemptionPeriod'], 'status' => ['pendingDelete']]);
$c->loseRenewAnswer = true;
centralnicepp_RenewDomain($base);
$c->loseRenewAnswer = false;
$r = centralnicepp_RenewDomain($base);
$check('U redemption: restored, renewed once, retry refused', isset($r['error']) && $only($c->calls, 'drestore') === ['drestore example.xyz'] && $only($c->calls, 'drenew') === ["drenew example.xyz $y-01-10 1"], json_encode([$r, $c->calls]));
$c = $renew("$y-01-10", "$y-01-10");
$check('U restored earlier, renewal not sent then -> renewed now', (centralnicepp_RenewDomain($base)['success'] ?? false) && !$only($c->calls, 'drestore') && count($only($c->calls, 'drenew')) === 1);

// An expiry date that has passed is not that of a lost renewal, however old the WHMCS date is: the restore is
// charged, and without the renewal the domain is deleted again.
$expired = gmdate('Y-m-d', time() - 10 * 86400);
$c = $renew($expired, gmdate('Y-m-d', strtotime("$expired -1 year")), ['rgp' => ['redemptionPeriod'], 'status' => ['pendingDelete']]);
$r = centralnicepp_RenewDomain($base);
$check('U expired and a year behind in WHMCS -> restored and renewed', ($r['success'] ?? false) && $only($c->calls, 'drestore') && $only($c->calls, 'drenew') === ["drenew example.xyz $expired 1"], json_encode([$r, $c->calls]));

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

// H3: WHMCS stores client data HTML-encoded and decodes it for the registrar functions only, not for GetClientsDetails;
// an order may name another contact of the client as the registrant, as RegisterDomain and TransferDomain get it
$sync = function (array $details) use ($fresh) {
    $c = $fresh();
    $c->contacts['OLD-R'] = cdata('X', 'Y', 'old@example.com') + ['clID' => 'H999'];
    $c->domains['moved.xyz'] = ['registrant' => 'OLD-R', 'contacts' => ['admin' => ['OLD-R'], 'tech' => ['OLD-T']], 'clID' => 'H1234567', 'exDate' => '2028-03-01'];
    Capsule::$data['tbldomains'] = [['orderid' => 3] + row(8, 5, 'moved.xyz', 'Pending Transfer')];
    Capsule::$data['tblorders'] = [['id' => 3, 'contactid' => 0]];
    $GLOBALS['localapi']['GetClientsDetails'][5]['client'] = $details + $GLOBALS['localapi']['GetClientsDetails'][5]['client'];
    return $c;
};
$c = $sync(['firstname' => 'Pat', 'lastname' => 'O&#039;Brien', 'companyname' => 'Smith &amp; Sons', 'address1' => '1 &quot;A&quot; Street', 'state' => 'California', 'statecode' => 'CA']);
centralnicepp_TransferSync(['domainid' => 8, 'sld' => 'moved', 'tld' => 'xyz']);
$new = $c->contacts[$c->domains['moved.xyz']['registrant']];
$check('H3 HTML-encoded client data -> decoded', $new['name'] === "Pat O'Brien" && $new['org'] === 'Smith & Sons' && $new['streets'] === ['1 "A" Street'] && $new['sp'] === 'CA', json_encode($new));
$c = $sync([]);
Capsule::$data['tblorders'][0]['contactid'] = 11;
$GLOBALS['clientsdetails'] = ['5:11' => ['firstname' => 'Zoe', 'lastname' => 'Other', 'email' => 'zoe@example.com', 'companyname' => 'Other &amp; Co'] + $GLOBALS['localapi']['GetClientsDetails'][5]['client']];
centralnicepp_TransferSync(['domainid' => 8, 'sld' => 'moved', 'tld' => 'xyz']);
$new = $c->contacts[$c->domains['moved.xyz']['registrant']];
$check('H3 the registrant contact of the order is used', $new['name'] === 'Zoe Other' && $new['org'] === 'Other & Co' && $new['email'] === 'zoe@example.com', json_encode($new));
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

// T2: a failed transfer request that went through all the same -> success; anything else stays an error
$foreign = ['registrant' => 'OLD-R', 'contacts' => ['admin' => ['OLD-R'], 'tech' => ['OLD-T']], 'clID' => 'H999', 'exDate' => '2028-03-01', 'pw' => 'Auth1'];
$ours = ['clID' => 'H1234567'] + $foreign;
$ago = function ($days) { return gmdate('Y-m-d\TH:i:s.0\Z', time() - $days * 86400); };
$pendingError = new eppException('Object pending transfer', 2300);
$byUs = ['pending', 'H1234567'];
$tr = ['sld' => 'moved', 'domainid' => 20, 'eppcode' => 'Auth1'] + $reg;
foreach ([
    'answer lost, ours since' => [$lost, ['trDate' => $ago(0)] + $ours, null, null, true],
    'answer lost, pending by us' => [$lost, $foreign, $byUs, null, true],
    'answer lost, nothing pending' => [$lost, $foreign, null, null, false],
    'answer lost, rejected since' => [$lost, $foreign, ['clientRejected', 'H1234567'], null, false],
    'retry (2300), pending by us' => [$pendingError, $foreign, $byUs, null, true],
    'retry (2300), domain:info refused, pending by us' => [$pendingError, null, $byUs, null, true],
    '2300, pending by another registrar' => [$pendingError, $foreign, ['pending', 'H555'], null, false],
    'no connection, ours for long' => [new RuntimeException('Could not connect'), ['trDate' => $ago(60)] + $ours, null, null, false],
    '2106, ours, never transferred' => [new eppException('Not eligible for transfer', 2106), $ours, null, null, false],
    '2202 wrong auth code, ours' => [new eppException('Invalid authorization information', 2202), ['trDate' => $ago(0)] + $ours, null, null, false],
    'answer lost, ours since, auth code changed by the transfer' => [$lost, ['trDate' => $ago(0), 'pw' => 'Other1'] + $ours, null, null, true],
    'login refused (2502), ours since 3 days' => [new eppException('Session limit exceeded', 2502), ['trDate' => $ago(3)] + $ours, null, null, false],
    'answer lost, ours since before the request' => [$lost, ['trDate' => $ago(0.01)] + $ours, null, null, false],
    'no connection, ours since 3 days' => [new RuntimeException('Could not connect'), ['trDate' => $ago(3)] + $ours, null, null, false],
    '2304 already the sponsor, ours since 3 days' => [new eppException('You are already the sponsor for this domain', 2304), ['trDate' => $ago(3)] + $ours, null, null, true],
    'answer lost, pending by us, wrong auth code' => [$lost, ['pw' => 'Other1'] + $foreign, $byUs, null, false],
    'answer lost, ours, but another client holds it' => [$lost, ['trDate' => $ago(0)] + $ours, null, row(40, 6, 'moved.xyz'), false],
    '2106, ours since, by another client\'s pending order' => [new eppException('Not eligible for transfer', 2106), ['trDate' => $ago(0.05)] + $ours, null, row(40, 6, 'moved.xyz', 'Pending'), false],
] as $label => [$error, $state, $query, $row, $wantOk]) {
    $c = $fresh();
    $c->transferError = $error;
    $c->transferQuery = $query;
    $c->authErrors = $state === null;
    $c->domains['moved.xyz'] = $state ?? $foreign;
    Capsule::$data['tbldomains'] = array_values(array_filter([row(20, 5, 'moved.xyz', 'Pending Transfer'), $row]));
    $r = centralnicepp_TransferDomain($tr);
    $finished = $c->domains['moved.xyz']['registrant'] !== 'OLD-R';
    $check("T2 $label -> " . ($wantOk ? 'success' : 'error'), ($wantOk ? $r === ['success' => true] : (Client::isTransportError($error)
            ? strpos($r['error'] ?? '', 'No answer from CentralNic to the transfer request') === 0 && !isset($r['success']) : $r === ['error' => $error->getMessage()]))
        && count($only($c->calls, 'dtransfer')) === 1 && $finished === ($wantOk && ($state['clID'] ?? '') === 'H1234567'), json_encode([$r, $c->calls]));
}

// T3: TransferSync never takes over a domain that another live row or client holds
$c = $fresh();
$c->domains['moved.xyz'] = $ours;
Capsule::$data['tbldomains'] = [row(20, 5, 'moved.xyz', 'Pending Transfer'), row(40, 6, 'moved.xyz')];
$r = centralnicepp_TransferSync($tr);
$check('T3 another client holds the domain -> error, nothing changed', isset($r['error']) && !isset($r['completed']) && !preg_grep('/^(dupdate|ccreate|cupdate)/', $c->calls), json_encode([$r, $c->calls]));
Capsule::$data['tbldomains'][1]['status'] = 'Cancelled';
$check('T3 the other row is not live -> completed', centralnicepp_TransferSync($tr)['completed'] ?? false);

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

// I2: the registrar of our own recorded contact tells a wrong EPP username from a real transfer
foreach (['H1234567' => 'error', 'H999' => 'transferredAway'] as $registrar => $want) {
    $fresh();
    $c = new FakeClient('H777');
    centralnicepp_epp($c);
    $c->contacts['WH-X'] = cdata('Janos', 'Kovacs', 'i@example.com') + ['clID' => 'H1234567'];
    owned('WH-X', 5, 'i@example.com');
    $c->domains['example.xyz'] = ['registrant' => 'WH-X', 'contacts' => [], 'clID' => $registrar, 'exDate' => '2027-01-10'];
    $r = centralnicepp_Sync($base);
    $check("I2 domain at $registrar, our contact at H1234567 -> $want", isset($r[$want]) && count($r) === 1, json_encode($r));
}

// K: keepalive and transport failures of the session (Client::connection(), Client::request())
$idle = function (Client $c) { Closure::bind(function () { $this->lastActivity = time() - self::KEEPALIVE_SECONDS - 60; }, $c, Client::class)(); };
$c = new FakeClient();
$c->hostInfo('ns1.example.net');
$check('K one read per command, no upstream retries', $c->connections[0]->getRetry() === 0 && $c->connections[0]->getTimeout() === 30);
$idle($c);
$c->hostInfo('ns1.example.net');
$c->hostInfo('ns1.example.net');
$check('K idle session -> exactly one hello', count($c->connections) === 1 && $c->connections[0]->log === ['connect', 'login', 'eppInfoHostRequest', 'eppHelloRequest', 'eppInfoHostRequest', 'eppInfoHostRequest'], json_encode($c->connections[0]->log));
$idle($c);
$c->connections[0]->log = [];
$c->connections[0]->fail = ['eppHelloRequest' => new eppException('Unexpected closed connection by remote host...')];
$r = $c->hostInfo('ns1.example.net');
$check('K failed hello -> dropped without logout, command runs on a new connection', $r->getResultCode() == 1000 && $c->connections[0]->log === ['eppHelloRequest', 'disconnect']
    && count($c->connections) === 2 && $c->connections[1]->log === ['connect', 'login', 'eppInfoHostRequest'], json_encode([$c->connections[0]->log, $c->connections[1]->log ?? null]));
foreach (['timeout' => [new eppException('Empty XML document when receiving data!'), 2], 'server closing (2500)' => [new eppException('Command failed; server closing connection', 2500), 2], 'EPP error (2303)' => [new eppException('Object does not exist', 2303), 1]] as $label => [$error, $connections]) {
    $c = new FakeClient();
    $c->nextFail = ['eppInfoHostRequest' => $error];
    $thrown = null;
    try { $c->hostInfo('ns1.example.net'); } catch (eppException $e) { $thrown = $e; }
    $c->connections[0]->fail = [];
    $c->hostInfo('ns1.example.net');
    $dropped = $connections === 2;
    $check("K $label -> " . ($dropped ? 'not repeated, next command on a new connection' : 'connection kept'), $thrown === $error && count($c->connections) === $connections
        && !in_array('logout', $c->connections[0]->log, true) && in_array('disconnect', $c->connections[0]->log, true) === $dropped
        && count(array_keys($c->connections[0]->log, 'eppInfoHostRequest', true)) === ($dropped ? 1 : 2), json_encode($c->connections[0]->log));
}

// An answer that is not XML, when other code of the process has turned libxml's internal errors on: the library
// fails with a TypeError, which the module functions (catch \Exception) would not catch.
// Off, the library's error handler throws, and stayed installed for the rest of the process.
$internal = libxml_use_internal_errors();
foreach ([['login', true], ['command', true], ['command', false]] as [$command, $on]) {
    libxml_use_internal_errors($on);
    $handler = set_error_handler(null);
    restore_error_handler();
    $c = new FakeClient();
    $c->nextConnection = new UnreadableConnection($command);
    $thrown = null;
    try { $c->hostInfo('ns1.example.net'); } catch (\Throwable $e) { $thrown = $e; }
    $after = set_error_handler(null);
    restore_error_handler();
    $check("K unreadable answer to the $command, libxml internal errors " . ($on ? 'on' : 'off') . ' -> error handler as before', $after === $handler);
    $r = $c->hostInfo('ns1.example.net');
    $check("K unreadable answer to the $command -> transport error as an \\Exception, next command on a new connection", $thrown instanceof \Exception && Client::isTransportError($thrown)
        && $r->getResultCode() == 1000 && count($c->connections) === 1, $thrown ? get_class($thrown) . ': ' . $thrown->getMessage() : 'nothing thrown');
}
libxml_clear_errors();
libxml_use_internal_errors($internal);

// O: management check (the command line is exempt, so the environment is passed in)
$allowed = function (int $id, string $sapi) { try { centralnicepp_assertClientMayManage(['domainid' => $id], $sapi); return true; } catch (InvalidArgumentException $e) { return false; } };
$fresh();
Capsule::$data['tbldomains'] = [row(1, 5, 'example.xyz'), row(2, 5, 'old.xyz', 'Cancelled'), row(3, 5, 'sold.xyz'), row(4, 6, 'sold.xyz')];
$check('O unknown environment -> checked', $allowed(1, 'fpm-fcgi') && !$allowed(2, 'fpm-fcgi') && !$allowed(3, 'fpm-fcgi') && !$allowed(99, 'fpm-fcgi'));
$check('O command line -> exempt', $allowed(2, 'cli'));
if (function_exists('idn_to_utf8')) {
    Capsule::$data['tbldomains'] = [row(1, 5, 'bücher.xyz'), row(2, 6, 'xn--bcher-kva.xyz')];
    $check('O a newer row in the other form of an IDN counts', !$allowed(1, 'fpm-fcgi') && $allowed(2, 'fpm-fcgi'));
}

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

// V: in the client area the renewal warnings are not replaced by "Please try again later" (CLIENTAREA stays
// defined from here on)
define('CLIENTAREA', true);
$c = $renew("$y-01-10", "$y-01-10");
$c->renewError = new RuntimeException('Could not connect to ssl://host with /path/client.key');
$r = centralnicepp_RenewDomain($base);
$check('V no answer -> the warning, without the connection details', strpos($r['error'] ?? '', 'before retrying') !== false && strpos($r['error'], '/path') === false, json_encode($r));
$renew($next, "$y-01-10");
$r = centralnicepp_RenewDomain($base);
$check('V already renewed -> the warning', strpos($r['error'] ?? '', 'Correct the expiry date in WHMCS') !== false, json_encode($r));
$check('V other failures stay generic', strpos(centralnicepp_error(new RuntimeException('secret path'))['error'], 'secret') === false);

// Scenario D in its own process (other settings).
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --only-d', $dExit);
if ($dExit !== 0) {
    $fail++;
}

echo $fail ? "$fail failed\n" : "all passed\n";
exit($fail ? 1 : 0);
