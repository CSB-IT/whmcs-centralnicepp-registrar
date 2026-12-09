<?php
$this->addExtension('sk-contact-ident', 'http://www.sk-nic.sk/xml/epp/sk-contact-ident-0.2');

include_once(__DIR__ . '/eppData/sknicEppContactPostalInfo.php');
include_once(__DIR__ . '/eppRequests/sknicEppCreateContactRequest.php');
include_once(__DIR__ . '/eppRequests/sknicEppUpdateContactRequest.php');

$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\sknicEppCreateContactRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppCreateContactResponse');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\sknicEppUpdateContactRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateContactResponse');
