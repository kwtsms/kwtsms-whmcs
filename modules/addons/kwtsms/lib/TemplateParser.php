<?php

/**
 * kwtSMS WHMCS Module: TemplateParser
 *
 * Description: Resolves {placeholder} tokens in EN/AR message templates.
 *   Loads the template from tbladdonmodules by event key and language.
 *   parse() returns the final message string ready to pass to SmsHelper::send().
 *   Returns null if the event is disabled or the template is empty.
 *
 * Related files: lib/SmsHelper.php, hooks.php
 *
 * @package kwtsms
 */

declare(strict_types=1);

namespace KwtSMS\WHMCS;

use WHMCS\Database\Capsule;

class TemplateParser
{
    private const MODULE = 'kwtsms';

    /**
     * Load template from tbladdonmodules, substitute placeholders, return message.
     * Returns null if event toggle is off or template is empty/missing.
     *
     * @param string $event    Event key e.g. 'invoice_paid'
     * @param array<string, string> $vars Placeholder map e.g. ['{firstname}' => 'Ali']
     * @param string $language 'en' (default) or 'ar'
     */
    public static function parse(string $event, array $vars, string $language = 'en'): ?string
    {
        // Check per-event enabled toggle
        $enabled = Capsule::table('tbladdonmodules')
            ->where('module', self::MODULE)
            ->where('setting', 'evt_' . $event)
            ->value('value');

        if ($enabled !== '1') {
            return null;
        }

        $settingKey = $language === 'ar' ? 'tpl_' . $event . '_ar' : 'tpl_' . $event;

        $template = Capsule::table('tbladdonmodules')
            ->where('module', self::MODULE)
            ->where('setting', $settingKey)
            ->value('value');

        // an empty Arabic template falls back to the English one,
        // so an Arabic client still gets the SMS.
        if (empty($template) && $language === 'ar') {
            $template = Capsule::table('tbladdonmodules')
                ->where('module', self::MODULE)
                ->where('setting', 'tpl_' . $event)
                ->value('value');
        }

        if (empty($template)) {
            return null;
        }

        // Global placeholders available to all templates
        $companyName = (string) (Capsule::table('tblconfiguration')
            ->where('setting', 'CompanyName')
            ->value('value') ?? '');

        $placeholders = array_merge([
            '{companyname}' => $companyName,
            '{date}'        => date('Y-m-d'),
        ], $vars);

        // Typed by the client: send without links. Decoded first, so the cut counts real characters.
        foreach (['{firstname}', '{fullname}', '{ticketsubject}'] as $key) {
            if (isset($placeholders[$key])) {
                $value = htmlspecialchars_decode((string) $placeholders[$key], ENT_QUOTES);
                $placeholders[$key] = $key === '{ticketsubject}'
                    ? NameCleaner::title($value)
                    : NameCleaner::person($value);
            }
        }

        // strtr replaces in one pass, so a value such as a client named "{companyname}" is never
        // expanded again (str_replace ran key by key).
        // WHMCS stores names and form texts HTML-encoded (O&#039;Neil); an SMS is plain text.
        return htmlspecialchars_decode(strtr($template, array_map('strval', $placeholders)), ENT_QUOTES);
    }

    /**
     * template language for a client: Arabic
     * templates were never sent because parse() was always called without a language.
     * WHMCS stores the client's language as a name ('arabic', 'english', ...);
     * empty = the system default language (tblconfiguration Language).
     *
     * @param string|null $clientLanguage tblclients.language
     * @return string 'ar' or 'en'
     */
    public static function languageFor(?string $clientLanguage): string
    {
        $lang = strtolower(trim((string) $clientLanguage));
        if ($lang === '') {
            $lang = strtolower(trim((string) (Capsule::table('tblconfiguration')
                ->where('setting', 'Language')
                ->value('value') ?? '')));
        }
        return $lang === 'arabic' ? 'ar' : 'en';
    }

    /**
     * Default templates seeded into tbladdonmodules on module activation.
     * Keys match tbladdonmodules setting names (tpl_{event} and tpl_{event}_ar).
     *
     * @return array<string, string>
     */
    public static function defaultTemplates(): array
    {
        // the 1.1.0 events come from Events::defaultTemplates() (one catalog).
        return array_merge([
            'tpl_client_registration'    => 'Hi {firstname}, welcome to {companyname}! Your account has been created successfully.',
            'tpl_client_registration_ar' => 'مرحباً {firstname}، أهلاً بك في {companyname}! تم إنشاء حسابك بنجاح.',
            'tpl_invoice_paid'           =>
                'Hi {firstname}, invoice #{invoiceid} for {invoiceamount} has been paid. Thank you, {companyname}.',
            // greeting dropped so the Arabic SMS stays 1 part (70 Unicode chars) for long names
            // and KD 12.500 amounts (was 72 chars = 2 parts).
            'tpl_invoice_paid_ar'        =>
                'تم دفع الفاتورة #{invoiceid} بمبلغ {invoiceamount}. شكراً، {companyname}.',
            'tpl_admin_new_order'        => 'New order #{orderid} placed by {fullname}. Login to review: {companyname}.',
        ], Events::defaultTemplates());
    }
}
