<?php

$this->addService('domain', 'http://www.dns.pl/nask-epp-schema/domain-2.1');

include_once(dirname(__FILE__) . '/eppRequests/plEppCreateDomainRequest.php');
include_once(dirname(__FILE__) . '/eppRequests/plEppUpdateDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/plEppInfoDomainResponse.php');

$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\plEppCreateDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppCreateDomainResponse');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\plEppUpdateDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\eppInfoDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\plEppInfoDomainResponse');
