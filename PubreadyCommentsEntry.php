<?php

/**
 * @file plugins/generic/xmlEditor/PubreadyCommentsEntry.php
 *
 * @class PubreadyCommentsEntry
 *
 * @brief The inline config read by js/pubreadyCommentsEntry.js, the
 * "pubReady comments (N open)" entry on the OJS 3.5 workflow page.
 */

namespace APP\plugins\generic\xmlEditor;

final class PubreadyCommentsEntry
{
    /**
     * The comments page route, {journal}/xmlEditor/pubreadyComments/{id}:
     * routed in XmlEditorPlugin::callbackLoadHandler and linked from the
     * comment e-mails (CommentMailer::commentsUrl).
     */
    public const PAGE = 'xmlEditor';
    public const OP = 'pubreadyComments';

    /**
     * URLs carry the placeholder __SUBMISSION_ID__, the label __COUNT__.
     * JSON_HEX_* keeps "</script>" and quotes out of the inline script.
     */
    public static function inlineConfig(string $countUrl, string $pageUrl, string $plainLabel, string $withCountLabel): string
    {
        $json = json_encode(
            [
                'countUrl' => $countUrl,
                'pageUrl' => $pageUrl,
                'labels' => ['plain' => $plainLabel, 'withCount' => $withCountLabel],
            ],
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
        return 'window.xmlEditorPubreadyComments = ' . $json . ';';
    }
}
