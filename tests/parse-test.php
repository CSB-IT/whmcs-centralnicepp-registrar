<?php
// Parses sample responses (CentralNic-style frames) and tests the helper functions.
// Usage: php tests/parse-test.php
if (PHP_SAPI !== 'cli') {
    exit;
}
$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
require $root . '/helpers.php';

use CentralNicEpp\Epp\Connection;
use CentralNicEpp\Epp\InfoDomainResponse;
use CentralNicEpp\Epp\InfoContactResponse;

$fail = 0;
$eq = function ($name, $got, $want) use (&$fail) {
    if ($got === $want) { echo "OK    $name\n"; } else { $fail++; echo "FAIL  $name: got " . var_export($got, true) . ', want ' . var_export($want, true) . "\n"; }
};
$conn = new Connection();
$load = function ($class, $xml) use ($conn) {
    $r = new $class();
    $r->loadXML($xml);
    $r->setXpath($conn->getServices());
    $r->setXpath($conn->getExtensions());
    return $r;
};

// domain:info with rgp + secDNS + contacts
$xml = '<?xml version="1.0"?><epp xmlns="urn:ietf:params:xml:ns:epp-1.0"><response><result code="1000"><msg>ok</msg></result>
<resData><domain:infData xmlns:domain="urn:ietf:params:xml:ns:domain-1.0"><domain:name>example.xyz</domain:name><domain:roid>D1-CNIC</domain:roid>
<domain:status s="clientTransferProhibited"/><domain:registrant>WH-AAAA</domain:registrant><domain:contact type="admin">WH-AAAA</domain:contact><domain:contact type="tech">WH-BBBB</domain:contact><domain:contact type="billing">OLD-1</domain:contact>
<domain:ns><domain:hostObj>NS1.Example.NET.</domain:hostObj><domain:hostObj>ns2.example.net</domain:hostObj></domain:ns>
<domain:clID>H1234567</domain:clID><domain:crDate>2020-01-10T15:13:41.0Z</domain:crDate><domain:exDate>2027-01-10T23:59:59.0Z</domain:exDate></domain:infData></resData>
<extension><rgp:infData xmlns:rgp="urn:ietf:params:xml:ns:rgp-1.0"><rgp:rgpStatus s="autoRenewPeriod"/></rgp:infData>
<secDNS:infData xmlns:secDNS="urn:ietf:params:xml:ns:secDNS-1.1"><secDNS:dsData><secDNS:keyTag>12345</secDNS:keyTag><secDNS:alg>13</secDNS:alg><secDNS:digestType>2</secDNS:digestType><secDNS:digest>AB12</secDNS:digest></secDNS:dsData></secDNS:infData></extension>
<trID><clTRID>a</clTRID><svTRID>b</svTRID></trID></response></epp>';
$info = $load(InfoDomainResponse::class, $xml);
$eq('statuses', $info->getStatusNames(), ['clientTransferProhibited']);
$eq('rgp', $info->getRgpStatuses(), ['autoRenewPeriod']);
$eq('not redemption', $info->isInRedemption(), false);
$eq('ns', $info->getNameserverNames(), ['ns1.example.net', 'ns2.example.net']);
$eq('contacts', $info->getContactIdsByType(), ['admin' => ['WH-AAAA'], 'tech' => ['WH-BBBB'], 'billing' => ['OLD-1']]);
$eq('ds', $info->getDsRecords(), [['keyTag' => '12345', 'alg' => '13', 'digestType' => '2', 'digest' => 'AB12']]);
$eq('clID', $info->getDomainClientId(), 'H1234567');
$eq('expiry date', centralnicepp_date($info->getDomainExpirationDate()), '2027-01-10');
$eq('registrant', $info->getDomainRegistrant(), 'WH-AAAA');

