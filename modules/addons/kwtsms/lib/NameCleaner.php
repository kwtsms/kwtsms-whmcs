<?php

/**
 * kwtSMS WHMCS Module: NameCleaner
 *
 * Description: Buyers type their own names and ticket subjects, so they must not
 *   carry a link into an SMS sent under the company's Sender ID.
 *
 * Related files: lib/TemplateParser.php, lib/HookSupport.php
 *
 * @package kwtsms
 */

declare(strict_types=1);

namespace KwtSMS\WHMCS;

class NameCleaner
{
    /**
     * Clean a person or company name: no links or markup, 30 characters.
     *
     * @param string $name
     * @return string
     */
    public static function person(string $name): string
    {
        return self::finish((string) preg_replace('~[<>/\\\\:.\x00-\x1f\x7f]+~', ' ', mb_scrub($name, 'UTF-8')), 30);
    }

    /**
     * Clean a product name or title: no links, 60 characters. "1.5 L" stays as it is.
     *
     * @param string $title
     * @return string
     */
    public static function title(string $title): string
    {
        $title = (string) preg_replace('~://|[\x00-\x1f\x7f<>\\\\/]~', ' ', mb_scrub($title, 'UTF-8'));
        $title = (string) preg_replace(
            '~(?<=[\p{L}\p{M}])\.(?=[\p{L}\p{N}])|(?<=\p{N})\.(?=\p{L})~u',
            ' ',
            $title
        );

        return self::finish($title, 60);
    }

    /**
     * Collapse spaces and cut by character, never by byte.
     *
     * @param string $value
     * @param int $length
     * @return string
     */
    private static function finish(string $value, int $length): string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', $value));

        return trim(mb_substr($value, 0, $length, 'UTF-8'));
    }
}
