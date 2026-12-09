<?php
$this->addExtension('secDNS','urn:ietf:params:xml:ns:secDNS-1.1');

include_once(dirname(__FILE__) . '/eppData/eppSecdns.php');
include_once(dirname(__FILE__) . '/eppData/dnssecToDS.php');

include_once(dirname(__FILE__) . '/eppRequests/eppDnssecUpdateDomainRequest.php');
$this->addCommandResponse('CentralNicEpp\\Vendor\\Metaregistrar\\EPP\\eppDnssecUpdateDomainRequest', 'CentralNicEpp\\Vendor\\Metaregistrar\\EPP\\eppUpdateDomainResponse');

include_once(dirname(__FILE__) . '/eppResponses/eppDnssecInfoDomainResponse.php');
$this->addCommandResponse('CentralNicEpp\\Vendor\\Metaregistrar\\EPP\\eppInfoDomainRequest', 'CentralNicEpp\\Vendor\\Metaregistrar\\EPP\\eppDnssecInfoDomainResponse');

