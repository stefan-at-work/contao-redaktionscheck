<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Content;

/**
 * Suggests the value for the autocomplete attribute of a form field.
 */
final class AutocompleteGuesser
{
    private const VALUES = [
        'name' => ['name', 'fullname', 'ihrname', 'yourname', 'vorundnachname', 'vornamenachname', 'firstandlastname'],
        'given-name' => ['vorname', 'ihrvorname', 'firstname', 'givenname'],
        'family-name' => ['nachname', 'ihrnachname', 'familienname', 'zuname', 'lastname', 'surname', 'familyname'],
        'email' => ['email', 'mail', 'emailadresse', 'mailadresse', 'emailaddress', 'ihreemail', 'ihreemailadresse', 'youremail'],
        'tel' => ['telefon', 'telefonnummer', 'tel', 'handy', 'handynummer', 'mobil', 'mobilnummer', 'mobiltelefon', 'rufnummer', 'phone', 'phonenumber', 'telephone', 'mobile'],
        'organization' => ['firma', 'firmenname', 'unternehmen', 'organisation', 'company', 'companyname', 'organization'],
        'street-address' => ['strasse', 'strassehausnummer', 'strassehausnr', 'strassenr', 'strasseundhausnummer', 'adresse', 'anschrift', 'street', 'streetaddress', 'address'],
        'postal-code' => ['plz', 'postleitzahl', 'zip', 'zipcode', 'postcode', 'postalcode'],
        'address-level2' => ['ort', 'wohnort', 'stadt', 'city', 'town'],
        'country-name' => ['land', 'country'],
        'bday' => ['geburtsdatum', 'geburtstag', 'birthday', 'birthdate', 'dateofbirth'],
    ];

    public static function guess(string $type, string $validation, string $name, string $label): string|null
    {
        $value = match ($validation) {
            'email' => 'email',
            'phone' => 'tel',
            default => self::find($name) ?? self::find($label),
        };

        // This value is only allowed for fields with several lines
        return 'street-address' === $value && 'textarea' !== $type ? 'address-line1' : $value;
    }

    private static function find(string $text): string|null
    {
        $text = str_replace(['ä', 'ö', 'ü', 'ß'], ['ae', 'oe', 'ue', 'ss'], mb_strtolower($text));
        $text = (string) preg_replace('/[^a-z]/', '', $text);

        foreach (self::VALUES as $value => $names) {
            if (\in_array($text, $names, true)) {
                return $value;
            }
        }

        return null;
    }
}
