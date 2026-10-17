<?php

namespace APP\plugins\generic\xmlEditor;

use APP\core\Application;
use PKP\plugins\GenericPlugin;
use PKP\plugins\Hook;
use PKP\core\PKPBaseController;
use PKP\handler\APIHandler;
use PKP\linkAction\LinkAction;
use PKP\linkAction\request\AjaxModal;
use PKP\core\JSONMessage;
use APP\facades\Repo;

class XmlEditorPlugin extends GenericPlugin
{
    private ?JournalMetadataService $metadataService = null;

    public function getDisplayName(): string
    {
        return __('plugins.generic.xmlEditor.displayName');
    }

    public function getDescription(): string
    {
        return __('plugins.generic.xmlEditor.description');
    }

    public function register($category, $path, $mainContextId = null): bool
    {
        if (parent::register($category, $path, $mainContextId)) {
            if ($this->getEnabled()) {
                Hook::add('LoadHandler', [$this, 'callbackLoadHandler']);
                Hook::add('APIHandler::endpoints::plugin', [$this, 'addApiRoutes']);

                $this->_registerTemplateResource();

                $this->autoSyncMetadataIfNeeded($mainContextId);
            }
            return true;
        }
        return false;
    }

    /**
     * Register the plugin's API controller
     *
     * @hook APIHandler::endpoints::plugin
     */
    public function addApiRoutes(string $hookName, \PKP\core\APIRouter $apiRouter): bool
    {
        $controller = new api\v1\xmlEditor\XmlEditorController();
        $apiRouter->registerPluginApiControllers([$controller]);

        return Hook::CONTINUE;
    }

    private function autoSyncMetadataIfNeeded(?int $contextId): void
    {
        if ($contextId === null) {
            $request = Application::get()->getRequest();
            $context = $request->getContext();
            if ($context) {
                $contextId = $context->getId();
            }
        }

        if ($contextId === null) {
            return;
        }

        $lastSynced = $this->getSetting($contextId, 'lastSyncedTimestamp');
        if ($lastSynced === null) {
            $this->syncJournalMetadata($contextId);
        }
    }

    public function syncJournalMetadata(int $contextId): array
    {
        $metadataService = new JournalMetadataService($this);
        return $metadataService->syncMetadata($contextId);
    }

    public function getMetadataService(): JournalMetadataService
    {
        if ($this->metadataService === null) {
            $this->metadataService = new JournalMetadataService($this);
        }
        return $this->metadataService;
    }

    public function getCanEnable(): bool
    {
        return true;
    }

    public function getCanDisable(): bool
    {
        return true;
    }

    public function getPluginUrl($request): string
    {
        return $request->getBaseUrl() . '/' . $this->getPluginPath();
    }

    public function getApiUrl($request): string
    {
        $context = $request->getContext();
        $contextPath = $context ? $context->getPath() : 'index';
        return $request->getBaseUrl() . '/' . $contextPath . '/api/v1/xmlEditor';
    }

    public function callbackLoadHandler(string $hookName, array $args): bool
    {
        $page = $args[0];
        $op = $args[1];

        switch ("$page/$op") {
            case 'xmlEditor/diagnostic':
            case 'xmlEditor/createGalley':
            // Issue galley endpoints
            case 'xmlEditor/createIssueGalley':
            case 'xmlEditor/getIssueGalley':
            case 'xmlEditor/deleteIssueGalley':
            case 'xmlEditor/listIssueGalleys':
                define('HANDLER_CLASS', 'XmlEditorHandler');
                define('XMLEDITOR_PLUGIN_NAME', $this->getName());
                $args[2] = $this->getPluginPath() . DIRECTORY_SEPARATOR . 'controllers' . DIRECTORY_SEPARATOR . 'XmlEditorHandler.php';
                break;
        }

        return Hook::CONTINUE;
    }

    public function getActions($request, $actionArgs): array
    {
        $router = $request->getRouter();
        return array_merge(
            $this->getEnabled() ? [
                new LinkAction(
                    'settings',
                    new AjaxModal(
                        $router->url($request, null, null, 'manage', null, [
                            'verb' => 'settings',
                            'plugin' => $this->getName(),
                            'category' => 'generic'
                        ]),
                        $this->getDisplayName()
                    ),
                    __('manager.plugins.settings'),
                    null
                ),
            ] : [],
            parent::getActions($request, $actionArgs)
        );
    }

    public function manage($args, $request)
    {
        switch ($request->getUserVar('verb')) {
            case 'settings':
                $context = $request->getContext();
                $contextId = $context ? $context->getId() : CONTEXT_SITE;

                $form = new SettingsForm($this, $contextId);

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
        return parent::manage($args, $request);
    }
}

if (!PKP_STRICT_MODE) {
    class_alias('\APP\plugins\generic\xmlEditor\XmlEditorPlugin', '\XmlEditorPlugin');
}
