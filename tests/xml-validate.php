<?php
// Builds the module's EPP commands offline and validates them against CentralNic's EPP XSD bundle
// (Registrar Console download, not kept in this repository; epp.xsd imports all the others).
// Usage: php tests/xml-validate.php /path/to/epp-schemas   or   CENTRALNIC_XSD_DIR=/path/to/epp-schemas php tests/xml-validate.php
if (PHP_SAPI !== 'cli') {
    exit;
}
// Builds the module's EPP commands offline and validates them against the CentralNic XSD bundle.
$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

use CentralNicEpp\Epp\Client;
use CentralNicEpp\Epp\Connection;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppCheckDomainRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppContact;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppContactHandle;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppContactPostalInfo;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppCreateContactRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppCreateDomainRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppCreateHostRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppDnssecUpdateDomainRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppDomain;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppHost;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppLoginRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppRenewRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppRgpRestoreRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppSecdns;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppTransferRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateContactRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateDomainRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateHostRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppInfoDomainRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppInfoContactRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppDeleteDomainRequest;

$conn = new Connection();
$conn->setUsername('H1234567');
$conn->setPassword('Secret#123');
$xsdDir = $argv[1] ?? getenv('CENTRALNIC_XSD_DIR') ?: '';
$xsd = rtrim($xsdDir, '/') . '/epp.xsd';
if ($xsdDir === '' || !is_file($xsd)) {
    echo "SKIP  no XSD bundle: pass the folder with epp.xsd (from the Registrar Console) as argument or in CENTRALNIC_XSD_DIR\n";
    exit(0);
}

function finalize($conn, $req) {
    // what eppConnection::writeRequest does before writing
    foreach ((array) $conn->getDefaultNamespaces() as $id => $ns) { $req->addExtension($id, $ns); }
    if ($req->login) {
        $req->addUsername($conn->getUsername());
        $req->addPassword($conn->getPassword());
        $req->addVersion($conn->getVersion());
        $req->addLanguage($conn->getLanguage());
        $req->addServices($conn->getServices(), $conn->getExtensions());
    }
    if (!$req->hello) {
        $req->addNamespaces($conn->getServices());
        $req->addNamespaces($conn->getExtensions());
    }
    $req->formatOutput = false;
    return $req->saveXML(null, LIBXML_NOEMPTYTAG);
}

$cases = [];
$cases['login'] = new eppLoginRequest();

$postal = function ($org) { return new eppContactPostalInfo('Janos Kovacs', 'Budapest', 'HU', $org, ['Fo utca 1.', '2. em'], null, '1011', eppContact::TYPE_INT); };
$c = new eppContact($postal('Smith & Co Kft.'), 'a@example.com', '+36.301234567', null, Client::randomPassword());
$c->setId(Client::newContactId('WH'));
$cases['contact-create'] = new eppCreateContactRequest($c);

$p = $postal(null); $p->setOrganisationName('');
$cases['contact-update-clear-org'] = new eppUpdateContactRequest(new eppContactHandle('WH-ABCDEFGH'), null, null, new eppContact($p, 'b@example.com', null));

$cases['domain-check'] = new eppCheckDomainRequest(['example.xyz', 'example.uk.com']);

$d = new eppDomain('example.xyz', 'WH-AAAAAAAA');
$d->setPeriod(2);
$d->addContact(new eppContactHandle('WH-AAAAAAAA', 'admin'));
$d->addContact(new eppContactHandle('WH-BBBBBBBB', 'tech'));
$d->addHost(new eppHost('ns1.example.net'));
$d->setAuthorisationCode(Client::randomPassword());
$cases['domain-create'] = new eppCreateDomainRequest($d);

$d = new eppDomain('example.xyz'); $d->setPeriod(1);
$cases['domain-renew'] = new eppRenewRequest($d, '2027-01-10');

$d = new eppDomain('example.xyz'); $d->setAuthorisationCode(Client::randomPassword()); $d->setPeriod(1);
$cases['domain-transfer'] = new eppTransferRequest(eppTransferRequest::OPERATION_REQUEST, $d);
$cases['domain-transfer-query'] = new eppTransferRequest(eppTransferRequest::OPERATION_QUERY, new eppDomain('example.xyz'));

$cases['domain-restore'] = new eppRgpRestoreRequest(new eppDomain('example.xyz'));

$add = new eppDomain('example.xyz'); $add->addContact(new eppContactHandle('WH-CCCCCCCC', 'admin')); $add->addStatus(Client::status('clientTransferProhibited'));
$rem = new eppDomain('example.xyz'); $rem->addContact(new eppContactHandle('OLD-1', 'admin')); $rem->addContact(new eppContactHandle('OLD-2', 'billing'));
$chg = new eppDomain('example.xyz'); $chg->setRegistrant('WH-CCCCCCCC');
$cases['domain-update-contacts'] = new eppUpdateDomainRequest('example.xyz', $add, $rem, $chg);
$chg = new eppDomain('example.xyz'); $chg->setAuthorisationCode(Client::randomPassword());
$cases['domain-update-authinfo'] = new eppUpdateDomainRequest('example.xyz', null, null, $chg);

$ds = new eppSecdns(); $ds->setKeytag('12345'); $ds->setAlgorithm('13'); $ds->setDigestType('2'); $ds->setDigest(str_repeat('A1B2C3D4', 8));
$add = new eppDomain('example.xyz'); $add->addSecdns($ds);
$cases['domain-ds-add'] = new eppDnssecUpdateDomainRequest('example.xyz', $add, null);

$cases['host-create'] = new eppCreateHostRequest(new eppHost('ns1.example.xyz', ['192.0.2.1', '2001:db8::1']));
$cases['host-update'] = new eppUpdateHostRequest(new eppHost('ns1.example.xyz'), new eppHost('ns1.example.xyz', ['192.0.2.2']), new eppHost('ns1.example.xyz', ['192.0.2.1']), null);
$cases['domain-info'] = new eppInfoDomainRequest(new eppDomain('example.xyz'));
$cases['contact-info'] = new eppInfoContactRequest(new eppContactHandle('WH-AAAAAAAA'));
$cases['domain-delete'] = new eppDeleteDomainRequest(new eppDomain('example.xyz'));

$fail = 0;
libxml_use_internal_errors(true);
foreach ($cases as $name => $req) {
    $xml = finalize($conn, $req);
    $doc = new DOMDocument();
    $doc->loadXML($xml);
    if ($doc->schemaValidate($xsd)) {
        echo "VALID   $name\n";
    } else {
        $fail++;
        echo "INVALID $name\n";
        foreach (libxml_get_errors() as $e) { echo '   ', trim($e->message), "\n"; }
        echo '   ', $xml, "\n";
    }
    libxml_clear_errors();
}
echo $fail ? "$fail invalid\n" : "all valid\n";
exit($fail ? 1 : 0);
