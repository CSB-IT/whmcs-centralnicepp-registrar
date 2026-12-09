<?php

include_once(dirname(__FILE__) . '/eppRequests/euridEppInfoNsgroupRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/euridEppInfoNsgroupResponse.php');

$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\euridEppInfoNsgroupRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\euridEppInfoNsgroupResponse');
