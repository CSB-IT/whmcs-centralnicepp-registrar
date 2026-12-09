<?php
$this->addExtension('iis', 'urn:se:iis:xml:epp:iis-1.2');

// Add the commands and responses specific to this registry
// Please make sure the corresponding PHP files are present!
include_once(dirname(__FILE__) . '/eppRequests/iisEppUpdateDomainClientDeleteRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\iisEppUpdateDomainClientDeleteRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/iisEppCreateContactRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\iisEppCreateContactRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppCreateContactResponse');

include_once(dirname(__FILE__) . '/eppResponses/iisEppInfoDomainResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\eppInfoDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\iisEppInfoDomainResponse');