// contact:info with loc first, int second, status pendingDelete
$xml = '<?xml version="1.0"?><epp xmlns="urn:ietf:params:xml:ns:epp-1.0"><response><result code="1000"><msg>ok</msg></result>
<resData><contact:infData xmlns:contact="urn:ietf:params:xml:ns:contact-1.0"><contact:id>WH-AAAA</contact:id><contact:roid>C1-CNIC</contact:roid><contact:status s="pendingDelete"/>
<contact:postalInfo type="loc"><contact:name>Kovács János</contact:name><contact:addr><contact:street>Fő utca 1.</contact:street><contact:city>Budapest</contact:city><contact:cc>HU</contact:cc></contact:addr></contact:postalInfo>
<contact:postalInfo type="int"><contact:name>Kovacs Janos</contact:name><contact:org>Smith &amp; Co</contact:org><contact:addr><contact:street>Fo utca 1.</contact:street><contact:city>Budapest</contact:city><contact:pc>1011</contact:pc><contact:cc>HU</contact:cc></contact:addr></contact:postalInfo>
<contact:voice>+36.301234567</contact:voice><contact:email>a@example.com</contact:email><contact:clID>H1234567</contact:clID><contact:crID>H1234567</contact:crID><contact:crDate>2020-01-01T00:00:00.0Z</contact:crDate></contact:infData></resData>
<trID><clTRID>a</clTRID><svTRID>b</svTRID></trID></response></epp>';
$c = $load(InfoContactResponse::class, $xml);
$eq('int first name', $c->getDecodedName(), 'Kovacs Janos');
$eq('org decoded', $c->getDecodedCompanyname(), 'Smith & Co');
$eq('pendingDelete', $c->hasStatus('pendingDelete'), true);
$eq('streets', $c->getDecodedStreets(), ['Fo utca 1.']);

// helpers
$eq('ascii hu', centralnicepp_ascii('Kovács Ödön, Győr'), 'Kovacs Odon, Gyor');
$eq('ascii de', centralnicepp_ascii('Straße'), 'Strasse');
$eq('ascii plain', centralnicepp_ascii('Plain & Co'), 'Plain & Co');
$eq('phone ok', centralnicepp_phone('+36.301234567'), '+36.301234567');
$eq('phone spaces', centralnicepp_phone('+36.30 123 4567'), '+36.301234567');
$eq('phone bad', centralnicepp_phone('06301234567'), '');
$eq('idn', centralnicepp_asciiDomain('Árvíztűrő.XYZ'), idn_to_ascii('árvíztűrő.xyz', IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46));
$eq('idn forms', [centralnicepp_domainForms('xn--bcher-kva.xyz'), centralnicepp_domainForms('example.xyz')], [['xn--bcher-kva.xyz', 'bücher.xyz'], ['example.xyz']]);
foreach ([['2028-01-10', '2027-01-10', 1, true], ['2028-01-10', '2027-01-20', 1, true], ['2027-01-10', '2027-01-10', 1, false], ['2028-01-10', '2027-01-10', 2, false], ['2028-01-10', '0000-00-00', 1, false]] as [$registry, $stored, $years, $want]) {
    $eq("already renewed: $registry / $stored / $years", centralnicepp_alreadyRenewed($registry, $stored, $years), $want);
}
$data = centralnicepp_contactData('János', 'Kovács', 'Kovács Kft.', ['Fő utca 1.', ''], 'Győr', 'Győr-Moson-Sopron', '9021', 'UK', '+36.301234567', 'a@example.com');
$eq('contact data', $data, ['name' => 'Janos Kovacs', 'org' => 'Kovacs Kft.', 'streets' => ['Fo utca 1.'], 'city' => 'Gyor', 'sp' => 'Gyor-Moson-Sopron', 'pc' => '9021', 'cc' => 'GB', 'voice' => '+36.301234567', 'email' => 'a@example.com']);
$details = centralnicepp_contactDataFromDetails(['First Name' => 'A', 'Last Name' => 'B', 'Company Name' => '', 'Email Address' => 'x@y.hu', 'Address 1' => 'S 1', 'City' => 'C', 'Country' => 'hu', 'Phone Number' => '301234567', 'Phone Country Code' => '36']);
$eq('details phone', $details['voice'], '+36.301234567');
$eq('details cc', $details['cc'], 'HU');
$params = ['sld' => 'example', 'tld' => '.xyz', 'firstname' => 'Janos', 'lastname' => 'Kovacs', 'email' => 'a@b.hu', 'city' => 'Bp', 'countrycode' => 'HU', 'fullphonenumber' => '+36.1234567',
    'original' => ['firstname' => 'János', 'lastname' => 'Kovács'], 'adminemail' => ''];
