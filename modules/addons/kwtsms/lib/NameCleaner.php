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
        return self::finish((string) preg_replace('~[<>/\\\\:.;#\x00-\x1f\x7f]+~', ' ', self::undisguise(mb_scrub($name, 'UTF-8'))), 30);
    }

    /**
     * Clean a product name or title: no links, 60 characters. "1.5 L" stays as it is.
     *
     * @param string $title
     * @return string
     */
    public static function title(string $title): string
    {
        $title = (string) preg_replace('~://|[\x00-\x1f\x7f<>\\\\/]~', ' ', self::undisguise(mb_scrub($title, 'UTF-8')));
        $title = (string) preg_replace(
            '~(?<=[\p{L}\p{M}])\.(?=[\p{L}\p{N}])|(?<=\p{N})\.(?=\p{L})~u',
            ' ',
            $title
        );

        return self::finish($title, 60);
    }

    /**
     * Undo what the gateway would undo later: entities and invisible characters that hide a link.
     *
     * @param string $value
     * @return string
     */
    private static function undisguise(string $value): string
    {
        $value = preg_match('/^.{0,500}/us', $value, $match) ? $match[0] : '';
        do {
            $before = $value;
            // The message cleaner and the template run after this: what they remove must not hide a link either.
            $value = \KwtSMS\MessageUtils::clean_message((string) preg_replace('/[<>{}]+/', ' ', $value));
            $hidden = '/[\p{Cf}\p{So}\x{80}-\x{9F}\x{FE00}-\x{FE0F}\x{20E3}\x{2600}-\x{27BF}\x{1F000}-\x{1FAFF}]+/u';
            $value = (string) preg_replace($hidden, '', $value);
            $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        } while ($value !== $before);
        $value = (string) preg_replace('/[\x{3002}\x{FF0E}\x{FF61}\x{2024}]/u', '.', $value);

        return (string) preg_replace('/&(?=#|amp;|$)/i', ' ', $value);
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
