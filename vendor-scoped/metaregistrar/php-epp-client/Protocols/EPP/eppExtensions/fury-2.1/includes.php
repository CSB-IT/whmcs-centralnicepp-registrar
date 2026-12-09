<?php
// Documentation: https://www.cira.ca/en/resources/documents/registry/cira-fury-21-epp-extension/#info
$this->addExtension('fury-2.1','urn:ietf:params:xml:ns:fury-2.1');

include_once(dirname(__FILE__) . '/eppRequests/furyPropertiesRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/furyPropertiesResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\furyPropertiesRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\furyPropertiesResponse');

include_once(dirname(__FILE__) . '/eppRequests/furyCreateDomainRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\furyCreateDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppCreateDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/furyUpdateContactRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\furyUpdateContactRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateContactResponse');


include_once(dirname(__FILE__) . '/eppResponses/furyInfoDomainResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\eppInfoDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\furyInfoDomainResponse');
