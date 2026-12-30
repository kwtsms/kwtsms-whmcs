<?php

/**
 * FILE:      modules/addons/kwtsms/lib/Lang.php
 * AUTHOR:    kwtSMS
 * WHAT:      Admin screen strings from lang/english.php and lang/arabic.php (WHMCS $_ADDONLANG).
 * WHY:       The admin screens follow the logged-in admin's language; a missing string falls back to English.
 * USAGE:     $lang = Lang::forAdmin($vars['_lang'] ?? [], $adminLanguage); $h = Lang::html($lang);
 *            Lang::reply($lang, $ajaxAnswer) translates the 'error' of an AJAX answer.
 * DEPENDS:   lang/*.php.
 *
 * @package kwtsms
 */

declare(strict_types=1);

namespace KwtSMS\WHMCS;

class Lang
{
    /** @return array<string, string> */
    private static function file(string $name): array
    {
        $_ADDONLANG = [];
        include dirname(__DIR__) . '/lang/' . $name . '.php';
        return $_ADDONLANG;
    }

    /**
     * English, with the strings of the given WHMCS language on top.
     *
     * @return array<string, string>
     */
    public static function load(string $adminLanguage): array
    {
        $english = self::file('english');
        return strtolower($adminLanguage) === 'arabic' ? array_merge($english, self::file('arabic')) : $english;
    }

    /**
     * WHMCS passes the logged-in admin's language file as $vars['_lang']; without it the admin's language name is used.
     *
     * @param array<string, string> $whmcsLang $vars['_lang']
     * @return array<string, string>
     */
    public static function forAdmin(array $whmcsLang, string $adminLanguage): array
    {
        return $whmcsLang === [] ? self::load($adminLanguage) : array_merge(self::load('english'), $whmcsLang);
    }

    /**
     * Translator for HTML output: the string is escaped, then %s places take the arguments, which the caller
     * passes as ready HTML.
     *
     * @param array<string, string> $lang
     * @return \Closure(string, string...): string
     */
    public static function html(array $lang): \Closure
    {
        return static function (string $key, string ...$args) use ($lang): string {
            $text = htmlspecialchars($lang[$key] ?? $key, ENT_QUOTES, 'UTF-8');
            return $args === [] ? $text : vsprintf($text, $args);
        };
    }

    /**
     * Strings for a page script, as a JavaScript object literal safe inside <script>.
     *
     * @param array<string, string> $lang
     * @param list<string> $keys
     */
    public static function js(array $lang, array $keys): string
    {
        $out = [];
        foreach ($keys as $key) {
            $out[$key] = $lang[$key] ?? $key;
        }
        return (string) json_encode($out, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Translate the 'error' text of an AJAX answer. The library keeps answering in English; an error text that
     * equals an err_* English string is shown in the admin's language, anything else (API codes) stays.
     *
     * @param array<string, string> $lang
     * @param array<mixed> $answer
     * @return array<mixed>
     */
    public static function reply(array $lang, array $answer): array
    {
        if (!empty($answer['error'])) {
            // a bare kwtSMS code says nothing to the admin: add what to do
            $codeKey = 'code_' . strtolower((string) $answer['error']);
            if (isset($lang[$codeKey])) {
                $answer['error'] .= ': ' . $lang[$codeKey];
                return $answer;
            }
            foreach (self::load('english') as $key => $english) {
                if (str_starts_with($key, 'err_') && $english === $answer['error']) {
                    $answer['error'] = $lang[$key] ?? $english;
                    break;
                }
                // the reason from kwtSMS follows a fixed start: translate the start, keep the reason
                if (str_starts_with($key, 'err_start_') && str_starts_with($answer['error'], $english . ' ')) {
                    $answer['error'] = ($lang[$key] ?? $english) . substr($answer['error'], strlen($english));
                    break;
                }
            }
        }
        return $answer;
    }
}
