<?php
$this->addExtension('ptdomain', 'http://eppdev.dns.pt/schemas/ptdomain-1.0');

include_once(dirname(__FILE__) . '/eppRequests/ptEppInfoDomainRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\ptEppInfoDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppInfoDomainResponse');
