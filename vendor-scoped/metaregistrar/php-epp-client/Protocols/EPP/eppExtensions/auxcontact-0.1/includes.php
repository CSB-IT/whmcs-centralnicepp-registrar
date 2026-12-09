<?php
$this->addExtension('auxcontact', 'urn:ietf:params:xml:ns:auxcontact-0.1');

include_once(__DIR__ . '/eppResponses/AuxContactInfoDomainResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\eppInfoDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\AuxContactInfoDomainResponse');

include_once(__DIR__ . '/eppRequests/AuxContactCreateDomainRequest.php');
include_once(__DIR__ . '/eppRequests/AuxContactUpdateDomainRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\AuxContactCreateDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppCreateDomainResponse');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\AuxContactUpdateDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');
