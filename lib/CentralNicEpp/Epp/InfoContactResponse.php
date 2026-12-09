<?php

namespace CentralNicEpp\Epp;

use CentralNicEpp\Vendor\Metaregistrar\EPP\eppContact;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppInfoContactResponse;

/**
 * contact:info response with decoded getters and status helpers.
 */
class InfoContactResponse extends eppInfoContactResponse
{
    /**
     * Postal info forms with int first, so the parent getters (getContactName, getContactCity, ...)
     * read the form this module writes. CentralNic requires the int form (7-bit ASCII) and the module
     * sends only that; a contact created elsewhere may also have a loc form.
     *
     * @return \CentralNicEpp\Vendor\Metaregistrar\EPP\eppContactPostalInfo[]
     */
    public function getContactPostalInfo()
    {
        $postalInfo = parent::getContactPostalInfo();
        if (is_array($postalInfo) && count($postalInfo) > 1) {
            usort($postalInfo, function ($a, $b) {
                return ($a->getType() === eppContact::TYPE_INT ? 0 : 1) <=> ($b->getType() === eppContact::TYPE_INT ? 0 : 1);
            });
        }
        return $postalInfo;
    }

    /**
     * Contact status names, e.g. ['ok'], ['linked'] or ['pendingDelete'].
     *
     * @return string[]
     */
    public function getStatusNames(): array
    {
        return array_values(array_map('strval', (array) $this->getContactStatus()));
    }

    public function hasStatus(string $status): bool
    {
        return in_array($status, $this->getStatusNames(), true);
    }

    /**
     * Name, organisation, street lines, city and postcode without the HTML encoding that
     * eppContactPostalInfo applies to them.
     */
    public function getDecodedName(): string
    {
        return self::decode($this->getContactName());
    }

    public function getDecodedCompanyname(): string
    {
        return self::decode($this->getContactCompanyname());
    }

    /**
     * @return string[]
     */
    public function getDecodedStreets(): array
    {
        $postalInfo = $this->getContactPostalInfo();
        $streets = [];
        if (!empty($postalInfo[0])) {
            foreach ((array) $postalInfo[0]->getStreets() as $street) {
                $streets[] = self::decode($street);
            }
        }
        return $streets;
    }

    public static function decode($value): string
    {
        return html_entity_decode((string) $value, ENT_QUOTES, 'UTF-8');
    }
}
