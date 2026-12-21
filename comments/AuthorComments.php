<?php

/**
 * @file plugins/generic/xmlEditor/comments/AuthorComments.php
 *
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class AuthorComments
 *
 * @brief Wires the pubReady author comments into the plugin: the page
 *  handler, the workflow header entry (js/pubreadyComments.js) and the
 *  settings action. The plugin class calls register(), actions() and manage().
 */

namespace APP\plugins\generic\xmlEditor\comments;

use APP\core\Application;
use APP\template\TemplateManager;
use PKP\core\JSONMessage;
use PKP\linkAction\LinkAction;
use PKP\linkAction\request\AjaxModal;
use PKP\plugins\Hook;
use PKP\plugins\Plugin;

class AuthorComments
{
    public const SETTINGS_VERB = 'pubreadyComments';

    /** Strings the workflow entry needs in the browser. */
    public const JS_LOCALE_KEYS = [
        'plugins.generic.xmlEditor.comments.entry',
        'plugins.generic.xmlEditor.comments.entry.count',
    ];

    public static function register(Plugin $plugin): void
    {
        Hook::add('LoadHandler', fn (string $hookName, array $args): bool => self::loadHandler($plugin, $args));
        Hook::add('TemplateManager::display', fn (string $hookName, array $args): bool => self::addEntryScript($plugin, $args[0]));
    }

    /**
     * @param array $args [&$page, &$op, &$sourceFile, &$handler] (PKPPageRouter::route)
     */
    public static function loadHandler(Plugin $plugin, array $args): bool
    {
        if ($args[0] !== CommentsPage::PAGE || !in_array($args[1], CommentsHandler::OPS, true)) {
            return Hook::CONTINUE;
        }
        $handler = &$args[3];
        $handler = new CommentsHandler($plugin);
        return Hook::ABORT;
    }

    /**
     * Load the workflow entry on backend pages of a journal whose comments are
     * configured. The entry itself asks the plugin whether this user may see it.
     */
    public static function addEntryScript(Plugin $plugin, TemplateManager $templateMgr): bool
    {
        $request = Application::get()->getRequest();
        $context = $request->getContext();
        if (!$context || !$request->getUser() || !self::isConfigured($plugin, (int) $context->getId())) {
            return Hook::CONTINUE;
        }
        $templateMgr->addJavaScript(
            'xmlEditorPubreadyComments',
            $request->getBaseUrl() . '/' . $plugin->getPluginPath() . '/js/pubreadyComments.js',
            ['contexts' => 'backend', 'priority' => TemplateManager::STYLE_SEQUENCE_LAST]
        );
        $templateMgr->setLocaleKeys(self::JS_LOCALE_KEYS);
        return Hook::CONTINUE;
    }

    public static function isConfigured(Plugin $plugin, int $contextId): bool
    {
        return CommentsSettings::isConfigured(
            (string) $plugin->getSetting($contextId, CommentsSettings::BASE_URL),
            (string) $plugin->getSetting($contextId, CommentsSettings::JOURNAL_ID),
            (string) $plugin->getSetting($contextId, CommentsSettings::SECRET)
        );
    }

    /** @return LinkAction[] the settings link for Plugin::getActions() */
    public static function actions(Plugin $plugin, $request): array
    {
        if (!$plugin->getEnabled() || !$request->getContext()) {
            return [];
        }
        return [new LinkAction(
            self::SETTINGS_VERB,
            new AjaxModal(
                $request->getRouter()->url($request, null, null, 'manage', null, [
                    'verb' => self::SETTINGS_VERB,
                    'plugin' => $plugin->getName(),
                    'category' => 'generic',
                ]),
                __('plugins.generic.xmlEditor.comments.settings.title')
            ),
            __('plugins.generic.xmlEditor.comments.settings.title'),
            null
        )];
    }

    /** Handles the settings verb; null for any other verb. */
    public static function manage(Plugin $plugin, $request): ?JSONMessage
    {
        if ($request->getUserVar('verb') !== self::SETTINGS_VERB || !$request->getContext()) {
            return null;
        }
        $form = new CommentsSettingsForm($plugin, (int) $request->getContext()->getId());
        if ($request->getUserVar('save')) {
            $form->readInputData();
            if ($form->validate()) {
                $form->execute();
                return new JSONMessage(true);
            }
        } else {
            $form->initData();
        }
        return new JSONMessage(true, $form->fetch($request));
    }
}
