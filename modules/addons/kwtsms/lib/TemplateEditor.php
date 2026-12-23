<?php

/**
 * FILE:      lib/TemplateEditor.php
 * AUTHOR:    kwtSMS
 * WHAT:      The Templates tab actions on the stored SMS texts, English and Arabic.
 * WHY:       Reset to Defaults has to really put the default texts back.
 * USAGE:     TemplateEditor::save($_POST), reset(), arabicKeys().
 * DEPENDS:   Events, GatewayManager, TemplateParser.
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
                    GatewayManager::set($key, (string) $post[$key]);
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