$eq('admin null', centralnicepp_contactDataFromParams($params, 'admin'), null);
$eq('registrant name', centralnicepp_contactDataFromParams($params)['name'], 'Janos Kovacs');
$eq('domain name', centralnicepp_domainName($params), 'example.xyz');
$eq('ns parse', centralnicepp_nameserversFromParams(['ns1' => 'NS1.Example.com.', 'ns2' => 'ns1.example.com', 'ns3' => '']), ['ns1.example.com']);
$pw = CentralNicEpp\Epp\Client::randomPassword();
$eq('authInfo rules', strlen($pw) >= 16 && strlen($pw) <= 48 && preg_match('/[A-Z]/', $pw) && preg_match('/[a-z]/', $pw) && preg_match('/\d/', $pw) && preg_match('/[^A-Za-z0-9]/', $pw) ? true : false, true);
$eq('contact id', (bool) preg_match('/^WH-[A-Z2-9]{8}$/', CentralNicEpp\Epp\Client::newContactId('wh')), true);
$eq('contact id long prefix', strlen(CentralNicEpp\Epp\Client::newContactId('ABCDEFGHIJ')), 16);

// TLS context: server certificate always verified, client certificate passed
$o = CentralNicEpp\Epp\Client::sslContextOptions(['hostname' => 'ssl://epp.centralnic.com', 'certFile' => '/c.crt', 'keyFile' => '/c.key', 'certPassword' => 'pp']);
$eq('tls verify_peer', $o['ssl']['verify_peer'], true);
$eq('tls verify_peer_name', $o['ssl']['verify_peer_name'], true);
$eq('tls peer_name', $o['ssl']['peer_name'], 'epp.centralnic.com');
$eq('tls allow_self_signed', $o['ssl']['allow_self_signed'], false);
$eq('tls client cert', [$o['ssl']['local_cert'], $o['ssl']['local_pk'], $o['ssl']['passphrase']], ['/c.crt', '/c.key', 'pp']);
$eq('tls 1.2+', ($o['ssl']['crypto_method'] & STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT) !== 0 && ($o["ssl"]["crypto_method"] & STREAM_CRYPTO_METHOD_TLSv1_0_CLIENT) !== STREAM_CRYPTO_METHOD_TLSv1_0_CLIENT && ($o["ssl"]["crypto_method"] & STREAM_CRYPTO_METHOD_TLSv1_1_CLIENT) !== STREAM_CRYPTO_METHOD_TLSv1_1_CLIENT, true);
$rejected = function ($host) { try { CentralNicEpp\Epp\Client::peerName($host); return false; } catch (RuntimeException $e) { return true; } };
$eq('plain tcp host rejected', $rejected('tcp://epp.centralnic.com') && $rejected('epp.centralnic.com'), true);

// authInfo masking in the module log
$eq('authInfo values', CentralNicEpp\Epp\Client::authInfoValues('<domain:pw><![CDATA[Ab1#x]]></domain:pw> <contact:pw>Q&amp;w</contact:pw>'), ['Ab1#x', 'Q&w', 'Q&amp;w']);
$eq('no authInfo', CentralNicEpp\Epp\Client::authInfoValues('<domain:name>pw.xyz</domain:name>'), []);

// input the EPP library would not escape
$eq('postcode sanitised', centralnicepp_contactData('A', 'B', '', [], 'C', '', '1&b<evil/>;', 'HU', '', 'a@b.hu')['pc'], '1bevil');
$bad = function ($email) { try { centralnicepp_validateContactData(['name' => 'A', 'city' => 'C', 'cc' => 'HU', 'email' => $email], 'registrant'); return false; } catch (InvalidArgumentException $e) { return true; } };
$eq('email with & rejected', $bad('a&b@example.com') && $bad('not-an-email') && !$bad('a.b+c@example.com'), true);

echo $fail ? "$fail failed\n" : "all passed\n";
exit($fail ? 1 : 0);
