<?php
$this->addExtension('extcon-1.0', 'http://www.nic.it/ITNIC-EPP/extcon-1.0');

include_once(dirname(__FILE__) . '/eppData/itEppContact.php');
include_once(dirname(__FILE__) . '/eppRequests/itEppCreateContactRequest.php');
include_once(dirname(__FILE__) . '/eppRequests/itEppUpdateContactRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/itEppInfoContactResponse.php');

$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\itEppCreateContactRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppCreateContactResponse');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\itEppUpdateContactRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateContactResponse');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\eppInfoContactRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\itEppInfoContactResponse');
