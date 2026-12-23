<?php

/**
 * FILE:      lib/TemplateEditor.php
 * AUTHOR:    kwtSMS
 * WHAT:      The Templates tab actions on the stored SMS texts.
 * WHY:       Reset to Defaults has to really put the default texts back.
 * USAGE:     TemplateEditor::reset().
 * DEPENDS:   GatewayManager, TemplateParser.
 */

declare(strict_types=1);

namespace KwtSMS\WHMCS;

class TemplateEditor
{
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
