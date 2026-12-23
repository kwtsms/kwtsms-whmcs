<?php

/**
 * FILE:      modules/addons/kwtsms/lib/TemplateEditor.php
 * AUTHOR:    kwtSMS
 * WHAT:      Writes the Templates tab: save the switches and texts, or put every default text back.
 * WHY:       One place for what the tab may write, so the AJAX endpoint and the tests agree.
 * USAGE:     TemplateEditor::save($_POST); TemplateEditor::reset(); TemplateEditor::arabicKeys().
 * DEPENDS:   Events, TemplateParser, GatewayManager.
 *
 * @package kwtsms
 */

declare(strict_types=1);

namespace KwtSMS\WHMCS;

class TemplateEditor
{
    /**
     * Events that have an Arabic text (the client events; admin alerts are English only).
     *
     * @return list<string>
     */
    public static function arabicKeys(): array
    {
        $defaults = TemplateParser::defaultTemplates();
        return array_values(array_filter(
            Events::templateKeys(),
            static fn(string $k): bool => isset($defaults['tpl_' . $k . '_ar'])
        ));
    }

    /**
     * Store the posted switches (evt_<event>) and texts (tpl_<event>, tpl_<event>_ar). Unknown keys are ignored.
     *
     * @param array<string, mixed> $post $_POST
     */
    public static function save(array $post): void
    {
        $arabic = self::arabicKeys();
        foreach (Events::templateKeys() as $evt) {
            // Toggle: explicit '1' or '0' from JS
            if (array_key_exists('evt_' . $evt, $post)) {
                GatewayManager::set('evt_' . $evt, $post['evt_' . $evt] === '1' ? '1' : '0');
            }
            $keys = in_array($evt, $arabic, true) ? ['tpl_' . $evt, 'tpl_' . $evt . '_ar'] : ['tpl_' . $evt];
            foreach ($keys as $key) {
                if (array_key_exists($key, $post)) {
                    // WHMCS HTML-encodes $_POST
                    GatewayManager::set($key, htmlspecialchars_decode((string) $post[$key], ENT_QUOTES));
                }
            }
        }
    }

    /**
     * Put the default English and Arabic texts back. The event switches stay as they are.
     *
     * @return array<string, string> setting => text now stored
     */
    public static function reset(): array
    {
        $defaults = TemplateParser::defaultTemplates();
        foreach ($defaults as $key => $text) {
            GatewayManager::set($key, $text);
        }
        return $defaults;
    }
}
