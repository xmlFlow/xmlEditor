<?php

/**
 * @file plugins/generic/xmlEditor/PubreadyCommentsEntry.php
 *
 * @class PubreadyCommentsEntry
 *
 * @brief Markup of the "pubReady comments" tab the plugin adds through
 *  Template::Workflow to the author dashboard and the editor workflow.
 *
 * Free of any OJS dependency so it can be tested on its own. The tab is
 * rendered inside a Vue template, so its body carries v-pre: text that looks
 * like a Vue expression is shown, never evaluated.
 */

namespace APP\plugins\generic\xmlEditor;

final class PubreadyCommentsEntry
{
    public static function tab(string $label, string $text, string $linkText, string $url): string
    {
        if (!preg_match('~^https?://~i', $url)) {
            return '';
        }
        return '<tab id="xmlEditorPubreadyComments" label="' . self::escape($label) . '">'
            . '<div class="xmlEditorPubreadyComments" v-pre style="padding:1rem">'
            . '<p>' . self::escape($text) . '</p>'
            . '<p><a href="' . self::escape($url) . '" class="pkpButton">' . self::escape($linkText) . '</a></p>'
            . '</div>'
            . '</tab>';
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
