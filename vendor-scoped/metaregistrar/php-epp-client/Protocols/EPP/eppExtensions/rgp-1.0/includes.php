<?php
$this->addExtension('rgp', 'urn:ietf:params:xml:ns:rgp-1.0');

include_once(dirname(__FILE__) . '/eppRequests/eppRgpRestoreRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/eppRgpRestoreResponse.php');
$this->addCommandResponse('CentralNicEpp\\Vendor\\Metaregistrar\\EPP\\eppRgpRestoreRequest', 'CentralNicEpp\\Vendor\\Metaregistrar\\EPP\\eppRgpRestoreResponse');

include_once(dirname(__FILE__) . '/eppResponses/eppRgpInfoDomainResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\eppInfoDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppRgpInfoDomainResponse');
