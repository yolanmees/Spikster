<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Keeps international domain names safe for nginx, DNS and certbot.
 *
 * Unicode names are stored as punycode. The panel can still show the readable
 * name with display().
 */
class DomainNameService
{
    public function normalize(?string $domain): string
    {
        $value = strtolower(rtrim(trim((string) $domain), '.'));

        if ($value === '') {
            throw new InvalidArgumentException('Enter a valid domain name.');
        }

        $info = [];
        $ascii = idn_to_ascii(
            $value,
            IDNA_NONTRANSITIONAL_TO_ASCII | IDNA_CHECK_BIDI | IDNA_CHECK_CONTEXTJ,
            INTL_IDNA_VARIANT_UTS46,
            $info
        );

        if ($ascii === false
            || ($info['errors'] ?? 0) !== 0
            || strlen($ascii) > 253
            || filter_var($ascii, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
            throw new InvalidArgumentException('Enter a valid domain name.');
        }

        return $ascii;
    }

    public function display(?string $domain): string
    {
        $value = (string) $domain;

        if ($value === '') {
            return '';
        }

        $info = [];
        $unicode = idn_to_utf8($value, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46, $info);

        if ($unicode === false || ($info['errors'] ?? 0) !== 0) {
            return $value;
        }

        return $unicode;
    }
}
