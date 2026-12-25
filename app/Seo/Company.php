<?php

namespace App\Seo;

use App\Models\Workspace;

/** Who the company is, in schema.org words, from the details it typed in itself. */
class Company
{
    /** schema.org type => name for people */
    public const TYPES = ['Organization' => 'Company or organisation', 'LocalBusiness' => 'Local business (other)', 'HomeAndConstructionBusiness' => 'Building and home services', 'Plumber' => 'Plumber', 'Electrician' => 'Electrician', 'RoofingContractor' => 'Roofer', 'HVACBusiness' => 'Heating and cooling',
        'AutoRepair' => 'Car repair', 'Store' => 'Shop', 'Restaurant' => 'Restaurant', 'Dentist' => 'Dentist', 'MedicalClinic' => 'Clinic', 'LegalService' => 'Law firm', 'AccountingService' => 'Accountant', 'RealEstateAgent' => 'Estate agent', 'LodgingBusiness' => 'Hotel or lodging', 'ProfessionalService' => 'Professional service'];

    public const FIELDS = ['type', 'name', 'phone', 'street', 'postcode', 'city', 'country', 'profiles'];

    /** @param  bool  $whole  with the "@context" a block of its own needs */
    public static function schema(Workspace $workspace, bool $whole = true): ?array
    {
        $c = $workspace->seo['company'] ?? [];
        if (blank($c['name'] ?? null)) {
            return null;
        }
        $address = array_filter(['streetAddress' => $c['street'] ?? null, 'postalCode' => $c['postcode'] ?? null, 'addressLocality' => $c['city'] ?? null, 'addressCountry' => $c['country'] ?? null]);
        $url = Report::website($workspace);

        return ($whole ? ['@context' => 'https://schema.org'] : []) + ['@type' => isset(self::TYPES[$c['type'] ?? '']) ? $c['type'] : 'Organization', 'name' => $c['name']] + array_filter([
            '@id' => $url ? "$url/#company" : null, 'url' => $url, 'telephone' => $c['phone'] ?? null,
            'address' => $address ? ['@type' => 'PostalAddress'] + $address : null, 'sameAs' => $c['profiles'] ?? null,
        ]);
    }
}
