<?php
//https://datatracker.ietf.org/doc/html/rfc8544
$this->addExtension('orgext', 'urn:ietf:params:xml:ns:epp:orgext-1.0');

include_once(dirname(__FILE__) . '/eppRequests/orgextEppUpdateDomainRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\orgextEppUpdateDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');