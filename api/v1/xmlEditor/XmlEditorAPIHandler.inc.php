<?php

import('lib.pkp.classes.handler.APIHandler');
import('lib.pkp.classes.submission.SubmissionFile');

use Illuminate\Database\Capsule\Manager as Capsule;

class XmlEditorAPIHandler extends APIHandler
{
    protected $_handlerPath = 'xmlEditor';

    public function __construct()
    {
        $this->_endpoints = [
            'GET' => [
                [
                    'pattern' => $this->getEndpointPattern() . '/journals',
                    'handler' => [$this, 'listJournals'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/journals/{journalId}',
                    'handler' => [$this, 'getJournalById'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/journal-metadata',
                    'handler' => [$this, 'getJournalMetadata'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT, ROLE_ID_AUTHOR],
                ],
                // Read-only list of the request journal's sections (pubReady).
                [
                    'pattern' => $this->getEndpointPattern() . '/sections',
                    'handler' => [$this, 'listSections'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT, ROLE_ID_AUTHOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/sync-status',
                    'handler' => [$this, 'getSyncStatus'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/stored-metadata',
                    'handler' => [$this, 'getStoredMetadata'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT, ROLE_ID_AUTHOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/document/{submissionFileId}',
                    'handler' => [$this, 'getDocument'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT, ROLE_ID_AUTHOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/media/{submissionFileId}/{fileId}',
                    'handler' => [$this, 'getMedia'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT, ROLE_ID_AUTHOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/workflow-files/{submissionId}',
                    'handler' => [$this, 'listWorkflowFiles'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT, ROLE_ID_AUTHOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/workflow-files/{submissionId}/{submissionFileId}/download',
                    'handler' => [$this, 'downloadWorkflowFile'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT, ROLE_ID_AUTHOR],
                ],
                // File API level 4 (pubReady): editorial roles only; each submission is
                // re-checked by editorialFileSubmission.
                [
                    'pattern' => $this->getEndpointPattern() . '/files/{submissionId}',
                    'handler' => [$this, 'listFiles'],
                    'roles' => [ROLE_ID_SITE_ADMIN, ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/files/{submissionId}/{submissionFileId}/download',
                    'handler' => [$this, 'downloadFile'],
                    'roles' => [ROLE_ID_SITE_ADMIN, ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/genres',
                    'handler' => [$this, 'listGenres'],
                    'roles' => [ROLE_ID_SITE_ADMIN, ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/submissions',
                    'handler' => [$this, 'listSubmissions'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR],
                ],
                // Read-only workflow state of several submissions (pubReady Editorial Office).
                [
                    'pattern' => $this->getEndpointPattern() . '/submissions/workflow-state',
                    'handler' => [$this, 'getWorkflowState'],
                    'roles' => [ROLE_ID_SITE_ADMIN, ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT],
                ],
                // Read-only system inventory for the pubReady plugin dashboard.
                [
                    'pattern' => $this->getEndpointPattern() . '/system/info',
                    'handler' => [$this, 'getSystemInfo'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SITE_ADMIN],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/system/plugins',
                    'handler' => [$this, 'listInstalledPlugins'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SITE_ADMIN],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/system/plugins/gallery',
                    'handler' => [$this, 'listGalleryVerdicts'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SITE_ADMIN],
                ],
            ],
            'PUT' => [
                [
                    'pattern' => $this->getEndpointPattern() . '/document/{submissionFileId}',
                    'handler' => [$this, 'saveDocument'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT, ROLE_ID_AUTHOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/galleyFile/{submissionId}/{submissionFileId}',
                    'handler' => [$this, 'updateGalleyFile'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR],
                ],
            ],
            'POST' => [
                // File API level 4 (pubReady): editorial roles only.
                [
                    'pattern' => $this->getEndpointPattern() . '/files/{submissionId}',
                    'handler' => [$this, 'uploadFile'],
                    'roles' => [ROLE_ID_SITE_ADMIN, ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/files/{submissionId}/{submissionFileId}/revision',
                    'handler' => [$this, 'reviseFile'],
                    'roles' => [ROLE_ID_SITE_ADMIN, ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/sync-metadata',
                    'handler' => [$this, 'syncMetadata'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/journals/{journalId}/sync',
                    'handler' => [$this, 'syncJournalById'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/convert/docx/{submissionFileId}',
                    'handler' => [$this, 'convertDocxToJats'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT, ROLE_ID_AUTHOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/convert/jats/{submissionFileId}',
                    'handler' => [$this, 'convertJatsToJats'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT, ROLE_ID_AUTHOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/media/{submissionFileId}',
                    'handler' => [$this, 'uploadMedia'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT, ROLE_ID_AUTHOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/galley/{submissionId}',
                    'handler' => [$this, 'createGalley'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/production-file/{submissionId}',
                    'handler' => [$this, 'createProductionFile'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/galleys/{submissionId}',
                    'handler' => [$this, 'createMultipleGalleys'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/htmlGalley/{submissionId}',
                    'handler' => [$this, 'createHtmlGalley'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/dependentFile/{submissionId}',
                    'handler' => [$this, 'uploadDependentFile'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/contributors/{submissionId}/{publicationId}',
                    'handler' => [$this, 'updateContributors'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/publication-metadata/{submissionId}/{publicationId}',
                    'handler' => [$this, 'updatePublicationMetadata'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/note/{submissionFileId}',
                    'handler' => [$this, 'addNote'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT, ROLE_ID_AUTHOR],
                ],
                [
                    // No ROLE_ID_AUTHOR: an author must not file their own agreement.
                    'pattern' => $this->getEndpointPattern() . '/submissions/{submissionId}/contracts',
                    'handler' => [$this, 'fileContract'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT],
                ],
            ],
            'DELETE' => [
                [
                    'pattern' => $this->getEndpointPattern() . '/media/{submissionFileId}/{fileId}',
                    'handler' => [$this, 'deleteMedia'],
                    'roles' => [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT, ROLE_ID_AUTHOR],
                ],
            ],
        ];

        parent::__construct();
    }

    public function authorize($request, &$args, $roleAssignments)
    {
        import('lib.pkp.classes.security.authorization.ContextAccessPolicy');
        $this->addPolicy(new ContextAccessPolicy($request, $roleAssignments));

        import('lib.pkp.classes.security.authorization.UserRolesRequiredPolicy');
        $this->addPolicy(new UserRolesRequiredPolicy($request));

        return parent::authorize($request, $args, $roleAssignments);
    }

    public function getJournalMetadata($slimRequest, $response, $args)
    {
        $request = $this->getRequest();
        $context = $request->getContext();

        if (!$context) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $journalDao = DAORegistry::getDAO('JournalDAO');
        $journal = $journalDao->getById($context->getId());

        if (!$journal) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $plugin = PluginRegistry::getPlugin('generic', 'xmleditorplugin');
        $syncStatus = null;
        $storedMetadata = null;

        if ($plugin) {
            import('plugins.generic.xmlEditor.classes.JournalMetadataService');
            $metadataService = new JournalMetadataService($plugin);
            $syncStatus = $metadataService->getSyncStatus($context->getId());
            $storedMetadata = $metadataService->getStoredMetadata($context->getId());
        }

        $slug = $this->generateSlug($context->getLocalizedName(), $context->getPath());

        $metadata = [
            'id' => $context->getId(),
            'urlPath' => $context->getPath(),
            'slug' => $slug,
            'name' => $context->getLocalizedName(),
            'names' => $this->getLocalizedValues($journal, 'name'),
            'abbreviation' => $context->getLocalizedData('abbreviation'),
            'abbreviations' => $this->getLocalizedValues($journal, 'abbreviation'),
            'description' => $context->getLocalizedData('description'),
            'descriptions' => $this->getLocalizedValues($journal, 'description'),
            'primaryLocale' => $context->getPrimaryLocale(),
            'supportedLocales' => $journal->getSupportedLocales(),
            'supportedFormLocales' => $journal->getSupportedFormLocales(),
            'supportedSubmissionLocales' => $journal->getSupportedSubmissionLocales(),
            'onlineIssn' => $journal->getData('onlineIssn'),
            'printIssn' => $journal->getData('printIssn'),
            'publisherInstitution' => $journal->getData('publisherInstitution'),
            'publisherUrl' => $journal->getData('publisherUrl'),
            'contactEmail' => $context->getData('contactEmail'),
            'contactName' => $context->getData('contactName'),
            'contactPhone' => $context->getData('contactPhone'),
            'supportEmail' => $context->getData('supportEmail'),
            'supportName' => $context->getData('supportName'),
            'supportPhone' => $context->getData('supportPhone'),
            'mailingAddress' => $journal->getData('mailingAddress'),
            'copyrightHolderType' => $journal->getData('copyrightHolderType'),
            'licenseUrl' => $journal->getData('licenseUrl'),
            'doiPrefix' => $journal->getData('doiPrefix'),
            'enableOai' => (bool) $journal->getData('enableOai'),
            'ojsUrl' => $this->getOjsBaseUrl($request, $context),
            'ojsImportUrl' => $this->getOjsImportUrl($request, $context),
            'ojsSubmissionsUrl' => $this->getOjsSubmissionsUrl($request, $context),
            'ojsSettingsUrl' => $this->getOjsSettingsUrl($request, $context),
            'sync' => $syncStatus ? [
                'isSynced' => $syncStatus['isSynced'],
                'lastSyncedAt' => $syncStatus['lastSyncedAt'],
                'lastSyncedTimestamp' => $syncStatus['lastSyncedTimestamp'],
                'formattedDate' => $syncStatus['formattedDate'],
                'needsSync' => $syncStatus['needsSync'],
            ] : [
                'isSynced' => false,
                'lastSyncedAt' => null,
                'lastSyncedTimestamp' => null,
                'formattedDate' => null,
                'needsSync' => true,
            ],
            'createdAt' => $storedMetadata['syncedAt'] ?? null,
            'updatedAt' => $syncStatus['lastSyncedAt'] ?? null,
        ];

        return $response->withJson($metadata, 200);
    }

    /**
     * GET sections — id, titles, abbreviations, inactive flag and order of
     * every section of the request journal. The journal is the routed context
     * only; the caller cannot name another one.
     *
     * @param \Slim\Http\Request $slimRequest
     * @param \Slim\Http\Response $response
     * @param array $args
     * @return \Slim\Http\Response
     */
    public function listSections($slimRequest, $response, $args)
    {
        import('plugins.generic.xmlEditor.classes.SectionList');
        $request = $this->getRequest();
        $context = $request->getContext();

        if (!$context) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $sectionDao = DAORegistry::getDAO('SectionDAO'); /* @var $sectionDao SectionDAO */
        $result = $sectionDao->getByContextId($context->getId());

        $rows = [];
        while ($section = $result->next()) {
            $rows[] = SectionList::row(
                $section->getId(),
                $section->getData('title'),
                $section->getData('abbrev'),
                $section->getIsInactive(),
                $section->getSequence()
            );
        }

        return $response->withJson(['sections' => SectionList::ordered($rows)], 200);
    }

    private function generateSlug(?string $name, string $fallback): string
    {
        if (empty($name)) {
            return $fallback;
        }

        $slug = strtolower($name);

        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);

        $slug = trim($slug, '-');

        return $slug ?: $fallback;
    }

    private function getLocalizedValues($journal, string $setting): array
    {
        $values = [];
        $locales = $journal->getSupportedLocales();

        foreach ($locales as $locale) {
            $value = $journal->getData($setting, $locale);
            if ($value !== null) {
                $values[$locale] = $value;
            }
        }

        return $values;
    }

    private function getOjsBaseUrl($request, $context): string
    {
        return $request->getBaseUrl() . '/' . $context->getPath();
    }

    private function getOjsImportUrl($request, $context): string
    {
        return $request->getBaseUrl() . '/' . $context->getPath() . '/management/importexport';
    }

    private function getOjsSubmissionsUrl($request, $context): string
    {
        return $request->getBaseUrl() . '/' . $context->getPath() . '/submissions';
    }

    private function getOjsSettingsUrl($request, $context): string
    {
        return $request->getBaseUrl() . '/' . $context->getPath() . '/management/settings/context';
    }

    private function getOjsBaseUrlForJournal($journal): string
    {
        $request = Application::get()->getRequest();
        return $request->getBaseUrl() . '/' . $journal->getPath();
    }

    private function getOjsImportUrlForJournal($journal): string
    {
        $request = Application::get()->getRequest();
        return $request->getBaseUrl() . '/' . $journal->getPath() . '/management/importexport';
    }

    private function getOjsSubmissionsUrlForJournal($journal): string
    {
        $request = Application::get()->getRequest();
        return $request->getBaseUrl() . '/' . $journal->getPath() . '/submissions';
    }

    private function getOjsSettingsUrlForJournal($journal): string
    {
        $request = Application::get()->getRequest();
        return $request->getBaseUrl() . '/' . $journal->getPath() . '/management/settings/context';
    }

    public function listJournals($slimRequest, $response, $args)
    {
        $journalDao = DAORegistry::getDAO('JournalDAO');
        $journals = $journalDao->getAll(true);

        $plugin = PluginRegistry::getPlugin('generic', 'xmleditorplugin');

        import('plugins.generic.xmlEditor.classes.JournalMetadataService');
        $metadataService = $plugin ? new JournalMetadataService($plugin) : null;

        $result = [];

        while ($journal = $journals->next()) {
            $contextId = $journal->getId();

            $syncStatus = null;
            $storedMetadata = null;
            if ($metadataService) {
                $syncStatus = $metadataService->getSyncStatus($contextId);
                $storedMetadata = $metadataService->getStoredMetadata($contextId);
            }

            $slug = $this->generateSlug($journal->getLocalizedName(), $journal->getPath());

            $result[] = [
                'id' => $contextId,
                'urlPath' => $journal->getPath(),
                'slug' => $slug,
                'name' => $journal->getLocalizedName(),
                'abbreviation' => $journal->getLocalizedData('abbreviation'),
                'primaryLocale' => $journal->getPrimaryLocale(),
                'supportedLocales' => $journal->getSupportedLocales(),
                'onlineIssn' => $journal->getData('onlineIssn'),
                'printIssn' => $journal->getData('printIssn'),
                'publisherInstitution' => $journal->getData('publisherInstitution'),
                'contactEmail' => $journal->getData('contactEmail'),
                'enabled' => (bool) $journal->getEnabled(),
                'ojsUrl' => $this->getOjsBaseUrlForJournal($journal),
                'ojsImportUrl' => $this->getOjsImportUrlForJournal($journal),
                'ojsSubmissionsUrl' => $this->getOjsSubmissionsUrlForJournal($journal),
                'sync' => $syncStatus ? [
                    'isSynced' => $syncStatus['isSynced'],
                    'lastSyncedAt' => $syncStatus['lastSyncedAt'],
                    'lastSyncedTimestamp' => $syncStatus['lastSyncedTimestamp'],
                    'formattedDate' => $syncStatus['formattedDate'],
                    'needsSync' => $syncStatus['needsSync'],
                ] : [
                    'isSynced' => false,
                    'lastSyncedAt' => null,
                    'lastSyncedTimestamp' => null,
                    'formattedDate' => null,
                    'needsSync' => true,
                ],
                'createdAt' => $storedMetadata['syncedAt'] ?? null,
                'updatedAt' => $syncStatus['lastSyncedAt'] ?? null,
            ];
        }

        return $response->withJson([
            'success' => true,
            'journals' => $result,
            'count' => count($result),
        ], 200);
    }

    public function getJournalById($slimRequest, $response, $args)
    {
        $journalId = (int) $args['journalId'];

        $journalDao = DAORegistry::getDAO('JournalDAO');
        $journal = $journalDao->getById($journalId);

        if (!$journal) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $plugin = PluginRegistry::getPlugin('generic', 'xmleditorplugin');

        import('plugins.generic.xmlEditor.classes.JournalMetadataService');
        $metadataService = $plugin ? new JournalMetadataService($plugin) : null;

        $syncStatus = null;
        $storedMetadata = null;
        if ($metadataService) {
            $syncStatus = $metadataService->getSyncStatus($journalId);
            $storedMetadata = $metadataService->getStoredMetadata($journalId);
        }

        $slug = $this->generateSlug($journal->getLocalizedName(), $journal->getPath());

        $metadata = [
            'id' => $journalId,
            'urlPath' => $journal->getPath(),
            'slug' => $slug,
            'name' => $journal->getLocalizedName(),
            'names' => $this->getLocalizedValues($journal, 'name'),
            'abbreviation' => $journal->getLocalizedData('abbreviation'),
            'abbreviations' => $this->getLocalizedValues($journal, 'abbreviation'),
            'description' => $journal->getLocalizedData('description'),
            'descriptions' => $this->getLocalizedValues($journal, 'description'),
            'primaryLocale' => $journal->getPrimaryLocale(),
            'supportedLocales' => $journal->getSupportedLocales(),
            'supportedFormLocales' => $journal->getSupportedFormLocales(),
            'supportedSubmissionLocales' => $journal->getSupportedSubmissionLocales(),
            'onlineIssn' => $journal->getData('onlineIssn'),
            'printIssn' => $journal->getData('printIssn'),
            'publisherInstitution' => $journal->getData('publisherInstitution'),
            'publisherUrl' => $journal->getData('publisherUrl'),
            'contactEmail' => $journal->getData('contactEmail'),
            'contactName' => $journal->getData('contactName'),
            'contactPhone' => $journal->getData('contactPhone'),
            'supportEmail' => $journal->getData('supportEmail'),
            'supportName' => $journal->getData('supportName'),
            'supportPhone' => $journal->getData('supportPhone'),
            'mailingAddress' => $journal->getData('mailingAddress'),
            'copyrightHolderType' => $journal->getData('copyrightHolderType'),
            'licenseUrl' => $journal->getData('licenseUrl'),
            'doiPrefix' => $journal->getData('doiPrefix'),
            'enableOai' => (bool) $journal->getData('enableOai'),
            'enabled' => (bool) $journal->getEnabled(),
            'ojsUrl' => $this->getOjsBaseUrlForJournal($journal),
            'ojsImportUrl' => $this->getOjsImportUrlForJournal($journal),
            'ojsSubmissionsUrl' => $this->getOjsSubmissionsUrlForJournal($journal),
            'ojsSettingsUrl' => $this->getOjsSettingsUrlForJournal($journal),
            'sync' => $syncStatus ? [
                'isSynced' => $syncStatus['isSynced'],
                'lastSyncedAt' => $syncStatus['lastSyncedAt'],
                'lastSyncedTimestamp' => $syncStatus['lastSyncedTimestamp'],
                'formattedDate' => $syncStatus['formattedDate'],
                'needsSync' => $syncStatus['needsSync'],
            ] : [
                'isSynced' => false,
                'lastSyncedAt' => null,
                'lastSyncedTimestamp' => null,
                'formattedDate' => null,
                'needsSync' => true,
            ],
            'createdAt' => $storedMetadata['syncedAt'] ?? null,
            'updatedAt' => $syncStatus['lastSyncedAt'] ?? null,
        ];

        return $response->withJson($metadata, 200);
    }

    public function syncJournalById($slimRequest, $response, $args)
    {
        $journalId = (int) $args['journalId'];

        $journalDao = DAORegistry::getDAO('JournalDAO');
        $journal = $journalDao->getById($journalId);

        if (!$journal) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $plugin = PluginRegistry::getPlugin('generic', 'xmleditorplugin');
        if (!$plugin) {
            return $response->withStatus(500)->withJsonError('api.500.internalServerError');
        }

        import('plugins.generic.xmlEditor.classes.JournalMetadataService');
        $metadataService = new JournalMetadataService($plugin);

        $result = $metadataService->syncMetadata($journalId);

        if ($result['success']) {
            return $response->withJson($result, 200);
        } else {
            return $response->withStatus(500)->withJson($result, 500);
        }
    }

    public function syncMetadata($slimRequest, $response, $args)
    {
        $request = $this->getRequest();
        $context = $request->getContext();

        if (!$context) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $plugin = PluginRegistry::getPlugin('generic', 'xmleditorplugin');
        if (!$plugin) {
            return $response->withStatus(500)->withJsonError('api.500.internalServerError');
        }

        import('plugins.generic.xmlEditor.classes.JournalMetadataService');
        $metadataService = new JournalMetadataService($plugin);

        $result = $metadataService->syncMetadata($context->getId());

        if ($result['success']) {
            return $response->withJson($result, 200);
        } else {
            return $response->withStatus(500)->withJson($result, 500);
        }
    }

    public function getSyncStatus($slimRequest, $response, $args)
    {
        $request = $this->getRequest();
        $context = $request->getContext();

        if (!$context) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $plugin = PluginRegistry::getPlugin('generic', 'xmleditorplugin');
        if (!$plugin) {
            return $response->withStatus(500)->withJsonError('api.500.internalServerError');
        }

        import('plugins.generic.xmlEditor.classes.JournalMetadataService');
        $metadataService = new JournalMetadataService($plugin);

        $status = $metadataService->getSyncStatus($context->getId());

        return $response->withJson($status, 200);
    }

    public function getStoredMetadata($slimRequest, $response, $args)
    {
        $request = $this->getRequest();
        $context = $request->getContext();

        if (!$context) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $plugin = PluginRegistry::getPlugin('generic', 'xmleditorplugin');
        if (!$plugin) {
            return $response->withStatus(500)->withJsonError('api.500.internalServerError');
        }

        import('plugins.generic.xmlEditor.classes.JournalMetadataService');
        $metadataService = new JournalMetadataService($plugin);

        $metadata = $metadataService->getStoredMetadata($context->getId());

        if ($metadata === null) {
            return $response->withJson([
                'synced' => false,
                'message' => 'Metadata not yet synced. Call POST /sync-metadata first.',
            ], 200);
        }

        return $response->withJson([
            'synced' => true,
            'metadata' => $metadata,
        ], 200);
    }

    public function getDocument($slimRequest, $response, $args)
    {
        $submissionFileId = (int) $args['submissionFileId'];
        $submissionFile = Services::get('submissionFile')->get($submissionFileId);

        if (!$submissionFile) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $submission = Services::get('submission')->get($submissionFile->getData('submissionId'));
        if (!$submission) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        import('plugins.generic.xmlEditor.classes.DAR');
        $dar = new DAR();
        $request = $this->getRequest();

        $documentData = $dar->build($request, $submissionFile);

        return $response->withJson($documentData, 200);
    }

    public function saveDocument($slimRequest, $response, $args)
    {
        $submissionFileId = (int) $args['submissionFileId'];
        $submissionFile = Services::get('submissionFile')->get($submissionFileId);

        if (!$submissionFile) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $request = $this->getRequest();
        $context = $request->getContext();
        $submission = Services::get('submission')->get($submissionFile->getData('submissionId'));

        if (!$submission) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $body = $slimRequest->getParsedBody();
        if (empty($body)) {
            return $response->withStatus(400)->withJsonError('api.400.noContent');
        }

        $modifiedData = null;
        $images = [];

        if (isset($body['jatsXml'])) {
            $modifiedData = $body['jatsXml'];
            $images = isset($body['images']) ? $body['images'] : [];
        } else {
            $resources = [];
            if (isset($body['archive']['resources'])) {
                $resources = (array) $body['archive']['resources'];
            } elseif (isset($body['resources'])) {
                $resources = (array) $body['resources'];
            }

            if (empty($resources) || !isset($resources[DAR_MANUSCRIPT_FILE])) {
                return $response->withStatus(400)->withJsonError('api.400.noContent');
            }

            $manuscriptData = $resources[DAR_MANUSCRIPT_FILE];
            if (!is_array($manuscriptData) || !isset($manuscriptData['data'])) {
                return $response->withStatus(400)->withJsonError('api.400.noContent');
            }

            $modifiedData = $manuscriptData['data'];
        }

        if (empty($modifiedData)) {
            return $response->withStatus(400)->withJsonError('api.400.noContent');
        }

        $tmpfname = tempnam(sys_get_temp_dir(), 'xmleditor');
        file_put_contents($tmpfname, $modifiedData);

        import('lib.pkp.classes.file.FileManager');
        $fileManager = new FileManager();
        $extension = $fileManager->parseFileExtension($submissionFile->getData('path'));
        $submissionDir = Services::get('submissionFile')->getSubmissionDir(
            $context->getData('id'),
            $submission->getData('id')
        );
        $fileId = Services::get('file')->add(
            $tmpfname,
            $submissionDir . '/' . uniqid() . '.' . $extension
        );

        Services::get('submissionFile')->edit(
            $submissionFile,
            ['fileId' => $fileId, 'uploaderUserId' => $request->getUser()->getId()],
            $request
        );

        unlink($tmpfname);

        $dependentFiles = [];
        if (!empty($images)) {
            $formLocales = AppLocale::getSupportedFormLocales();
            $submissionFileDao = DAORegistry::getDAO('SubmissionFileDAO');

            foreach ($images as $image) {
                if (empty($image['filename']) || empty($image['data'])) {
                    continue;
                }

                $existingDependentFiles = Services::get('submissionFile')->getMany([
                    'assocTypes' => [ASSOC_TYPE_SUBMISSION_FILE],
                    'assocIds' => [$submissionFile->getId()],
                    'submissionIds' => [$submission->getId()],
                    'fileStages' => [SUBMISSION_FILE_DEPENDENT],
                    'includeDependentFiles' => true,
                ]);

                $existingFile = null;
                foreach ($existingDependentFiles as $depFile) {
                    $depFileName = $depFile->getLocalizedData('name');
                    if ($depFileName === $image['filename']) {
                        $existingFile = $depFile;
                        break;
                    }
                }

                $imageData = preg_replace('#^data:[^;]+;base64,#i', '', $image['data']);
                $imageBinary = base64_decode($imageData);

                if ($imageBinary === false) {
                    continue;
                }

                $tmpImageFile = tempnam(sys_get_temp_dir(), 'xmleditor_img_');
                file_put_contents($tmpImageFile, $imageBinary);

                $mimeType = isset($image['mimeType']) ? $image['mimeType'] : mime_content_type($tmpImageFile);
                $imgExtension = $fileManager->parseFileExtension($image['filename']);

                $imageFileId = Services::get('file')->add(
                    $tmpImageFile,
                    $submissionDir . '/' . uniqid() . '.' . $imgExtension
                );
                unlink($tmpImageFile);

                if ($existingFile) {
                    Services::get('submissionFile')->edit(
                        $existingFile,
                        ['fileId' => $imageFileId, 'uploaderUserId' => $request->getUser()->getId()],
                        $request
                    );

                    $dependentFiles[] = [
                        'filename' => $image['filename'],
                        'submissionFileId' => $existingFile->getId(),
                        'updated' => true,
                    ];
                } else {
                    $imageGenreId = $this->getImageGenreId($request, $imgExtension);
                    if (!$imageGenreId) {
                        continue;
                    }

                    $depSubmissionFile = $submissionFileDao->newDataObject();
                    $depSubmissionFile->setAllData([
                        'fileId' => $imageFileId,
                        'submissionId' => $submission->getId(),
                        'fileStage' => SUBMISSION_FILE_DEPENDENT,
                        'assocType' => ASSOC_TYPE_SUBMISSION_FILE,
                        'assocId' => $submissionFile->getId(),
                        'genreId' => $imageGenreId,
                        'name' => array_fill_keys(array_keys($formLocales), $image['filename']),
                        'mimetype' => $mimeType,
                        'uploaderUserId' => $request->getUser()->getId(),
                    ]);

                    $depSubmissionFile = Services::get('submissionFile')->add($depSubmissionFile, $request);

                    $dependentFiles[] = [
                        'filename' => $image['filename'],
                        'submissionFileId' => $depSubmissionFile->getId(),
                        'created' => true,
                    ];
                }
            }
        }

        return $response->withJson([
            'success' => true,
            'fileId' => $fileId,
            'dependentFiles' => $dependentFiles,
        ], 200);
    }

    public function getMedia($slimRequest, $response, $args)
    {
        $submissionFileId = (int) $args['submissionFileId'];
        $fileId = (int) $args['fileId'];

        $submissionFile = Services::get('submissionFile')->get($submissionFileId);

        if (!$submissionFile) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        if (!in_array($submissionFile->getData('mimetype'), ['text/xml', 'application/xml'])) {
            return $response->withStatus(400)->withJsonError('api.400.invalidRequest');
        }

        $dependentFiles = Services::get('submissionFile')->getMany([
            'assocTypes' => [ASSOC_TYPE_SUBMISSION_FILE],
            'assocIds' => [$submissionFileId],
            'submissionIds' => [$submissionFile->getData('submissionId')],
            'fileStages' => [SUBMISSION_FILE_DEPENDENT],
            'includeDependentFiles' => true,
        ]);

        $mediaFile = null;
        foreach ($dependentFiles as $dependentFile) {
            if ($dependentFile->getData('fileId') == $fileId) {
                $mediaFile = $dependentFile;
                break;
            }
        }

        if (!$mediaFile) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $mediaFileContent = Services::get('file')->fs->read($mediaFile->getData('path'));

        return $response
            ->withHeader('Content-Type', $mediaFile->getData('mimetype'))
            ->withHeader('Content-Length', strlen($mediaFileContent))
            ->write($mediaFileContent);
    }

    public function uploadMedia($slimRequest, $response, $args)
    {
        $submissionFileId = (int) $args['submissionFileId'];
        $submissionFile = Services::get('submissionFile')->get($submissionFileId);

        if (!$submissionFile) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $request = $this->getRequest();
        $context = $request->getContext();
        $submission = Services::get('submission')->get($submissionFile->getData('submissionId'));

        if (!$submission) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $body = $slimRequest->getParsedBody();
        $media = isset($body['media']) ? $body['media'] : $body;

        if (empty($media) || !isset($media['data']) || !isset($media['fileName'])) {
            return $response->withStatus(400)->withJsonError('api.400.noContent');
        }

        import('lib.pkp.classes.file.FileManager');
        $fileManager = new FileManager();
        $extension = $fileManager->parseFileExtension($media['fileName']);

        $genreId = $this->getImageGenreId($request, $extension);
        if (!$genreId) {
            return $response->withStatus(400)->withJsonError('api.400.invalidRequest');
        }

        $mediaBlob = base64_decode(preg_replace('#^data:\w+/\w+;base64,#i', '', $media['data']));
        $tempMediaFile = tempnam(sys_get_temp_dir(), 'xmleditor');
        file_put_contents($tempMediaFile, $mediaBlob);

        $formLocales = AppLocale::getSupportedFormLocales();
        $submissionDir = Services::get('submissionFile')->getSubmissionDir(
            $context->getData('id'),
            $submission->getData('id')
        );
        $fileId = Services::get('file')->add(
            $tempMediaFile,
            $submissionDir . '/' . uniqid() . '.' . $extension
        );
        unlink($tempMediaFile);

        $newSubmissionFile = DAORegistry::getDao('SubmissionFileDAO')->newDataObject();
        $newSubmissionFile->setData('fileId', $fileId);
        $mediaFileName = !empty($media['fileName']) ? $media['fileName'] : 'media_' . date('YmdHis') . '.' . $extension;
        $newSubmissionFile->setData('name', array_fill_keys(array_keys($formLocales), $mediaFileName));
        $newSubmissionFile->setData('submissionId', $submission->getData('id'));
        $newSubmissionFile->setData('uploaderUserId', $request->getUser()->getId());
        $newSubmissionFile->setData('assocType', ASSOC_TYPE_SUBMISSION_FILE);
        $newSubmissionFile->setData('assocId', $submissionFile->getData('id'));
        $newSubmissionFile->setData('genreId', $genreId);
        $newSubmissionFile->setData('fileStage', SUBMISSION_FILE_DEPENDENT);

        $newSubmissionFile = Services::get('submissionFile')->add($newSubmissionFile, $request);

        return $response->withJson([
            'success' => true,
            'submissionFileId' => $newSubmissionFile->getId(),
            'fileId' => $fileId,
        ], 201);
    }

    public function deleteMedia($slimRequest, $response, $args)
    {
        $submissionFileId = (int) $args['submissionFileId'];
        $fileId = (int) $args['fileId'];

        $submissionFile = Services::get('submissionFile')->get($submissionFileId);

        if (!$submissionFile) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $dependentFiles = Services::get('submissionFile')->getMany([
            'assocTypes' => [ASSOC_TYPE_SUBMISSION_FILE],
            'assocIds' => [$submissionFileId],
            'submissionIds' => [$submissionFile->getData('submissionId')],
            'fileStages' => [SUBMISSION_FILE_DEPENDENT],
            'includeDependentFiles' => true,
        ]);

        foreach ($dependentFiles as $dependentFile) {
            if ($dependentFile->getData('fileId') == $fileId) {
                Services::get('submissionFile')->delete($dependentFile);
                return $response->withJson(['success' => true], 200);
            }
        }

        return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
    }

    public function convertDocxToJats($slimRequest, $response, $args)
    {
        $submissionFileId = (int) $args['submissionFileId'];
        $submissionFile = Services::get('submissionFile')->get($submissionFileId);

        if (!$submissionFile) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $mimeType = $submissionFile->getData('mimetype');
        if ($mimeType !== 'application/vnd.openxmlformats-officedocument.wordprocessingml.document') {
            return $response->withStatus(400)->withJsonError('api.400.invalidRequest');
        }

        $request = $this->getRequest();
        $context = $request->getContext();
        $submission = Services::get('submission')->get($submissionFile->getData('submissionId'));

        if (!$submission) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        try {
            require_once dirname(__FILE__) . '/../../../lib/docxToJats/vendor/autoload.php';

            import('lib.pkp.classes.file.PrivateFileManager');
            $fileManager = new PrivateFileManager();
            $filePath = $fileManager->getBasePath() . '/' . $submissionFile->getData('path');

            $docxArchive = new \docx2jats\DOCXArchive($filePath);
            $jatsDocument = new \docx2jats\jats\Document($docxArchive);
            $jatsXML = $jatsDocument->saveXML();

            $tmpfname = tempnam(sys_get_temp_dir(), 'xmleditor');
            file_put_contents($tmpfname, $jatsXML);

            $submissionDir = Services::get('submissionFile')->getSubmissionDir(
                $context->getData('id'),
                $submission->getData('id')
            );
            $newFileId = Services::get('file')->add(
                $tmpfname,
                $submissionDir . '/' . uniqid() . '.xml'
            );

            $newName = [];
            $existingNames = $submissionFile->getData('name');
            $formLocales = AppLocale::getSupportedFormLocales();

            if (!empty($existingNames)) {
                foreach ($existingNames as $localeKey => $name) {
                    $newName[$localeKey] = pathinfo($name, PATHINFO_FILENAME) . '.xml';
                }
            } else {
                $defaultName = 'manuscript_' . date('YmdHis') . '.xml';
                $newName = array_fill_keys(array_keys($formLocales), $defaultName);
            }

            $submissionFileDao = DAORegistry::getDAO('SubmissionFileDAO');
            $newSubmissionFile = $submissionFileDao->newDataObject();
            $newSubmissionFile->setAllData([
                'fileId' => $newFileId,
                'assocType' => $submissionFile->getData('assocType'),
                'assocId' => $submissionFile->getData('assocId'),
                'fileStage' => $submissionFile->getData('fileStage'),
                'mimetype' => 'application/xml',
                'locale' => $submissionFile->getData('locale'),
                'genreId' => $submissionFile->getData('genreId'),
                'name' => $newName,
                'submissionId' => $submission->getData('id'),
            ]);

            $newSubmissionFile = Services::get('submissionFile')->add($newSubmissionFile, $request);
            unlink($tmpfname);

            $mediaData = $docxArchive->getMediaFilesContent();
            if (!empty($mediaData)) {
                $this->attachImagesFromDocx($request, $submission, $newSubmissionFile, $mediaData);
            }

            return $response->withJson([
                'success' => true,
                'submissionFileId' => $newSubmissionFile->getId(),
                'fileId' => $newFileId,
            ], 201);
        } catch (Exception $e) {
            error_log('XML Editor DOCX conversion error: ' . $e->getMessage());
            return $response->withStatus(500)->withJsonError('api.500.internalServerError');
        }
    }

    public function convertJatsToJats($slimRequest, $response, $args)
    {
        $submissionFileId = (int) $args['submissionFileId'];
        $submissionFile = Services::get('submissionFile')->get($submissionFileId);

        if (!$submissionFile) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $mimeType = $submissionFile->getData('mimetype');
        if (!in_array(strtolower($mimeType), ['text/xml', 'application/xml'])) {
            return $response->withStatus(400)->withJsonError('api.400.invalidRequest');
        }

        $request = $this->getRequest();
        $context = $request->getContext();
        $submission = Services::get('submission')->get($submissionFile->getData('submissionId'));

        if (!$submission) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $body = $slimRequest->getParsedBody();

        try {
            require_once dirname(__FILE__) . '/../../../lib/jatsConverter/vendor/autoload.php';

            import('lib.pkp.classes.file.PrivateFileManager');
            $fileManager = new PrivateFileManager();
            $filePath = $fileManager->getBasePath() . '/' . $submissionFile->getData('path');

            $plugin = PluginRegistry::getPlugin('generic', 'xmleditorplugin');
            $reorderReferences = $body['reorderReferences'] ?? (bool) $plugin->getSetting($context->getId(), 'reorderReferences');
            $splitReferences = $body['splitReferences'] ?? (bool) $plugin->getSetting($context->getId(), 'splitReferences');
            $processBrackets = $body['processBrackets'] ?? (bool) $plugin->getSetting($context->getId(), 'processBrackets');

            $tmpInputFile = tempnam(sys_get_temp_dir(), 'jats_input_');
            copy($filePath, $tmpInputFile);
            $tmpOutputFile = tempnam(sys_get_temp_dir(), 'jats_output_');

            $converterFactory = new \Withanage\JatsConverter\Factory\JatsConverterFactory();
            $converter = $converterFactory->create(
                '1.3',
                null,
                null,
                null,
                false,
                $splitReferences,
                $reorderReferences,
                false,
                'crossref',
                null,
                [],
                $processBrackets
            );

            $result = $converter->convert($tmpInputFile, $tmpOutputFile);

            if (!$result->isSuccess()) {
                unlink($tmpInputFile);
                unlink($tmpOutputFile);
                return $response->withStatus(500)->withJsonError('api.500.internalServerError');
            }

            $submissionDir = Services::get('submissionFile')->getSubmissionDir(
                $context->getData('id'),
                $submission->getData('id')
            );
            $newFileId = Services::get('file')->add(
                $tmpOutputFile,
                $submissionDir . '/' . uniqid() . '_converted.xml'
            );

            $newName = [];
            $existingNames = $submissionFile->getData('name');
            $formLocales = AppLocale::getSupportedFormLocales();

            if (!empty($existingNames)) {
                foreach ($existingNames as $localeKey => $name) {
                    $baseName = pathinfo($name, PATHINFO_FILENAME);
                    $newName[$localeKey] = $baseName . '_converted.xml';
                }
            } else {
                $defaultName = 'manuscript_converted_' . date('YmdHis') . '.xml';
                $newName = array_fill_keys(array_keys($formLocales), $defaultName);
            }

            $submissionFileDao = DAORegistry::getDAO('SubmissionFileDAO');
            $newSubmissionFile = $submissionFileDao->newDataObject();
            $newSubmissionFile->setAllData([
                'fileId' => $newFileId,
                'assocType' => $submissionFile->getData('assocType'),
                'assocId' => $submissionFile->getData('assocId'),
                'fileStage' => $submissionFile->getData('fileStage'),
                'mimetype' => 'application/xml',
                'locale' => $submissionFile->getData('locale'),
                'genreId' => $submissionFile->getData('genreId'),
                'name' => $newName,
                'submissionId' => $submission->getData('id'),
            ]);

            $newSubmissionFile = Services::get('submissionFile')->add($newSubmissionFile, $request);

            $this->copyDependentFiles($request, $submission, $submissionFile, $newSubmissionFile, $context);

            unlink($tmpInputFile);
            unlink($tmpOutputFile);

            return $response->withJson([
                'success' => true,
                'submissionFileId' => $newSubmissionFile->getId(),
                'fileId' => $newFileId,
                'messages' => $result->getMessages(),
            ], 201);
        } catch (Exception $e) {
            error_log('XML Editor JATS conversion error: ' . $e->getMessage());
            return $response->withStatus(500)->withJsonError('api.500.internalServerError');
        }
    }

    /**
     * Create a production-ready submission file (fileStage=11) with optional
     * dependent images. Does NOT create an article_galleys row. Use this from
     * the editor's "Save" flow; reserve createGalley for publish-time.
     *
     * POST /api/v1/xmlEditor/production-file/{submissionId}
     * Body: { jatsXml: string, images?: [{filename, data, mimeType}] }
     */
    public function createProductionFile($slimRequest, $response, $args)
    {
        $submissionId = (int) $args['submissionId'];
        $submission = Services::get('submission')->get($submissionId);

        if (!$submission) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $request = $this->getRequest();
        $context = $request->getContext();
        $body = $slimRequest->getParsedBody();

        if (empty($body['jatsXml'])) {
            return $response->withStatus(400)->withJsonError('api.400.noContent');
        }

        $jatsXml = $body['jatsXml'];
        $images = $body['images'] ?? [];

        try {
            $formLocales = AppLocale::getSupportedFormLocales();
            $submissionDir = Services::get('submissionFile')->getSubmissionDir(
                $context->getData('id'),
                $submissionId
            );

            $tmpXmlFile = tempnam(sys_get_temp_dir(), 'prodfile_');
            file_put_contents($tmpXmlFile, $jatsXml);

            $xmlFileId = Services::get('file')->add(
                $tmpXmlFile,
                $submissionDir . '/' . uniqid() . '.xml'
            );
            unlink($tmpXmlFile);

            $submissionFileDao = DAORegistry::getDAO('SubmissionFileDAO');
            $xmlSubmissionFile = $submissionFileDao->newDataObject();

            $xmlGenreId = $this->getXmlGenreId($request);
            $xmlFileName = 'article_' . $submissionId . '.xml';

            $xmlSubmissionFile->setAllData([
                'fileId' => $xmlFileId,
                'submissionId' => $submissionId,
                'fileStage' => SUBMISSION_FILE_PRODUCTION_READY,
                'genreId' => $xmlGenreId,
                'name' => array_fill_keys(array_keys($formLocales), $xmlFileName),
                'mimetype' => 'text/xml',
                'uploaderUserId' => $request->getUser()->getId(),
            ]);

            $xmlSubmissionFile = Services::get('submissionFile')->add($xmlSubmissionFile, $request);

            $dependentFiles = [];
            foreach ($images as $image) {
                if (empty($image['filename']) || empty($image['data'])) {
                    continue;
                }

                $imageData = preg_replace('#^data:[^;]+;base64,#i', '', $image['data']);
                $imageBinary = base64_decode($imageData);

                if ($imageBinary === false) {
                    continue;
                }

                $tmpImageFile = tempnam(sys_get_temp_dir(), 'prodfile_img_');
                file_put_contents($tmpImageFile, $imageBinary);

                $mimeType = $image['mimeType'] ?? mime_content_type($tmpImageFile);

                import('lib.pkp.classes.file.FileManager');
                $fileManager = new FileManager();
                $extension = $fileManager->parseFileExtension($image['filename']);

                $imageFileId = Services::get('file')->add(
                    $tmpImageFile,
                    $submissionDir . '/' . uniqid() . '.' . $extension
                );
                unlink($tmpImageFile);

                $imageGenreId = $this->getImageGenreId($request, $extension);
                if (!$imageGenreId) {
                    continue;
                }

                $depSubmissionFile = $submissionFileDao->newDataObject();
                $depSubmissionFile->setAllData([
                    'fileId' => $imageFileId,
                    'submissionId' => $submissionId,
                    'fileStage' => SUBMISSION_FILE_DEPENDENT,
                    'assocType' => ASSOC_TYPE_SUBMISSION_FILE,
                    'assocId' => $xmlSubmissionFile->getId(),
                    'genreId' => $imageGenreId,
                    'name' => array_fill_keys(array_keys($formLocales), $image['filename']),
                    'mimetype' => $mimeType,
                    'uploaderUserId' => $request->getUser()->getId(),
                ]);

                $depSubmissionFile = Services::get('submissionFile')->add($depSubmissionFile, $request);

                $dependentFiles[] = [
                    'filename' => $image['filename'],
                    'submissionFileId' => $depSubmissionFile->getId(),
                ];
            }

            return $response->withJson([
                'success' => true,
                'submissionFileId' => $xmlSubmissionFile->getId(),
                'dependentFiles' => $dependentFiles,
            ], 201);
        } catch (\Throwable $e) {
            error_log('XML Editor createProductionFile error: ' . $e->getMessage()
                . ' in ' . $e->getFile() . ':' . $e->getLine()
                . "\n" . $e->getTraceAsString());
            return $response->withStatus(500)->withJson([
                'success' => false,
                'error' => 'createProductionFile failed: ' . $e->getMessage(),
                'detail' => $e->getFile() . ':' . $e->getLine(),
            ]);
        }
    }

    public function createGalley($slimRequest, $response, $args)
    {
        $submissionId = (int) $args['submissionId'];
        $submission = Services::get('submission')->get($submissionId);

        if (!$submission) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $request = $this->getRequest();
        $context = $request->getContext();
        $body = $slimRequest->getParsedBody();

        if (empty($body['jatsXml'])) {
            return $response->withStatus(400)->withJsonError('api.400.noContent');
        }

        $jatsXml = $body['jatsXml'];
        $images = $body['images'] ?? [];
        $label = $body['label'] ?? 'XML';
        $locale = $body['locale'] ?? $submission->getData('locale');
        $publicationId = $body['publicationId'] ?? null;

        if ($publicationId) {
            $publication = Services::get('publication')->get($publicationId);
            if (!$publication || $publication->getData('submissionId') != $submissionId) {
                return $response->withStatus(400)->withJsonError('api.400.invalidRequest');
            }
        } else {
            $publication = $submission->getCurrentPublication();
        }

        if (!$publication) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        if ($publication->getData('status') == STATUS_PUBLISHED) {
            return $response->withStatus(400)->withJsonError('api.400.invalidRequest');
        }

        try {
            $formLocales = AppLocale::getSupportedFormLocales();
            $submissionDir = Services::get('submissionFile')->getSubmissionDir(
                $context->getData('id'),
                $submissionId
            );

            $tmpXmlFile = tempnam(sys_get_temp_dir(), 'jats_galley_');
            file_put_contents($tmpXmlFile, $jatsXml);

            $xmlFileId = Services::get('file')->add(
                $tmpXmlFile,
                $submissionDir . '/' . uniqid() . '.xml'
            );
            unlink($tmpXmlFile);

            $submissionFileDao = DAORegistry::getDAO('SubmissionFileDAO');
            $xmlSubmissionFile = $submissionFileDao->newDataObject();

            $xmlGenreId = $this->getXmlGenreId($request);
            $xmlFileName = 'article_' . $submissionId . '.xml';

            $xmlSubmissionFile->setAllData([
                'fileId' => $xmlFileId,
                'submissionId' => $submissionId,
                'fileStage' => SUBMISSION_FILE_PRODUCTION_READY,
                'genreId' => $xmlGenreId,
                'name' => array_fill_keys(array_keys($formLocales), $xmlFileName),
                'mimetype' => 'text/xml',
                'uploaderUserId' => $request->getUser()->getId(),
            ]);

            $xmlSubmissionFile = Services::get('submissionFile')->add($xmlSubmissionFile, $request);

            $dependentFiles = [];
            foreach ($images as $image) {
                if (empty($image['filename']) || empty($image['data'])) {
                    continue;
                }

                $imageData = preg_replace('#^data:[^;]+;base64,#i', '', $image['data']);
                $imageBinary = base64_decode($imageData);

                if ($imageBinary === false) {
                    continue;
                }

                $tmpImageFile = tempnam(sys_get_temp_dir(), 'jats_img_');
                file_put_contents($tmpImageFile, $imageBinary);

                $mimeType = $image['mimeType'] ?? mime_content_type($tmpImageFile);

                import('lib.pkp.classes.file.FileManager');
                $fileManager = new FileManager();
                $extension = $fileManager->parseFileExtension($image['filename']);

                $imageFileId = Services::get('file')->add(
                    $tmpImageFile,
                    $submissionDir . '/' . uniqid() . '.' . $extension
                );
                unlink($tmpImageFile);

                $imageGenreId = $this->getImageGenreId($request, $extension);
                if (!$imageGenreId) {
                    continue;
                }

                $depSubmissionFile = $submissionFileDao->newDataObject();
                $depSubmissionFile->setAllData([
                    'fileId' => $imageFileId,
                    'submissionId' => $submissionId,
                    'fileStage' => SUBMISSION_FILE_DEPENDENT,
                    'assocType' => ASSOC_TYPE_SUBMISSION_FILE,
                    'assocId' => $xmlSubmissionFile->getId(),
                    'genreId' => $imageGenreId,
                    'name' => array_fill_keys(array_keys($formLocales), $image['filename']),
                    'mimetype' => $mimeType,
                    'uploaderUserId' => $request->getUser()->getId(),
                ]);

                $depSubmissionFile = Services::get('submissionFile')->add($depSubmissionFile, $request);

                $dependentFiles[] = [
                    'filename' => $image['filename'],
                    'submissionFileId' => $depSubmissionFile->getId(),
                ];
            }

            import('classes.article.ArticleGalley');
            $galleyDao = DAORegistry::getDAO('ArticleGalleyDAO');
            $galley = $galleyDao->newDataObject();

            $galley->setData('publicationId', $publication->getId());
            $galley->setData('submissionFileId', $xmlSubmissionFile->getId());
            $galley->setData('label', $label);
            $galley->setData('locale', $locale);

            $existingGalleys = $galleyDao->getByPublicationId($publication->getId());
            $seq = 0;
            while ($existingGalley = $existingGalleys->next()) {
                $seq = max($seq, $existingGalley->getSequence());
            }
            $galley->setSequence($seq + 1);

            $galleyId = $galleyDao->insertObject($galley);

            return $response->withJson([
                'success' => true,
                'galleyId' => $galleyId,
                'submissionFileId' => $xmlSubmissionFile->getId(),
                'dependentFiles' => $dependentFiles,
            ], 201);
        } catch (Exception $e) {
            error_log('XML Editor createGalley error: ' . $e->getMessage());
            return $response->withStatus(500)->withJsonError('api.500.internalServerError');
        }
    }

    public function createMultipleGalleys($slimRequest, $response, $args)
    {
        $submissionId = (int) $args['submissionId'];
        $submission = Services::get('submission')->get($submissionId);

        if (!$submission) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $request = $this->getRequest();
        $context = $request->getContext();
        $body = $slimRequest->getParsedBody();

        if (empty($body['jatsXml'])) {
            return $response->withStatus(400)->withJsonError('api.400.noContent');
        }

        $jatsXml = $body['jatsXml'];
        $images = $body['images'] ?? [];
        $locale = $body['locale'] ?? $submission->getData('locale');
        $publicationId = $body['publicationId'] ?? null;

        $formats = $body['formats'] ?? [['format' => 'xml', 'label' => 'XML']];

        $htmlContent = $body['htmlContent'] ?? null;

        $pdfContent = $body['pdfContent'] ?? null;

        $createProductionFiles = $body['createProductionFiles'] ?? true;

        $fileStage = $createProductionFiles ? SUBMISSION_FILE_PRODUCTION_READY : SUBMISSION_FILE_PROOF;

        if ($publicationId) {
            $publication = Services::get('publication')->get($publicationId);
            if (!$publication || $publication->getData('submissionId') != $submissionId) {
                return $response->withStatus(400)->withJsonError('api.400.invalidRequest');
            }
        } else {
            $publication = $submission->getCurrentPublication();
        }

        if (!$publication) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        if ($publication->getData('status') == STATUS_PUBLISHED) {
            return $response->withStatus(400)->withJsonError('api.400.invalidRequest');
        }

        $results = [];
        $formLocales = AppLocale::getSupportedFormLocales();
        $submissionDir = Services::get('submissionFile')->getSubmissionDir(
            $context->getData('id'),
            $submissionId
        );
        $submissionFileDao = DAORegistry::getDAO('SubmissionFileDAO');
        $galleyDao = DAORegistry::getDAO('ArticleGalleyDAO');

        $existingGalleys = $galleyDao->getByPublicationId($publication->getId());
        $seq = 0;
        while ($existingGalley = $existingGalleys->next()) {
            $seq = max($seq, $existingGalley->getSequence());
        }

        foreach ($formats as $formatConfig) {
            $format = $formatConfig['format'] ?? 'xml';
            $label = $formatConfig['label'] ?? strtoupper($format);

            try {
                $seq++;
                $result = [
                    'format' => $format,
                    'label' => $label,
                    'success' => false,
                ];

                if ($format === 'xml') {
                    $result = $this->createSingleGalley(
                        $request, $submission, $publication, $submissionDir,
                        $jatsXml, 'text/xml', '.xml', $label, $locale, $seq,
                        $images, $formLocales, $submissionFileDao, $galleyDao
                    );
                } elseif ($format === 'html') {
                    $content = $htmlContent ?: $jatsXml;
                    $result = $this->createSingleGalley(
                        $request, $submission, $publication, $submissionDir,
                        $content, 'text/html', '.html', $label, $locale, $seq,
                        $images, $formLocales, $submissionFileDao, $galleyDao
                    );
                } elseif ($format === 'pdf') {
                    if ($pdfContent) {
                        $pdfBinary = base64_decode($pdfContent);
                        $result = $this->createSingleGalley(
                            $request, $submission, $publication, $submissionDir,
                            $pdfBinary, 'application/pdf', '.pdf', $label, $locale, $seq,
                            [], $formLocales, $submissionFileDao, $galleyDao, true
                        );
                    } else {
                        $result = [
                            'format' => 'pdf',
                            'label' => $label,
                            'success' => false,
                            'error' => 'PDF content not provided',
                        ];
                    }
                }

                $result['format'] = $format;
                $result['label'] = $label;
                $results[] = $result;

            } catch (Exception $e) {
                error_log('XML Editor createMultipleGalleys error for ' . $format . ': ' . $e->getMessage());
                $results[] = [
                    'format' => $format,
                    'label' => $label,
                    'success' => false,
                    'error' => $e->getMessage(),
                ];
            }
        }

        $anySuccess = false;
        foreach ($results as $r) {
            if ($r['success']) {
                $anySuccess = true;
                break;
            }
        }

        return $response->withJson([
            'success' => $anySuccess,
            'results' => $results,
        ], $anySuccess ? 201 : 500);
    }

    public function createHtmlGalley($slimRequest, $response, $args)
    {
        $submissionId = (int) $args['submissionId'];
        $submission = Services::get('submission')->get($submissionId);

        if (!$submission) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $request = $this->getRequest();
        $context = $request->getContext();
        $body = $slimRequest->getParsedBody();

        if (empty($body['htmlContent'])) {
            return $response->withStatus(400)->withJsonError('api.400.noContent');
        }

        $htmlContent = $body['htmlContent'];
        $images = $body['images'] ?? [];
        $label = $body['label'] ?? 'HTML';
        $locale = $body['locale'] ?? $submission->getData('locale');
        $publicationId = $body['publicationId'] ?? null;

        if ($publicationId) {
            $publication = Services::get('publication')->get($publicationId);
            if (!$publication || $publication->getData('submissionId') != $submissionId) {
                return $response->withStatus(400)->withJsonError('api.400.invalidRequest');
            }
        } else {
            $publication = $submission->getCurrentPublication();
        }

        if (!$publication) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        try {
            $formLocales = AppLocale::getSupportedFormLocales();
            $submissionDir = Services::get('submissionFile')->getSubmissionDir(
                $context->getData('id'),
                $submissionId
            );
            $submissionFileDao = DAORegistry::getDAO('SubmissionFileDAO');
            $galleyDao = DAORegistry::getDAO('ArticleGalleyDAO');

            $tmpHtmlFile = tempnam(sys_get_temp_dir(), 'html_galley_');
            file_put_contents($tmpHtmlFile, $htmlContent);

            $htmlFileId = Services::get('file')->add(
                $tmpHtmlFile,
                $submissionDir . '/' . uniqid() . '.html'
            );
            unlink($tmpHtmlFile);

            $htmlGenreId = $this->getGenreIdForMimeType($request, 'text/html');
            $htmlFileName = 'article_' . $submissionId . '.html';

            $htmlSubmissionFile = $submissionFileDao->newDataObject();
            $htmlSubmissionFile->setAllData([
                'fileId' => $htmlFileId,
                'submissionId' => $submissionId,
                'fileStage' => SUBMISSION_FILE_PRODUCTION_READY,
                'genreId' => $htmlGenreId,
                'name' => array_fill_keys(array_keys($formLocales), $htmlFileName),
                'mimetype' => 'text/html',
                'uploaderUserId' => $request->getUser()->getId(),
            ]);

            $htmlSubmissionFile = Services::get('submissionFile')->add($htmlSubmissionFile, $request);
            $htmlSubmissionFileId = $htmlSubmissionFile->getId();

            $dependentFiles = [];
            $imageMapping = [];

            import('lib.pkp.classes.file.FileManager');
            $fileManager = new FileManager();

            foreach ($images as $image) {
                if (empty($image['filename']) || empty($image['data'])) {
                    continue;
                }

                $imageData = preg_replace('#^data:[^;]+;base64,#i', '', $image['data']);
                $imageBinary = base64_decode($imageData);

                if ($imageBinary === false) {
                    continue;
                }

                $tmpImageFile = tempnam(sys_get_temp_dir(), 'html_img_');
                file_put_contents($tmpImageFile, $imageBinary);

                $mimeType = $image['mimeType'] ?? mime_content_type($tmpImageFile);
                $imgExtension = $fileManager->parseFileExtension($image['filename']);

                $imageFileId = Services::get('file')->add(
                    $tmpImageFile,
                    $submissionDir . '/' . uniqid() . '.' . $imgExtension
                );
                unlink($tmpImageFile);

                $imageGenreId = $this->getImageGenreId($request, $imgExtension);
                if (!$imageGenreId) {
                    continue;
                }

                $depSubmissionFile = $submissionFileDao->newDataObject();
                $depSubmissionFile->setAllData([
                    'fileId' => $imageFileId,
                    'submissionId' => $submissionId,
                    'fileStage' => SUBMISSION_FILE_DEPENDENT,
                    'assocType' => ASSOC_TYPE_SUBMISSION_FILE,
                    'assocId' => $htmlSubmissionFileId,
                    'genreId' => $imageGenreId,
                    'name' => array_fill_keys(array_keys($formLocales), $image['filename']),
                    'mimetype' => $mimeType,
                    'uploaderUserId' => $request->getUser()->getId(),
                ]);

                $depSubmissionFile = Services::get('submissionFile')->add($depSubmissionFile, $request);
                $depFileId = $depSubmissionFile->getId();

                $fileUrl = $image['filename'];

                $dependentFiles[] = [
                    'filename' => $image['filename'],
                    'submissionFileId' => $depFileId,
                    'fileUrl' => $fileUrl,
                ];

                $imageMapping[$image['filename']] = $fileUrl;
            }

            import('classes.article.ArticleGalley');
            $galley = $galleyDao->newDataObject();

            $existingGalleys = $galleyDao->getByPublicationId($publication->getId());
            $seq = 0;
            while ($existingGalley = $existingGalleys->next()) {
                $seq = max($seq, $existingGalley->getSequence());
            }

            $galley->setData('publicationId', $publication->getId());
            $galley->setData('submissionFileId', $htmlSubmissionFileId);
            $galley->setData('label', $label);
            $galley->setData('locale', $locale);
            $galley->setSequence($seq + 1);

            $galleyId = $galleyDao->insertObject($galley);

            return $response->withJson([
                'success' => true,
                'galleyId' => $galleyId,
                'submissionFileId' => $htmlSubmissionFileId,
                'dependentFiles' => $dependentFiles,
                'message' => 'HTML galley created with ' . count($dependentFiles) . ' dependent images',
            ], 201);

        } catch (Exception $e) {
            error_log('XML Editor createHtmlGalley error: ' . $e->getMessage());
            return $response->withStatus(500)->withJsonError('api.500.internalServerError');
        }
    }

    public function uploadDependentFile($slimRequest, $response, $args)
    {
        $submissionId = (int) $args['submissionId'];
        $submission = Services::get('submission')->get($submissionId);

        if (!$submission) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $request = $this->getRequest();
        $context = $request->getContext();
        $body = $slimRequest->getParsedBody();

        $parentFileId = (int) ($body['parentFileId'] ?? 0);
        $filename = $body['filename'] ?? '';
        $data = $body['data'] ?? '';
        $mimeType = $body['mimeType'] ?? '';

        if (!$parentFileId || !$filename || !$data) {
            return $response->withStatus(400)->withJsonError('api.400.noContent');
        }

        $parentFile = Services::get('submissionFile')->get($parentFileId);
        if (!$parentFile || $parentFile->getData('submissionId') != $submissionId) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        try {
            $formLocales = AppLocale::getSupportedFormLocales();
            $submissionDir = Services::get('submissionFile')->getSubmissionDir(
                $context->getData('id'),
                $submissionId
            );
            $submissionFileDao = DAORegistry::getDAO('SubmissionFileDAO');

            $imageData = preg_replace('#^data:[^;]+;base64,#i', '', $data);
            $imageBinary = base64_decode($imageData);

            if ($imageBinary === false) {
                return $response->withStatus(400)->withJsonError('api.400.invalidRequest');
            }

            $tmpImageFile = tempnam(sys_get_temp_dir(), 'dep_file_');
            file_put_contents($tmpImageFile, $imageBinary);

            if (empty($mimeType)) {
                $mimeType = mime_content_type($tmpImageFile);
            }

            import('lib.pkp.classes.file.FileManager');
            $fileManager = new FileManager();
            $extension = $fileManager->parseFileExtension($filename);

            $fileId = Services::get('file')->add(
                $tmpImageFile,
                $submissionDir . '/' . uniqid() . '.' . $extension
            );
            unlink($tmpImageFile);

            $genreId = $this->getImageGenreId($request, $extension);
            if (!$genreId) {
                $genreDao = DAORegistry::getDAO('GenreDAO');
                $genres = $genreDao->getByDependenceAndContextId(true, $context->getId());
                $genre = $genres->next();
                $genreId = $genre ? $genre->getId() : null;
            }

            if (!$genreId) {
                return $response->withStatus(400)->withJsonError('api.400.invalidRequest');
            }

            $depSubmissionFile = $submissionFileDao->newDataObject();
            $depSubmissionFile->setAllData([
                'fileId' => $fileId,
                'submissionId' => $submissionId,
                'fileStage' => SUBMISSION_FILE_DEPENDENT,
                'assocType' => ASSOC_TYPE_SUBMISSION_FILE,
                'assocId' => $parentFileId,
                'genreId' => $genreId,
                'name' => array_fill_keys(array_keys($formLocales), $filename),
                'mimetype' => $mimeType,
                'uploaderUserId' => $request->getUser()->getId(),
            ]);

            $depSubmissionFile = Services::get('submissionFile')->add($depSubmissionFile, $request);

            $fileUrl = $filename;

            return $response->withJson([
                'success' => true,
                'submissionFileId' => $depSubmissionFile->getId(),
                'fileId' => $fileId,
                'fileUrl' => $fileUrl,
            ], 201);

        } catch (Exception $e) {
            error_log('XML Editor uploadDependentFile error: ' . $e->getMessage());
            return $response->withStatus(500)->withJsonError('api.500.internalServerError');
        }
    }

    public function updateGalleyFile($slimRequest, $response, $args)
    {
        $submissionId = (int) $args['submissionId'];
        $submissionFileId = (int) $args['submissionFileId'];

        $submission = Services::get('submission')->get($submissionId);
        if (!$submission) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $submissionFile = Services::get('submissionFile')->get($submissionFileId);
        if (!$submissionFile || $submissionFile->getData('submissionId') != $submissionId) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $request = $this->getRequest();
        $context = $request->getContext();
        $body = $slimRequest->getParsedBody();

        $content = $body['content'] ?? '';
        $contentType = $body['contentType'] ?? $submissionFile->getData('mimetype');

        if (empty($content)) {
            return $response->withStatus(400)->withJsonError('api.400.noContent');
        }

        try {
            $tmpFile = tempnam(sys_get_temp_dir(), 'galley_update_');
            file_put_contents($tmpFile, $content);

            import('lib.pkp.classes.file.FileManager');
            $fileManager = new FileManager();
            $extension = $fileManager->parseFileExtension($submissionFile->getData('path'));

            $submissionDir = Services::get('submissionFile')->getSubmissionDir(
                $context->getData('id'),
                $submissionId
            );

            $newFileId = Services::get('file')->add(
                $tmpFile,
                $submissionDir . '/' . uniqid() . '.' . $extension
            );
            unlink($tmpFile);

            Services::get('submissionFile')->edit(
                $submissionFile,
                [
                    'fileId' => $newFileId,
                    'uploaderUserId' => $request->getUser()->getId(),
                ],
                $request
            );

            return $response->withJson([
                'success' => true,
                'fileId' => $newFileId,
                'submissionFileId' => $submissionFileId,
            ], 200);

        } catch (Exception $e) {
            error_log('XML Editor updateGalleyFile error: ' . $e->getMessage());
            return $response->withStatus(500)->withJsonError('api.500.internalServerError');
        }
    }

    private function createSingleGalley(
        $request, $submission, $publication, $submissionDir,
        $content, $mimeType, $extension, $label, $locale, $seq,
        $images, $formLocales, $submissionFileDao, $galleyDao, $isBinary = false
    ) {
        $submissionId = $submission->getId();

        $tmpFile = tempnam(sys_get_temp_dir(), 'galley_');
        if ($isBinary) {
            file_put_contents($tmpFile, $content);
        } else {
            file_put_contents($tmpFile, $content);
        }

        $fileId = Services::get('file')->add(
            $tmpFile,
            $submissionDir . '/' . uniqid() . $extension
        );
        unlink($tmpFile);

        $genreId = $this->getGenreIdForMimeType($request, $mimeType);
        $fileName = 'article_' . $submissionId . $extension;

        $submissionFile = $submissionFileDao->newDataObject();
        $submissionFile->setAllData([
            'fileId' => $fileId,
            'submissionId' => $submissionId,
            'fileStage' => SUBMISSION_FILE_PRODUCTION_READY,
            'genreId' => $genreId,
            'name' => array_fill_keys(array_keys($formLocales), $fileName),
            'mimetype' => $mimeType,
            'uploaderUserId' => $request->getUser()->getId(),
        ]);

        $submissionFile = Services::get('submissionFile')->add($submissionFile, $request);

        $dependentFiles = [];
        if (!$isBinary && !empty($images)) {
            import('lib.pkp.classes.file.FileManager');
            $fileManager = new FileManager();

            foreach ($images as $image) {
                if (empty($image['filename']) || empty($image['data'])) {
                    continue;
                }

                $imageData = preg_replace('#^data:[^;]+;base64,#i', '', $image['data']);
                $imageBinary = base64_decode($imageData);

                if ($imageBinary === false) {
                    continue;
                }

                $tmpImageFile = tempnam(sys_get_temp_dir(), 'galley_img_');
                file_put_contents($tmpImageFile, $imageBinary);

                $imgMimeType = $image['mimeType'] ?? mime_content_type($tmpImageFile);
                $imgExtension = $fileManager->parseFileExtension($image['filename']);

                $imageFileId = Services::get('file')->add(
                    $tmpImageFile,
                    $submissionDir . '/' . uniqid() . '.' . $imgExtension
                );
                unlink($tmpImageFile);

                $imageGenreId = $this->getImageGenreId($request, $imgExtension);
                if (!$imageGenreId) {
                    continue;
                }

                $depSubmissionFile = $submissionFileDao->newDataObject();
                $depSubmissionFile->setAllData([
                    'fileId' => $imageFileId,
                    'submissionId' => $submissionId,
                    'fileStage' => SUBMISSION_FILE_DEPENDENT,
                    'assocType' => ASSOC_TYPE_SUBMISSION_FILE,
                    'assocId' => $submissionFile->getId(),
                    'genreId' => $imageGenreId,
                    'name' => array_fill_keys(array_keys($formLocales), $image['filename']),
                    'mimetype' => $imgMimeType,
                    'uploaderUserId' => $request->getUser()->getId(),
                ]);

                $depSubmissionFile = Services::get('submissionFile')->add($depSubmissionFile, $request);

                $dependentFiles[] = [
                    'filename' => $image['filename'],
                    'submissionFileId' => $depSubmissionFile->getId(),
                ];
            }
        }

        import('classes.article.ArticleGalley');
        $galley = $galleyDao->newDataObject();

        $galley->setData('publicationId', $publication->getId());
        $galley->setData('submissionFileId', $submissionFile->getId());
        $galley->setData('label', $label);
        $galley->setData('locale', $locale);
        $galley->setSequence($seq);

        $galleyId = $galleyDao->insertObject($galley);

        return [
            'success' => true,
            'galleyId' => $galleyId,
            'submissionFileId' => $submissionFile->getId(),
            'dependentFiles' => $dependentFiles,
        ];
    }

    private function getGenreIdForMimeType($request, $mimeType)
    {
        $journal = $request->getJournal();
        $genreDao = DAORegistry::getDAO('GenreDAO');
        $genres = $genreDao->getByContextId($journal->getId());

        $mimeToGenreKey = [
            'text/xml' => ['ARTICLE_TEXT', 'SUBMISSION', 'DOCUMENT'],
            'application/xml' => ['ARTICLE_TEXT', 'SUBMISSION', 'DOCUMENT'],
            'text/html' => ['ARTICLE_TEXT', 'SUBMISSION', 'DOCUMENT'],
            'application/pdf' => ['ARTICLE_TEXT', 'SUBMISSION', 'DOCUMENT'],
        ];

        $expectedKeys = $mimeToGenreKey[$mimeType] ?? ['ARTICLE_TEXT', 'SUBMISSION', 'DOCUMENT'];

        while ($genre = $genres->next()) {
            $key = $genre->getKey();
            if (in_array($key, $expectedKeys)) {
                return $genre->getId();
            }
        }

        $genres = $genreDao->getByDependenceAndContextId(false, $journal->getId());
        $genre = $genres->next();
        return $genre ? $genre->getId() : null;
    }

    private function getImageGenreId($request, $extension)
    {
        $journal = $request->getJournal();
        $genreDao = DAORegistry::getDAO('GenreDAO');
        $genres = $genreDao->getByDependenceAndContextId(true, $journal->getId());

        while ($genre = $genres->next()) {
            if ($genre->getKey() == 'IMAGE') {
                return $genre->getId();
            }
        }

        return null;
    }

    private function getXmlGenreId($request)
    {
        $journal = $request->getJournal();
        $genreDao = DAORegistry::getDAO('GenreDAO');
        $genres = $genreDao->getByContextId($journal->getId());

        while ($genre = $genres->next()) {
            $key = $genre->getKey();
            if (in_array($key, ['ARTICLE_TEXT', 'SUBMISSION', 'DOCUMENT'])) {
                return $genre->getId();
            }
        }

        $genres = $genreDao->getByDependenceAndContextId(false, $journal->getId());
        $genre = $genres->next();
        return $genre ? $genre->getId() : null;
    }

    private function attachImagesFromDocx($request, $submission, $submissionFile, $mediaData)
    {
        $context = $request->getContext();
        $submissionFileDao = DAORegistry::getDAO('SubmissionFileDAO');
        $formLocales = AppLocale::getSupportedFormLocales();
        $submissionDir = Services::get('submissionFile')->getSubmissionDir(
            $context->getData('id'),
            $submission->getData('id')
        );

        import('lib.pkp.classes.file.FileManager');
        $fileManager = new FileManager();

        foreach ($mediaData as $originalName => $singleData) {
            $tmpfname = tempnam(sys_get_temp_dir(), 'xmleditor');
            file_put_contents($tmpfname, $singleData);
            $mimeType = mime_content_type($tmpfname);

            if (!in_array($mimeType, ['image/png', 'image/jpeg', 'image/gif'])) {
                unlink($tmpfname);
                continue;
            }

            $extension = $fileManager->parseFileExtension($originalName);
            $genreId = $this->getImageGenreId($request, $extension);

            if (!$genreId) {
                unlink($tmpfname);
                continue;
            }

            $newFileId = Services::get('file')->add(
                $tmpfname,
                $submissionDir . '/' . uniqid() . '.' . $extension
            );

            $imageName = basename($originalName);
            $newDependentFile = $submissionFileDao->newDataObject();
            $newDependentFile->setAllData([
                'fileId' => $newFileId,
                'assocId' => $submissionFile->getId(),
                'assocType' => ASSOC_TYPE_SUBMISSION_FILE,
                'fileStage' => SUBMISSION_FILE_DEPENDENT,
                'submissionId' => $submission->getId(),
                'genreId' => $genreId,
                'name' => array_fill_keys(array_keys($formLocales), $imageName),
                'mimetype' => $mimeType,
            ]);

            Services::get('submissionFile')->add($newDependentFile, $request);
            unlink($tmpfname);
        }
    }

    private function copyDependentFiles($request, $submission, $sourceFile, $targetFile, $context)
    {
        $dependentFilesIterator = Services::get('submissionFile')->getMany([
            'assocTypes' => [ASSOC_TYPE_SUBMISSION_FILE],
            'assocIds' => [$sourceFile->getData('id')],
            'submissionIds' => [$submission->getData('id')],
            'fileStages' => [SUBMISSION_FILE_DEPENDENT],
            'includeDependentFiles' => true,
        ]);

        $submissionFileDao = DAORegistry::getDAO('SubmissionFileDAO');
        $formLocales = AppLocale::getSupportedFormLocales();

        import('lib.pkp.classes.file.FileManager');
        $fileManager = new FileManager();

        foreach ($dependentFilesIterator as $dependentFile) {
            $dependentFileContent = Services::get('file')->fs->read($dependentFile->getData('path'));

            $tmpFile = tempnam(sys_get_temp_dir(), 'xmleditor_dep_');
            file_put_contents($tmpFile, $dependentFileContent);

            $fileName = $dependentFile->getLocalizedData('name');
            $extension = $fileManager->parseFileExtension($fileName);

            $submissionDir = Services::get('submissionFile')->getSubmissionDir(
                $context->getData('id'),
                $submission->getData('id')
            );
            $newFileId = Services::get('file')->add(
                $tmpFile,
                $submissionDir . '/' . uniqid() . '.' . $extension
            );

            $newDependentFile = $submissionFileDao->newDataObject();
            $newDependentFile->setAllData([
                'fileId' => $newFileId,
                'assocId' => $targetFile->getId(),
                'assocType' => ASSOC_TYPE_SUBMISSION_FILE,
                'fileStage' => SUBMISSION_FILE_DEPENDENT,
                'submissionId' => $submission->getId(),
                'genreId' => $dependentFile->getData('genreId'),
                'name' => array_fill_keys(array_keys($formLocales), $fileName),
                'mimetype' => $dependentFile->getData('mimetype'),
            ]);

            Services::get('submissionFile')->add($newDependentFile, $request);
            unlink($tmpFile);
        }
    }

    public function listWorkflowFiles($slimRequest, $response, $args)
    {
        $submissionId = (int) $args['submissionId'];
        $submission = Services::get('submission')->get($submissionId);

        if (!$submission) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $queryParams = $slimRequest->getQueryParams();
        $requestedStages = isset($queryParams['stages'])
            ? array_map('intval', explode(',', $queryParams['stages']))
            : [4, 5];

        $fileStageMap = [
            1 => [SUBMISSION_FILE_SUBMISSION],
            2 => [SUBMISSION_FILE_INTERNAL_REVIEW_FILE, SUBMISSION_FILE_INTERNAL_REVIEW_REVISION],
            3 => [SUBMISSION_FILE_REVIEW_FILE, SUBMISSION_FILE_REVIEW_ATTACHMENT, SUBMISSION_FILE_REVIEW_REVISION],
            4 => [SUBMISSION_FILE_COPYEDIT, SUBMISSION_FILE_FINAL],
            5 => [SUBMISSION_FILE_PRODUCTION_READY, SUBMISSION_FILE_PROOF],
        ];

        $fileStages = [];
        foreach ($requestedStages as $stageId) {
            if (isset($fileStageMap[$stageId])) {
                $fileStages = array_merge($fileStages, $fileStageMap[$stageId]);
            }
        }

        if (empty($fileStages)) {
            return $response->withJson([
                'success' => true,
                'submissionId' => $submissionId,
                'files' => [],
            ], 200);
        }

        $filesIterator = Services::get('submissionFile')->getMany([
            'submissionIds' => [$submissionId],
            'fileStages' => array_unique($fileStages),
        ]);

        $files = [];
        $mainFileIds = [];

        foreach ($filesIterator as $file) {
            $fileStage = $file->getData('fileStage');
            $workflowStage = $this->getWorkflowStageFromFileStage($fileStage);
            $fileId = $file->getId();
            $mainFileIds[] = $fileId;

            $files[] = [
                'id' => $fileId,
                'fileId' => $file->getData('fileId'),
                'name' => $file->getLocalizedData('name'),
                'mimetype' => $file->getData('mimetype'),
                'fileStage' => $fileStage,
                'workflowStage' => $workflowStage,
                'workflowStageName' => $this->getWorkflowStageName($workflowStage),
                'createdAt' => $file->getData('createdAt'),
                'updatedAt' => $file->getData('updatedAt'),
                'uploaderUserId' => $file->getData('uploaderUserId'),
                'isDependent' => false,
                'parentFileId' => null,
            ];
        }

        foreach ($mainFileIds as $mainFileId) {
            $dependentFilesIterator = Services::get('submissionFile')->getMany([
                'assocTypes' => [ASSOC_TYPE_SUBMISSION_FILE],
                'assocIds' => [$mainFileId],
                'submissionIds' => [$submissionId],
                'fileStages' => [SUBMISSION_FILE_DEPENDENT],
                'includeDependentFiles' => true,
            ]);

            foreach ($dependentFilesIterator as $depFile) {
                $parentWorkflowStage = null;
                $parentStageName = 'Dependent';
                foreach ($files as $parentFile) {
                    if ($parentFile['id'] == $mainFileId) {
                        $parentWorkflowStage = $parentFile['workflowStage'];
                        $parentStageName = $parentFile['workflowStageName'];
                        break;
                    }
                }

                $files[] = [
                    'id' => $depFile->getId(),
                    'fileId' => $depFile->getData('fileId'),
                    'name' => $depFile->getLocalizedData('name'),
                    'mimetype' => $depFile->getData('mimetype'),
                    'fileStage' => SUBMISSION_FILE_DEPENDENT,
                    'workflowStage' => $parentWorkflowStage,
                    'workflowStageName' => $parentStageName,
                    'createdAt' => $depFile->getData('createdAt'),
                    'updatedAt' => $depFile->getData('updatedAt'),
                    'uploaderUserId' => $depFile->getData('uploaderUserId'),
                    'isDependent' => true,
                    'parentFileId' => $mainFileId,
                ];
            }
        }

        return $response->withJson([
            'success' => true,
            'submissionId' => $submissionId,
            'files' => $files,
        ], 200);
    }

    public function downloadWorkflowFile($slimRequest, $response, $args)
    {
        $submissionId = (int) $args['submissionId'];
        $submissionFileId = (int) $args['submissionFileId'];

        $submissionFile = Services::get('submissionFile')->get($submissionFileId);

        if (!$submissionFile) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        if ($submissionFile->getData('submissionId') != $submissionId) {
            return $response->withStatus(403)->withJsonError('api.403.unauthorized');
        }

        $allowedStages = [
            SUBMISSION_FILE_COPYEDIT,
            SUBMISSION_FILE_FINAL,
            SUBMISSION_FILE_PRODUCTION_READY,
            SUBMISSION_FILE_PROOF,
            SUBMISSION_FILE_DEPENDENT,
        ];

        if (!in_array($submissionFile->getData('fileStage'), $allowedStages)) {
            return $response->withStatus(403)->withJsonError('api.403.unauthorized');
        }

        if ($submissionFile->getData('fileStage') == SUBMISSION_FILE_DEPENDENT) {
            $parentFileId = $submissionFile->getData('assocId');
            if ($parentFileId) {
                $parentFile = Services::get('submissionFile')->get($parentFileId);
                if (!$parentFile || !in_array($parentFile->getData('fileStage'), [
                    SUBMISSION_FILE_COPYEDIT,
                    SUBMISSION_FILE_FINAL,
                    SUBMISSION_FILE_PRODUCTION_READY,
                    SUBMISSION_FILE_PROOF,
                ])) {
                    return $response->withStatus(403)->withJsonError('api.403.unauthorized');
                }
            }
        }

        $fileContent = Services::get('file')->fs->read($submissionFile->getData('path'));

        if ($fileContent === false) {
            return $response->withStatus(500)->withJsonError('api.500.internalServerError');
        }

        $filename = $submissionFile->getLocalizedData('name');

        return $response
            ->withHeader('Content-Type', $submissionFile->getData('mimetype'))
            ->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->withHeader('Content-Length', strlen($fileContent))
            ->write($fileContent);
    }

    // ---------------------------------------------------------------------
    // File API level 4 (pubReady Editorial Office)
    // ---------------------------------------------------------------------

    /** GET genres — enabled genres of this journal. */
    public function listGenres($slimRequest, $response, $args)
    {
        import('plugins.generic.xmlEditor.classes.FileApi');
        $context = $this->getRequest()->getContext();
        if (!$context) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }
        $genres = DAORegistry::getDAO('GenreDAO')->getEnabledByContextId((int) $context->getId()); /* @var $genres DAOResultFactory */
        $rows = [];
        while ($genre = $genres->next()) {
            $rows[] = FileApi::genreRow($genre->getId(), $genre->getLocalizedName(), $genre->getCategory());
        }
        return $response->withJson($rows, 200);
    }

    /** GET files/{submissionId}?stages=1,2,3,4,5 */
    public function listFiles($slimRequest, $response, $args)
    {
        import('plugins.generic.xmlEditor.classes.FileApi');
        $submission = $this->editorialFileSubmission($args, $denied);
        if (!$submission) {
            return $response->withJson(['error' => $denied['error']], $denied['status']);
        }

        $queryParams = $slimRequest->getQueryParams();
        $fileStages = FileApi::fileStagesFor(FileApi::parseStages(isset($queryParams['stages']) && is_string($queryParams['stages']) ? $queryParams['stages'] : null));
        $files = [];
        if ($fileStages) {
            $iterator = Services::get('submissionFile')->getMany([
                'submissionIds' => [$submission->getId()],
                'fileStages' => $fileStages,
            ]);
            foreach ($iterator as $file) {
                $files[] = $file;
            }
        }

        return $response->withJson([
            'fileApi' => FileApi::LEVEL,
            'files' => $this->fileRows($submission, $files),
        ], 200);
    }

    /** GET files/{submissionId}/{submissionFileId}/download */
    public function downloadFile($slimRequest, $response, $args)
    {
        import('plugins.generic.xmlEditor.classes.FileApi');
        $submission = $this->editorialFileSubmission($args, $denied);
        if (!$submission) {
            return $response->withJson(['error' => $denied['error']], $denied['status']);
        }

        $submissionFileId = (int) $args['submissionFileId'];
        $submissionFile = Services::get('submissionFile')->get($submissionFileId);
        if (!$submissionFile
            || (int) $submissionFile->getData('submissionId') !== (int) $submission->getId()
            || FileApi::stageIdFor((int) $submissionFile->getData('fileStage')) === null) {
            return $response->withJson(['error' => 'File not found'], 404);
        }

        $content = Services::get('file')->fs->read($submissionFile->getData('path'));
        if ($content === false) {
            return $response->withJson(['error' => 'File not readable'], 500);
        }

        $name = FileApi::cleanName((string) $submissionFile->getLocalizedData('name'));
        if ($name === null) {
            $name = 'file-' . $submissionFileId;
        }
        return $response
            ->withHeader('Content-Type', $submissionFile->getData('mimetype') ?: 'application/octet-stream')
            ->withHeader('Content-Disposition', FileApi::contentDisposition($name))
            ->withHeader('Content-Length', (string) strlen($content))
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->write($content);
    }

    /**
     * POST files/{submissionId}
     * Body: { fileStage: int, genreId: int, name: string, data: base64 }
     *
     * Like createProductionFile: no assoc is set. OJS 3.3 needs one only for
     * review rounds/assignments, dependent files and notes, which this route
     * refuses; a proof (10) uploaded here is not attached to a galley.
     */
    public function uploadFile($slimRequest, $response, $args)
    {
        import('plugins.generic.xmlEditor.classes.FileApi');
        $submission = $this->editorialFileSubmission($args, $denied);
        if (!$submission) {
            return $response->withJson(['error' => $denied['error']], $denied['status']);
        }

        $body = (array) $slimRequest->getParsedBody();
        $fileStage = filter_var(isset($body['fileStage']) ? $body['fileStage'] : null, FILTER_VALIDATE_INT);
        if ($fileStage === false || !FileApi::canUploadTo($fileStage)) {
            return $response->withJson(['error' => 'stage_not_allowed'], 400);
        }
        $name = FileApi::cleanName(isset($body['name']) ? $body['name'] : null);
        if ($name === null) {
            return $response->withJson(['error' => 'invalid_name'], 400);
        }
        $request = $this->getRequest();
        $context = $request->getContext();
        $genreId = filter_var(isset($body['genreId']) ? $body['genreId'] : null, FILTER_VALIDATE_INT);
        $genre = $genreId === false ? null : DAORegistry::getDAO('GenreDAO')->getById($genreId, (int) $context->getId());
        if (!$genre || !$genre->getEnabled()) {
            return $response->withJson(['error' => 'invalid_genre'], 400);
        }
        $bytes = $this->decodeUpload(isset($body['data']) ? $body['data'] : null, $error);
        if ($bytes === null) {
            return $response->withJson(['error' => $error['error']], $error['status']);
        }

        try {
            $fileId = $this->storeFileBytes($bytes, $submission, FileApi::extension($name));
            $submissionFile = DAORegistry::getDAO('SubmissionFileDAO')->newDataObject();
            $submissionFile->setAllData([
                'fileId' => $fileId,
                'submissionId' => $submission->getId(),
                'fileStage' => $fileStage,
                'genreId' => (int) $genre->getId(),
                'name' => array_fill_keys(array_keys(AppLocale::getSupportedFormLocales()), $name),
                'uploaderUserId' => $request->getUser()->getId(),
            ]);
            $submissionFile = Services::get('submissionFile')->add($submissionFile, $request);
        } catch (Exception $e) {
            error_log('XML Editor uploadFile error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            return $response->withJson(['error' => 'upload_failed'], 500);
        }

        $rows = $this->fileRows($submission, [$submissionFile]);
        return $response->withJson($rows[0], 201);
    }

    /**
     * POST files/{submissionId}/{submissionFileId}/revision
     * Body: { name: string, data: base64 }
     */
    public function reviseFile($slimRequest, $response, $args)
    {
        import('plugins.generic.xmlEditor.classes.FileApi');
        $submission = $this->editorialFileSubmission($args, $denied);
        if (!$submission) {
            return $response->withJson(['error' => $denied['error']], $denied['status']);
        }

        $submissionFileId = (int) $args['submissionFileId'];
        $submissionFile = Services::get('submissionFile')->get($submissionFileId);
        if (!$submissionFile
            || (int) $submissionFile->getData('submissionId') !== (int) $submission->getId()
            || FileApi::stageIdFor((int) $submissionFile->getData('fileStage')) === null) {
            return $response->withJson(['error' => 'File not found'], 404);
        }
        if (!FileApi::canReviseIn((int) $submissionFile->getData('fileStage'))) {
            return $response->withJson(['error' => 'stage_not_allowed'], 400);
        }
        $body = (array) $slimRequest->getParsedBody();
        $name = FileApi::cleanName(isset($body['name']) ? $body['name'] : null);
        if ($name === null) {
            return $response->withJson(['error' => 'invalid_name'], 400);
        }
        $bytes = $this->decodeUpload(isset($body['data']) ? $body['data'] : null, $error);
        if ($bytes === null) {
            return $response->withJson(['error' => $error['error']], $error['status']);
        }

        $request = $this->getRequest();
        try {
            $fileId = $this->storeFileBytes($bytes, $submission, FileApi::extension($name));
            $names = [];
            foreach (array_filter((array) $submissionFile->getData('name')) as $locale => $unused) {
                $names[$locale] = $name;
            }
            // As in updateGalleyFile: a new fileId on the row is what makes
            // OJS keep the previous file as a revision.
            $submissionFile = Services::get('submissionFile')->edit($submissionFile, [
                'fileId' => $fileId,
                'name' => $names ?: [$submission->getData('locale') => $name],
                'uploaderUserId' => $request->getUser()->getId(),
            ], $request);
        } catch (Exception $e) {
            error_log('XML Editor reviseFile error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            return $response->withJson(['error' => 'revision_failed'], 500);
        }

        $rows = $this->fileRows($submission, [Services::get('submissionFile')->get($submissionFileId)]);
        return $response->withJson($rows[0], 200);
    }

    /**
     * Decoded bytes, or null with $error = ['error' => code, 'status' => 400|413].
     *
     * @param mixed $data
     * @param array|null $error
     * @return string|null
     */
    private function decodeUpload($data, &$error)
    {
        $code = null;
        $bytes = FileApi::decodeData($data, $code);
        $error = $bytes === null ? ['error' => $code, 'status' => $code === 'file_too_large' ? 413 : 400] : null;
        return $bytes;
    }

    /** Writes $bytes into the submission's file directory with the MIME type read from the bytes; returns the new file id. */
    private function storeFileBytes($bytes, $submission, $extension)
    {
        $submissionDir = Services::get('submissionFile')->getSubmissionDir((int) $submission->getData('contextId'), $submission->getId());
        $tmpFile = tempnam(sys_get_temp_dir(), 'xmleditor_');
        try {
            file_put_contents($tmpFile, $bytes);
            $fileId = (int) Services::get('file')->add($tmpFile, $submissionDir . '/' . uniqid() . '.' . $extension);
            // The file service may judge by the stored name, which comes from the client.
            Capsule::table('files')->where('file_id', '=', $fileId)->update(['mimetype' => FileApi::detectMimetype($bytes, $extension, PKPString::getAmbiguousExtensionsMap())]);
            return $fileId;
        } finally {
            if (is_file($tmpFile)) {
                unlink($tmpFile);
            }
        }
    }

    /**
     * The route's submission when the caller may use the file routes on it:
     * it must pass authorizeSubmissionAccess (journal + assignment check; a
     * site admin passes its 403 as in getWorkflowState), and the caller be a
     * site admin, a journal manager, or hold an editorial stage assignment on
     * it. Review files and reviewer attachments are served here, so an author
     * who is also an assistant in the journal (and thus passes the route's
     * role list) is refused. Else null and $denied.
     *
     * @param array $args
     * @param array|null $denied ['status' => int, 'error' => string]
     * @return Submission|null
     */
    private function editorialFileSubmission($args, &$denied)
    {
        $request = $this->getRequest();
        $denied = ['status' => 404, 'error' => 'Submission not found'];
        $submission = Services::get('submission')->get((int) (isset($args['submissionId']) ? $args['submissionId'] : 0));
        if (!$submission) {
            return null;
        }
        $userRoles = (array) $this->getAuthorizedContextObject(ASSOC_TYPE_USER_ROLES);
        $isSiteAdmin = in_array(ROLE_ID_SITE_ADMIN, $userRoles);
        $access = $this->authorizeSubmissionAccess($request, $submission);
        if ($access !== null && !($access['status'] === 403 && $isSiteAdmin)) {
            $denied = $access['status'] === 404
                ? $denied
                : ['status' => $access['status'], 'error' => 'You are not allowed to access this submission'];
            return null;
        }
        if ($isSiteAdmin || in_array(ROLE_ID_MANAGER, $userRoles)) {
            return $submission;
        }
        $stageRoles = $this->stageRolesByUser($submission->getId());
        $userId = (int) $request->getUser()->getId();
        if (FileApi::hasEditorialRole(isset($stageRoles[$userId]) ? $stageRoles[$userId] : [])) {
            return $submission;
        }
        $denied = ['status' => 403, 'error' => 'You are not allowed to access this submission'];
        return null;
    }

    /** @return array user id => role ids of their stage assignments on the submission */
    private function stageRolesByUser($submissionId)
    {
        $rows = Capsule::table('stage_assignments as sa')
            ->join('user_groups as ug', 'ug.user_group_id', '=', 'sa.user_group_id')
            ->where('sa.submission_id', '=', (int) $submissionId)
            ->select(['sa.user_id', 'ug.role_id'])
            ->get();
        $roles = [];
        foreach ($rows as $row) {
            $roles[(int) $row->user_id][] = (int) $row->role_id;
        }
        return $roles;
    }

    /**
     * List rows for $files. Uploaders are resolved to a role only; no name,
     * e-mail or user id leaves this method.
     */
    private function fileRows($submission, array $files)
    {
        if (!$files) {
            return [];
        }
        $contextId = (int) $submission->getData('contextId');
        $fileIds = [];
        $uploaderIds = [];
        foreach ($files as $file) {
            $fileIds[] = (int) $file->getId();
            if ((int) $file->getData('uploaderUserId')) {
                $uploaderIds[(int) $file->getData('uploaderUserId')] = (int) $file->getData('uploaderUserId');
            }
        }

        $revisions = Capsule::table('submission_file_revisions')
            ->whereIn('submission_file_id', $fileIds)
            ->groupBy('submission_file_id')
            ->select(['submission_file_id', Capsule::raw('COUNT(*) as revision_count')])
            ->pluck('revision_count', 'submission_file_id')
            ->all();

        $reviewers = [];
        $reviewRoundByAssignment = [];
        $reviewRows = Capsule::table('review_assignments')
            ->where('submission_id', '=', (int) $submission->getId())
            ->select(['review_id', 'reviewer_id', 'review_round_id'])
            ->get();
        foreach ($reviewRows as $row) {
            $reviewers[(int) $row->reviewer_id] = true;
            $reviewRoundByAssignment[(int) $row->review_id] = (int) $row->review_round_id;
        }

        $stageRoles = $this->stageRolesByUser($submission->getId());
        $contextRoles = [];
        if ($uploaderIds) {
            $rows = Capsule::table('user_user_groups as uug')
                ->join('user_groups as ug', 'ug.user_group_id', '=', 'uug.user_group_id')
                ->whereIn('uug.user_id', array_values($uploaderIds))
                ->where(function ($q) use ($contextId) {
                    $q->where('ug.context_id', '=', $contextId)->orWhere('ug.role_id', '=', ROLE_ID_SITE_ADMIN);
                })
                ->select(['uug.user_id', 'ug.role_id'])
                ->get();
            foreach ($rows as $row) {
                $contextRoles[(int) $row->user_id][] = (int) $row->role_id;
            }
        }

        $genreDao = DAORegistry::getDAO('GenreDAO'); /* @var $genreDao GenreDAO */
        $genreNames = [];
        $out = [];
        foreach ($files as $file) {
            $genreId = (int) $file->getData('genreId');
            if ($genreId && !array_key_exists($genreId, $genreNames)) {
                $genre = $genreDao->getById($genreId, $contextId);
                $genreNames[$genreId] = $genre ? $genre->getLocalizedName() : null;
            }
            $assocType = (int) $file->getData('assocType');
            $assocId = (int) $file->getData('assocId');
            $reviewRoundId = null;
            if ($assocType === ASSOC_TYPE_REVIEW_ROUND) {
                $reviewRoundId = $assocId;
            } elseif ($assocType === ASSOC_TYPE_REVIEW_ASSIGNMENT && isset($reviewRoundByAssignment[$assocId])) {
                $reviewRoundId = $reviewRoundByAssignment[$assocId];
            }
            $uploaderId = (int) $file->getData('uploaderUserId');
            $out[] = FileApi::listItem(
                $file->getId(),
                $file->getLocalizedData('name'),
                $file->getData('fileStage'),
                $genreId ?: null,
                $genreId ? $genreNames[$genreId] : null,
                $reviewRoundId,
                $file->getData('mimetype'),
                $file->getData('updatedAt'),
                isset($revisions[$file->getId()]) ? $revisions[$file->getId()] : 1,
                FileApi::uploaderRole(
                    $uploaderId ?: null,
                    (int) $file->getData('fileStage'),
                    isset($stageRoles[$uploaderId]) ? $stageRoles[$uploaderId] : [],
                    isset($reviewers[$uploaderId]),
                    isset($contextRoles[$uploaderId]) ? $contextRoles[$uploaderId] : []
                )
            );
        }
        return $out;
    }

    private function getWorkflowStageFromFileStage($fileStage)
    {
        $submissionStages = [SUBMISSION_FILE_SUBMISSION];
        $internalReviewStages = [SUBMISSION_FILE_INTERNAL_REVIEW_FILE, SUBMISSION_FILE_INTERNAL_REVIEW_REVISION];
        $externalReviewStages = [SUBMISSION_FILE_REVIEW_FILE, SUBMISSION_FILE_REVIEW_ATTACHMENT, SUBMISSION_FILE_REVIEW_REVISION];
        $copyeditingStages = [SUBMISSION_FILE_COPYEDIT, SUBMISSION_FILE_FINAL];
        $productionStages = [SUBMISSION_FILE_PRODUCTION_READY, SUBMISSION_FILE_PROOF];

        if (in_array($fileStage, $submissionStages)) {
            return 1;
        }
        if (in_array($fileStage, $internalReviewStages)) {
            return 2;
        }
        if (in_array($fileStage, $externalReviewStages)) {
            return 3;
        }
        if (in_array($fileStage, $copyeditingStages)) {
            return 4;
        }
        if (in_array($fileStage, $productionStages)) {
            return 5;
        }
        return null;
    }

    private function getWorkflowStageName($workflowStage)
    {
        $stageNames = [
            1 => 'Submission',
            2 => 'Internal Review',
            3 => 'Review',
            4 => 'Copyediting',
            5 => 'Production',
        ];
        return isset($stageNames[$workflowStage]) ? $stageNames[$workflowStage] : 'Unknown';
    }

    /**
     * Update contributors (authors) for a publication
     * POST /xmlEditor/contributors/{submissionId}/{publicationId}
     *
     * @param $slimRequest Request Slim request object
     * @param $response Response object
     * @param $args array Route arguments
     * @return Response
     */
    public function updateContributors($slimRequest, $response, $args)
    {
        $request = $this->getRequest();
        $context = $request->getContext();

        if (!$context) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $submissionId = (int) $args['submissionId'];
        $publicationId = (int) $args['publicationId'];

        // Get submission
        $submission = Services::get('submission')->get($submissionId);
        if (!$submission || $submission->getData('contextId') !== $context->getId()) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        // Get publication
        $publication = Services::get('publication')->get($publicationId);
        if (!$publication || $publication->getData('submissionId') !== $submissionId) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $body = $slimRequest->getParsedBody();
        if (empty($body) || !isset($body['authors'])) {
            return $response->withStatus(400)->withJson([
                'success' => false,
                'error' => 'authors array is required'
            ]);
        }

        $authors = $body['authors'];
        $affiliations = isset($body['affiliations']) ? $body['affiliations'] : [];
        $results = [];

        // Get the Author user group for this context
        $userGroupDao = DAORegistry::getDAO('UserGroupDAO');
        $authorUserGroups = $userGroupDao->getByRoleId($context->getId(), ROLE_ID_AUTHOR);
        $authorUserGroupId = null;
        while ($authorUserGroup = $authorUserGroups->next()) {
            $authorUserGroupId = $authorUserGroup->getId();
            break; // Get first author user group
        }

        if (!$authorUserGroupId) {
            return $response->withStatus(500)->withJson([
                'success' => false,
                'error' => 'Could not find Author user group'
            ]);
        }

        // Get existing authors for this publication
        $authorDao = DAORegistry::getDAO('AuthorDAO');
        $existingAuthors = $authorDao->getByPublicationId($publicationId);
        $existingAuthorsByEmail = [];
        $existingAuthorsByName = [];

        // getByPublicationId returns an array, not an iterator
        foreach ($existingAuthors as $existingAuthor) {
            $email = $existingAuthor->getData('email');
            if ($email) {
                $existingAuthorsByEmail[strtolower($email)] = $existingAuthor;
            }
            $nameKey = strtolower($existingAuthor->getLocalizedGivenName() . ' ' . $existingAuthor->getLocalizedFamilyName());
            $existingAuthorsByName[$nameKey] = $existingAuthor;
        }

        // Build affiliation lookup
        $affiliationMap = [];
        foreach ($affiliations as $aff) {
            if (isset($aff['id'])) {
                $parts = array_filter([
                    isset($aff['institution']) ? $aff['institution'] : null,
                    isset($aff['department']) ? $aff['department'] : null,
                    isset($aff['city']) ? $aff['city'] : null,
                    isset($aff['country']) ? $aff['country'] : null
                ]);
                $affiliationMap[$aff['id']] = implode(', ', $parts);
            }
        }

        $locale = $context->getPrimaryLocale();

        foreach ($authors as $index => $authorData) {
            $givenNames = isset($authorData['givenNames']) ? $authorData['givenNames'] : '';
            $surname = isset($authorData['surname']) ? $authorData['surname'] : '';
            $email = isset($authorData['email']) ? $authorData['email'] : '';
            $orcid = isset($authorData['orcid']) ? $authorData['orcid'] : null;
            $corresp = isset($authorData['corresp']) ? $authorData['corresp'] : false;
            // Bio (multilingual), URL and location (country) — supplied by the
            // editor's author bio field; round-tripped back into OJS.
            $bio = isset($authorData['bio']) ? trim((string) $authorData['bio']) : '';
            $url = isset($authorData['url']) ? trim((string) $authorData['url']) : '';
            $location = isset($authorData['location']) ? trim((string) $authorData['location']) : '';
            $authorAffiliations = isset($authorData['affiliations']) ? $authorData['affiliations'] : [];

            // Build affiliation string
            $affiliationStrings = [];
            foreach ($authorAffiliations as $affId) {
                if (isset($affiliationMap[$affId])) {
                    $affiliationStrings[] = $affiliationMap[$affId];
                }
            }
            $affiliationString = implode('; ', $affiliationStrings);

            // Check if author exists
            $existingAuthor = null;
            if ($email && isset($existingAuthorsByEmail[strtolower($email)])) {
                $existingAuthor = $existingAuthorsByEmail[strtolower($email)];
            } elseif (isset($existingAuthorsByName[strtolower($givenNames . ' ' . $surname)])) {
                $existingAuthor = $existingAuthorsByName[strtolower($givenNames . ' ' . $surname)];
            }

            try {
                if ($existingAuthor) {
                    // Update existing author using the AuthorService to ensure hooks are called
                    $updateParams = [
                        'givenName' => [$locale => $givenNames],
                        'familyName' => [$locale => $surname],
                        'affiliation' => [$locale => $affiliationString],
                        'seq' => $index + 1,
                    ];

                    if ($email) {
                        $updateParams['email'] = $email;
                    }

                    if ($orcid) {
                        $orcidUrl = strpos($orcid, 'http') === 0 ? $orcid : 'https://orcid.org/' . $orcid;
                        $updateParams['orcid'] = $orcidUrl;
                    }

                    // biography is multilingual; country/url are scalar. Only
                    // send url when non-empty (the schema validates it as a URL).
                    if ($bio !== '') {
                        $updateParams['biography'] = [$locale => $bio];
                    }
                    if ($location !== '') {
                        $updateParams['country'] = $location;
                    }
                    if ($url !== '') {
                        $updateParams['url'] = $url;
                    }

                    $authorService = Services::get('author');
                    $authorService->edit($existingAuthor, $updateParams, $request);

                    // Handle primary contact
                    if ($corresp) {
                        $publication = Services::get('publication')->edit($publication, [
                            'primaryContactId' => $existingAuthor->getId()
                        ], $request);
                    }

                    $results[] = [
                        'action' => 'updated',
                        'authorName' => $givenNames . ' ' . $surname,
                        'success' => true
                    ];
                } else {
                    // Create new author using the AuthorService to ensure hooks are called
                    $authorDao = DAORegistry::getDAO('AuthorDAO');
                    $author = $authorDao->newDataObject();
                    $author->setData('publicationId', $publicationId);
                    $author->setGivenName($givenNames, $locale);
                    $author->setFamilyName($surname, $locale);
                    // Email is required - use placeholder if empty
                    $author->setEmail($email ?: 'author' . ($index + 1) . '@placeholder.local');
                    $author->setAffiliation($affiliationString, $locale);
                    $author->setSequence($index + 1);
                    $author->setUserGroupId($authorUserGroupId);
                    $author->setIncludeInBrowse(true);
                    if ($orcid) {
                        $orcidUrl = strpos($orcid, 'http') === 0 ? $orcid : 'https://orcid.org/' . $orcid;
                        $author->setOrcid($orcidUrl);
                    }
                    // biography is multilingual; country/url are scalar. Only set
                    // url when non-empty (the schema validates it as a URL).
                    if ($bio !== '') {
                        $author->setData('biography', $bio, $locale);
                    }
                    if ($location !== '') {
                        $author->setData('country', $location);
                    }
                    if ($url !== '') {
                        $author->setData('url', $url);
                    }

                    // Use the author service to ensure hooks are called
                    $authorService = Services::get('author');
                    $newAuthor = $authorService->add($author, $request);
                    $authorId = $newAuthor->getId();

                    // Handle primary contact
                    if ($corresp) {
                        $publication = Services::get('publication')->edit($publication, [
                            'primaryContactId' => $authorId
                        ], $request);
                    }

                    $results[] = [
                        'action' => 'created',
                        'authorName' => $givenNames . ' ' . $surname,
                        'success' => true,
                        'authorId' => $authorId
                    ];
                }
            } catch (Exception $e) {
                $results[] = [
                    'action' => 'error',
                    'authorName' => $givenNames . ' ' . $surname,
                    'success' => false,
                    'error' => $e->getMessage()
                ];
            }
        }

        return $response->withJson([
            'success' => true,
            'contributorResults' => $results,
            'authorUserGroupId' => $authorUserGroupId
        ]);
    }

    /**
     * Update publication metadata with locale filtering
     * POST /xmlEditor/publication-metadata/{submissionId}/{publicationId}
     *
     * This endpoint filters incoming metadata to only include locales that are
     * supported by the journal, preventing "This language is not accepted" errors.
     *
     * @param $slimRequest Request Slim request object
     * @param $response Response object
     * @param $args array Route arguments
     * @return Response
     */
    public function updatePublicationMetadata($slimRequest, $response, $args)
    {
        $request = $this->getRequest();
        $context = $request->getContext();

        if (!$context) {
            return $response->withStatus(404)->withJson([
                'success' => false,
                'error' => 'Context not found'
            ]);
        }

        $submissionId = (int) $args['submissionId'];
        $publicationId = (int) $args['publicationId'];

        // Get submission
        $submission = Services::get('submission')->get($submissionId);
        if (!$submission || $submission->getData('contextId') !== $context->getId()) {
            return $response->withStatus(404)->withJson([
                'success' => false,
                'error' => 'Submission not found'
            ]);
        }

        // Get publication
        $publication = Services::get('publication')->get($publicationId);
        if (!$publication || $publication->getData('submissionId') !== $submissionId) {
            return $response->withStatus(404)->withJson([
                'success' => false,
                'error' => 'Publication not found'
            ]);
        }

        // Check if publication is published
        if ($publication->getData('status') === STATUS_PUBLISHED) {
            return $response->withStatus(403)->withJson([
                'success' => false,
                'error' => 'Cannot modify a published publication. Create a new version first.'
            ]);
        }

        // Get request body
        $body = $slimRequest->getParsedBody();
        if (empty($body)) {
            return $response->withStatus(400)->withJson([
                'success' => false,
                'error' => 'No data provided'
            ]);
        }

        // Import and use the LocaleFilterService
        import('plugins.generic.xmlEditor.classes.LocaleFilterService');
        $localeFilter = new LocaleFilterService();

        // Get supported locales for form/submission data
        $supportedFormLocales = $localeFilter->getSupportedFormLocales($context);
        $supportedSubmissionLocales = $localeFilter->getSupportedSubmissionLocales($context);

        // Use submission locales for publication metadata
        $supportedLocales = !empty($supportedSubmissionLocales) ? $supportedSubmissionLocales : $supportedFormLocales;

        // Define which fields are localized in publication metadata
        $localizedFields = [
            'title',
            'abstract',
            'subtitle',
            'coverage',
            'discipline',
            'keywords',
            'subjects',
            'agencies',
            'type',
            'rights',
            'source',
            'copyrightHolder',
            'prefix'
        ];

        // Validate and report unsupported locales before filtering
        $validationReport = $localeFilter->validateMetadata($body, $supportedLocales, $localizedFields);
        $filteredData = $localeFilter->filterPublicationMetadata($body, $supportedLocales, $localizedFields);

        // Remove empty arrays that result from filtering
        foreach ($localizedFields as $field) {
            if (isset($filteredData[$field]) && is_array($filteredData[$field]) && empty($filteredData[$field])) {
                unset($filteredData[$field]);
            }
        }

        // If no valid data remains, return an error
        if (empty($filteredData)) {
            return $response->withStatus(400)->withJson([
                'success' => false,
                'error' => 'No valid metadata after locale filtering',
                'supportedLocales' => $supportedLocales,
                'unsupportedLocalesProvided' => $validationReport['unsupportedLocalesFound']
            ]);
        }

        try {
            // Update the publication with filtered data
            $publication = Services::get('publication')->edit($publication, $filteredData, $request);

            return $response->withJson([
                'success' => true,
                'publicationId' => $publication->getId(),
                'supportedLocales' => $supportedLocales,
                'filteredFields' => array_keys($filteredData),
                'localeValidation' => $validationReport,
                'message' => !$validationReport['valid']
                    ? 'Metadata updated. Some locales were filtered out: ' . implode(', ', $validationReport['unsupportedLocalesFound'])
                    : 'Metadata updated successfully'
            ]);
        } catch (Exception $e) {
            return $response->withStatus(500)->withJson([
                'success' => false,
                'error' => 'Failed to update publication: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * List non-published submissions for the current journal context
     *
     * Returns submissions that are not yet published (STATUS_QUEUED, STATUS_DECLINED, STATUS_SCHEDULED)
     * excluding STATUS_PUBLISHED articles.
     *
     * @param \Slim\Http\Request $slimRequest
     * @param \Slim\Http\Response $response
     * @param array $args
     * @return \Slim\Http\Response
     */
    public function listSubmissions($slimRequest, $response, $args)
    {
        $request = $this->getRequest();
        $context = $request->getContext();

        if (!$context) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $queryParams = $slimRequest->getQueryParams();
        $count = isset($queryParams['count']) ? min((int) $queryParams['count'], 100) : 20;
        $offset = isset($queryParams['offset']) ? (int) $queryParams['offset'] : 0;
        $searchPhrase = $queryParams['searchPhrase'] ?? null;
        $stageId = isset($queryParams['stageId']) ? (int) $queryParams['stageId'] : null;

        $submissions = Services::get('submission')->getMany([
            'contextId' => $context->getId(),
            'status' => [STATUS_QUEUED, STATUS_DECLINED, STATUS_SCHEDULED],
            'count' => $count,
            'offset' => $offset,
            'searchPhrase' => $searchPhrase,
            'stageIds' => $stageId ? [$stageId] : null,
            'orderBy' => 'dateSubmitted',
            'orderDirection' => 'DESC',
        ]);

        $result = [];
        foreach ($submissions as $submission) {
            $publication = $submission->getCurrentPublication();
            $authors = $this->getSubmissionAuthors($submission);

            $result[] = [
                'id' => $submission->getId(),
                'title' => $publication ? $publication->getLocalizedTitle() : null,
                'titles' => $publication ? $publication->getData('title') : [],
                'abstract' => $publication ? $publication->getLocalizedData('abstract') : null,
                'abstracts' => $publication ? $publication->getData('abstract') : [],
                'status' => $submission->getData('status'),
                'statusLabel' => $this->getStatusLabel($submission->getData('status')),
                'stageId' => $submission->getData('stageId'),
                'stageLabel' => $this->getStageLabel($submission->getData('stageId')),
                'dateSubmitted' => $submission->getData('dateSubmitted'),
                'dateLastActivity' => $submission->getData('dateLastActivity'),
                'locale' => $submission->getData('locale'),
                'publicationId' => $publication ? $publication->getId() : null,
                'authors' => $authors,
                'urlWorkflow' => $this->getSubmissionWorkflowUrl($request, $context, $submission),
            ];
        }

        $total = Services::get('submission')->getMax([
            'contextId' => $context->getId(),
            'status' => [STATUS_QUEUED, STATUS_DECLINED, STATUS_SCHEDULED],
            'searchPhrase' => $searchPhrase,
            'stageIds' => $stageId ? [$stageId] : null,
        ]);

        return $response->withJson([
            'success' => true,
            'submissions' => $result,
            'count' => count($result),
            'total' => $total,
            'offset' => $offset,
        ], 200);
    }

    /**
     * Get authors for a submission
     *
     * @param \Submission $submission
     * @return array
     */
    private function getSubmissionAuthors($submission): array
    {
        $publication = $submission->getCurrentPublication();
        if (!$publication) {
            return [];
        }

        $authors = $publication->getData('authors');
        if (!$authors) {
            return [];
        }

        $result = [];
        foreach ($authors as $author) {
            $result[] = [
                'id' => $author->getId(),
                'givenName' => $author->getLocalizedData('givenName'),
                'familyName' => $author->getLocalizedData('familyName'),
                'fullName' => $author->getFullName(),
                'email' => $author->getData('email'),
                'affiliation' => $author->getLocalizedData('affiliation'),
                'orcid' => $author->getData('orcid'),
                'sequence' => $author->getData('seq'),
            ];
        }

        return $result;
    }

    /**
     * Get human-readable status label
     *
     * @param int $status
     * @return string
     */
    private function getStatusLabel(int $status): string
    {
        $labels = [
            STATUS_QUEUED => 'Queued',
            STATUS_PUBLISHED => 'Published',
            STATUS_DECLINED => 'Declined',
            STATUS_SCHEDULED => 'Scheduled',
        ];

        return $labels[$status] ?? 'Unknown';
    }

    /**
     * Get human-readable stage label
     *
     * @param int $stageId
     * @return string
     */
    private function getStageLabel(int $stageId): string
    {
        $labels = [
            WORKFLOW_STAGE_ID_SUBMISSION => 'Submission',
            WORKFLOW_STAGE_ID_INTERNAL_REVIEW => 'Internal Review',
            WORKFLOW_STAGE_ID_EXTERNAL_REVIEW => 'External Review',
            WORKFLOW_STAGE_ID_EDITING => 'Copyediting',
            WORKFLOW_STAGE_ID_PRODUCTION => 'Production',
        ];

        return $labels[$stageId] ?? 'Unknown';
    }

    /**
     * Get URL to submission workflow
     *
     * @param \PKPRequest $request
     * @param \Context $context
     * @param \Submission $submission
     * @return string
     */
    private function getSubmissionWorkflowUrl($request, $context, $submission): string
    {
        return $request->getBaseUrl() . '/' . $context->getPath()
            . '/workflow/access/' . $submission->getId();
    }

    /**
     * Add a note to a submission file
     * POST /api/v1/xmlEditor/note/{submissionFileId}
     *
     * @param \Slim\Http\Request $slimRequest
     * @param \APIResponse $response
     * @param array $args
     * @return \APIResponse
     */
    public function addNote($slimRequest, $response, $args)
    {
        $submissionFileId = (int) $args['submissionFileId'];
        $submissionFile = Services::get('submissionFile')->get($submissionFileId);

        if (!$submissionFile) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $request = $this->getRequest();
        $submission = Services::get('submission')->get($submissionFile->getData('submissionId'));

        if (!$submission) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $accessError = $this->authorizeSubmissionAccess($request, $submission);
        if ($accessError !== null) {
            return $response->withStatus($accessError['status'])->withJsonError($accessError['error']);
        }

        $body = $slimRequest->getParsedBody();
        if (empty($body)) {
            return $response->withStatus(400)->withJsonError('api.400.noContent');
        }

        $noteContent = isset($body['content']) ? trim($body['content']) : '';
        $noteTitle = isset($body['title']) ? trim($body['title']) : '';

        if (empty($noteContent) && empty($noteTitle)) {
            return $response->withStatus(400)->withJson([
                'success' => false,
                'error' => 'Note content or title is required',
            ], 400);
        }

        try {
            // Create a note associated with the submission file
            import('lib.pkp.classes.note.Note');
            $noteDao = DAORegistry::getDAO('NoteDAO');
            $note = $noteDao->newDataObject();

            // Use the API user ID for the note (the authenticated API user)
            $note->setUserId($request->getUser()->getId());
            $note->setAssocType(ASSOC_TYPE_SUBMISSION_FILE);
            $note->setAssocId($submissionFileId);
            $note->setTitle($noteTitle);
            $note->setContents($noteContent);

            $noteId = $noteDao->insertObject($note);

            return $response->withJson([
                'success' => true,
                'noteId' => $noteId,
                'message' => 'Note added successfully',
            ], 201);
        } catch (\Throwable $e) {
            error_log('XML Editor addNote error: ' . $e->getMessage()
                . ' in ' . $e->getFile() . ':' . $e->getLine());
            return $response->withStatus(500)->withJsonError('api.500.internalServerError');
        }
    }

    /**
     * POST submissions/{submissionId}/contracts
     *
     * Files a signed publishing agreement in the submission library (type
     * "contract") and writes one activity-log entry. Only the signed PDF is
     * stored here; the audit trail stays with the sender.
     *
     * The stored file name carries the submission id and the SHA-256 of the
     * PDF, so a repeated POST of the same file answers 200 and changes nothing.
     */
    public function fileContract($slimRequest, $response, $args)
    {
        $submissionId = isset($args['submissionId']) ? (int) $args['submissionId'] : 0;
        $submission = $submissionId > 0 ? Services::get('submission')->get($submissionId) : null;

        if (!$submission) {
            return $this->contractError($response, 404, 'not_found', 'The submission was not found.');
        }

        $request = $this->getRequest();

        $accessError = $this->authorizeSubmissionAccess($request, $submission);
        if ($accessError !== null) {
            $status = (int) $accessError['status'];
            if ($status === 404) {
                return $this->contractError($response, 404, 'not_found', 'The submission was not found.');
            }
            if ($status === 401) {
                return $this->contractError($response, 401, 'unauthorized', 'Authentication is required.');
            }
            return $this->contractError($response, 403, 'forbidden', 'You may not file a contract for this submission.');
        }

        import('plugins.generic.xmlEditor.classes.ContractFilingRequest');
        $checked = ContractFilingRequest::validate($slimRequest->getParsedBody());
        if (!$checked['ok']) {
            return $this->contractError($response, $checked['status'], $checked['error'], $checked['errorMessage']);
        }
        $filing = $checked['value'];

        $context = $request->getContext();
        $contextId = (int) $context->getId();
        $submissionId = (int) $submission->getId();

        import('lib.pkp.classes.context.LibraryFile');
        import('classes.file.LibraryFileManager');
        $libraryFileDao = DAORegistry::getDAO('LibraryFileDAO'); /* @var $libraryFileDao LibraryFileDAO */

        $filed = $this->findFiledContract($libraryFileDao, $submissionId, $contextId, $filing['sha256']);
        if ($filed) {
            return $response->withJson($this->contractAlreadyFiled($filed), 200);
        }

        $libraryFileManager = new LibraryFileManager($contextId);
        $serverFileName = ContractFilingRequest::serverFileName($submissionId, $filing['sha256']);
        $path = $libraryFileManager->getBasePath() . $serverFileName;

        $lock = null;
        $libraryFileId = null;
        try {
            if (!is_dir(dirname($path))) {
                $libraryFileManager->mkdirtree(dirname($path));
            }

            // 'c' creates the file without truncating it. The exclusive lock
            // makes a second request for the same PDF wait here, then find
            // the row the first one wrote.
            $lock = fopen($path, 'cb');
            if ($lock === false || !flock($lock, LOCK_EX)) {
                throw new \RuntimeException('contract file could not be opened');
            }

            $filed = $this->findFiledContract($libraryFileDao, $submissionId, $contextId, $filing['sha256']);
            if ($filed) {
                flock($lock, LOCK_UN);
                fclose($lock);
                return $response->withJson($this->contractAlreadyFiled($filed), 200);
            }

            $this->storeContractFile($lock, $filing['content']);
            $libraryFileManager->setMode($path, FILE_MODE_MASK);

            $libraryFile = $libraryFileDao->newDataObject();
            $libraryFile->setContextId($contextId);
            $libraryFile->setSubmissionId($submissionId);
            $libraryFile->setServerFileName($serverFileName);
            $libraryFile->setOriginalFileName($filing['fileName']);
            $libraryFile->setFileType('application/pdf');
            $libraryFile->setFileSize(strlen($filing['content']));
            $libraryFile->setType(LIBRARY_FILE_TYPE_CONTRACT);
            $libraryFile->setDateUploaded(Core::getCurrentDate());
            $libraryFile->setDateModified(Core::getCurrentDate());
            $libraryFile->setPublicAccess(false);
            $libraryFile->setName($this->contractLibraryName($context->getPrimaryLocale()), $context->getPrimaryLocale());
            // Persisted through the plugin's LibraryFileDAO additional-field hook.
            $libraryFile->setData('xmlEditorContractSignedAt', $filing['signedAt']);

            $libraryFileId = (int) $libraryFileDao->insertObject($libraryFile);

            flock($lock, LOCK_UN);
            fclose($lock);
            $lock = null;
        } catch (\Throwable $e) {
            error_log('XML Editor fileContract error: ' . $e->getMessage()
                . ' in ' . $e->getFile() . ':' . $e->getLine());
            if (is_resource($lock)) {
                // No library row points at the file, so it must not stay behind.
                if ($libraryFileId === null) {
                    @unlink($path);
                }
                flock($lock, LOCK_UN);
                fclose($lock);
            }
            return $this->contractError($response, 500, 'internal_error', 'The contract could not be filed.');
        }

        // The file is filed at this point. A failed log entry is reported, not rolled back.
        $logged = false;
        try {
            import('lib.pkp.classes.log.SubmissionLog');
            import('classes.log.SubmissionEventLogEntry');
            SubmissionLog::logEvent(
                $request,
                $submission,
                SUBMISSION_LOG_TYPE_DEFAULT,
                'plugins.generic.xmlEditor.log.contractFiled',
                ['message' => $filing['logMessage']]
            );
            $logged = true;
        } catch (\Throwable $e) {
            error_log('XML Editor fileContract log error: ' . $e->getMessage()
                . ' in ' . $e->getFile() . ':' . $e->getLine());
        }

        return $response->withJson([
            'libraryFileId' => $libraryFileId,
            'logged' => $logged,
            'alreadyFiled' => false,
        ], 201);
    }

    /**
     * @param \LibraryFileDAO $libraryFileDao
     * @param int $submissionId
     * @param int $contextId
     * @param string $sha256
     * @return \LibraryFile|null the contract already filed for this submission with this hash
     */
    private function findFiledContract($libraryFileDao, $submissionId, $contextId, $sha256)
    {
        $files = $libraryFileDao->getBySubmissionId($submissionId, LIBRARY_FILE_TYPE_CONTRACT, $contextId);
        while ($file = $files->next()) {
            $marker = ContractFilingRequest::sha256FromServerFileName($file->getServerFileName(), $submissionId);
            if ($marker !== null && hash_equals($marker, $sha256)) {
                return $file;
            }
        }
        return null;
    }

    /**
     * @param \LibraryFile $libraryFile
     * @return array
     */
    private function contractAlreadyFiled($libraryFile)
    {
        return [
            'libraryFileId' => (int) $libraryFile->getId(),
            'logged' => false,
            'alreadyFiled' => true,
        ];
    }

    /**
     * Write the PDF through the locked handle.
     *
     * @param resource $handle
     * @param string $bytes
     */
    private function storeContractFile($handle, $bytes)
    {
        if (!ftruncate($handle, 0) || !rewind($handle)) {
            throw new \RuntimeException('contract file could not be reset');
        }
        $length = strlen($bytes);
        $written = 0;
        while ($written < $length) {
            $chunk = fwrite($handle, substr($bytes, $written, 1048576));
            if ($chunk === false || $chunk === 0) {
                throw new \RuntimeException('contract file could not be written');
            }
            $written += $chunk;
        }
        if (!fflush($handle)) {
            throw new \RuntimeException('contract file could not be flushed');
        }
    }

    /**
     * @param string $locale
     * @return string name shown in the submission library
     */
    private function contractLibraryName($locale)
    {
        $name = __('plugins.generic.xmlEditor.contract.libraryName', [], $locale);
        // "##key##" means the plugin locale is not loaded for this language.
        if (!is_string($name) || $name === '' || strncmp($name, '##', 2) === 0) {
            return 'Publishing agreement (signed)';
        }
        return $name;
    }

    /**
     * Error body of the contracts route: a stable code and a plain sentence.
     * Never carries request content.
     */
    private function contractError($response, $status, $error, $errorMessage)
    {
        return $response->withJson([
            'error' => $error,
            'errorMessage' => $errorMessage,
        ], (int) $status);
    }

    /**
     * Verify the requesting user may act on the given submission.
     *
     * Role assignment alone is not enough: the routes only establish that the
     * user holds a role somewhere in this context, not that the submission
     * named in the path belongs to that context or to this user. Without this
     * the submissionId/submissionFileId path parameter is a direct object
     * reference into the whole installation.
     *
     * Editorial roles (manager, sub-editor) may act on any submission in their
     * own context; everyone else additionally needs a stage assignment.
     *
     * @param \PKPRequest $request
     * @param \Submission $submission
     * @return array|null ['status' => int, 'error' => string] on denial, null when allowed
     */
    private function authorizeSubmissionAccess($request, $submission)
    {
        $context = $request->getContext();

        // 404 rather than 403: a submission outside this context should not be
        // distinguishable from one that does not exist.
        if (!$context || $submission->getData('contextId') != $context->getId()) {
            return ['status' => 404, 'error' => 'api.404.resourceNotFound'];
        }

        $user = $request->getUser();
        if (!$user) {
            return ['status' => 401, 'error' => 'api.401.authorizationRequired'];
        }

        $userRoles = (array) $this->getAuthorizedContextObject(ASSOC_TYPE_USER_ROLES);
        $editorialRoles = [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR];

        if (array_intersect($editorialRoles, $userRoles)) {
            return null;
        }

        // ROLE_ID_ASSISTANT and ROLE_ID_AUTHOR must be assigned to this
        // particular submission before they may touch it.
        $stageAssignmentDao = DAORegistry::getDAO('StageAssignmentDAO');
        $assignments = $stageAssignmentDao->getBySubmissionAndUserIdAndStageId(
            $submission->getId(),
            $user->getId()
        );

        if (!$assignments->next()) {
            return ['status' => 403, 'error' => 'api.403.unauthorized'];
        }

        return null;
    }

    /**
     * GET submissions/workflow-state?ids=1,2,3 — status, stage, latest review
     * round and newest decision of up to 100 submissions in one call.
     *
     * Every id passes the same guard as the single-submission routes. An id
     * that does not exist, lies in another journal or is not visible to the
     * caller lands in `notFound`, so the answer never tells those apart.
     *
     * @param \Slim\Http\Request $slimRequest
     * @param \Slim\Http\Response $response
     * @param array $args
     * @return \Slim\Http\Response
     */
    public function getWorkflowState($slimRequest, $response, $args)
    {
        import('plugins.generic.xmlEditor.classes.WorkflowState');
        $request = $this->getRequest();

        $queryParams = $slimRequest->getQueryParams();
        $parsed = WorkflowState::parseIds($queryParams['ids'] ?? null);
        if (!$parsed['ok']) {
            return $response->withJson(['error' => $parsed['error'], 'errorMessage' => $parsed['errorMessage']], $parsed['status']);
        }

        $userRoles = (array) $this->getAuthorizedContextObject(ASSOC_TYPE_USER_ROLES);
        $isSiteAdmin = in_array(ROLE_ID_SITE_ADMIN, $userRoles);
        $reviewRoundDao = DAORegistry::getDAO('ReviewRoundDAO'); /* @var $reviewRoundDao ReviewRoundDAO */
        $editDecisionDao = DAORegistry::getDAO('EditDecisionDAO'); /* @var $editDecisionDao EditDecisionDAO */

        $rows = [];
        $notFound = [];
        foreach ($parsed['ids'] as $id) {
            $submission = Services::get('submission')->get($id);
            if (!$submission) {
                $notFound[] = $id;
                continue;
            }
            $denied = $this->authorizeSubmissionAccess($request, $submission);
            // A site admin holds no role in the journal but may read every
            // submission of it, as in core; the context check has passed when
            // the guard answers 403.
            if ($denied !== null && !($denied['status'] === 403 && $isSiteAdmin)) {
                $notFound[] = $id;
                continue;
            }

            $reviewRounds = [];
            foreach ([3] as $reviewStage) {
                $round = $reviewRoundDao->getLastReviewRoundBySubmissionId($id, $reviewStage);
                if ($round) {
                    $reviewRounds[] = [
                        'stageId' => (int) $round->getStageId(),
                        'round' => (int) $round->getRound(),
                        'status' => $this->intOrNull($round->getStatus()),
                    ];
                }
            }

            $rows[] = WorkflowState::row(
                $id,
                $this->intOrNull($submission->getData('status')),
                $this->intOrNull($submission->getData('stageId')),
                $submission->getData('dateLastActivity') ?: null,
                $reviewRounds,
                WorkflowState::latestDecision($editDecisionDao->getEditorDecisions($id))
            );
        }

        return $response->withJson(['submissions' => $rows, 'notFound' => $notFound], 200);
    }

    /** @param mixed $value */
    private function intOrNull($value)
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    // ---------------------------------------------------------------------
    // Read-only system inventory (pubReady plugin dashboard)
    // ---------------------------------------------------------------------

    /** GET system/info — application, core version, plugin API version, host capabilities. */
    public function getSystemInfo($slimRequest, $response, $args)
    {
        import('plugins.generic.xmlEditor.classes.FileApi');
        import('plugins.generic.xmlEditor.classes.SystemInventory');
        $versionDao = DAORegistry::getDAO('VersionDAO'); /* @var $versionDao VersionDAO */
        $core = $versionDao->getCurrentVersion();
        $self = $versionDao->getCurrentVersion('plugins.generic', 'xmlEditor', true);

        $tar = Config::getVar('cli', 'tar');
        $pluginDir = Core::getBaseDir() . '/plugins/generic/xmlEditor';

        return $response->withJson([
            'application' => Application::get()->getName(),
            'version' => $core ? $core->getVersionString() : null,
            'pluginApiVersion' => SystemInventory::API_VERSION,
            'fileApi' => FileApi::LEVEL,
            'capabilities' => SystemInventory::capabilities(),
            'php' => PHP_VERSION,
            // allow_plugin_install exists only from OJS 3.6; older releases have no switch.
            'installMode' => 'n/a',
            'execAvailable' => SystemInventory::isExecAvailable(),
            'tarAvailable' => !empty($tar) && file_exists($tar),
            // 3.3 has no plugin_gallery_urls setting; report the hard-coded default.
            'galleryUrls' => [defined('PLUGIN_GALLERY_XML_URL') ? PLUGIN_GALLERY_XML_URL : 'https://pkp.sfu.ca/ojs/xml/plugins.xml'],
            'xmlEditor' => [
                'version' => $self ? $self->getVersionString() : null,
                'branch' => SystemInventory::readGitBranch($pluginDir),
            ],
        ], 200);
    }

    /** GET system/plugins — every current `versions` row for a plugin, with per-context enabled flags. */
    public function listInstalledPlugins($slimRequest, $response, $args)
    {
        import('plugins.generic.xmlEditor.classes.SystemInventory');
        $versionDao = DAORegistry::getDAO('VersionDAO'); /* @var $versionDao VersionDAO */
        $baseDir = Core::getBaseDir();

        // enabled flags: plugin_settings.plugin_name is the lower-cased class name; context_id 0 = site.
        $enabledByPlugin = [];
        $settings = $versionDao->retrieve(
            "SELECT plugin_name, context_id, setting_value FROM plugin_settings WHERE setting_name = 'enabled'"
        );
        foreach ($settings as $s) {
            $s = (array) $s;
            $name = strtolower((string) $s['plugin_name']);
            $ctx = (int) $s['context_id'];
            $enabledByPlugin[$name][$ctx] = ((string) $s['setting_value']) === '1';
        }

        $plugins = [];
        $rows = $versionDao->retrieve(
            "SELECT * FROM versions WHERE current = 1 AND product_type LIKE 'plugins.%' ORDER BY product_type, product"
        );
        foreach ($rows as $row) {
            $plugin = SystemInventory::versionRowToArray((array) $row, $baseDir);
            $flags = $enabledByPlugin[strtolower((string) $plugin['className'])] ?? [];
            $contexts = [];
            foreach ($flags as $ctx => $on) {
                if ($ctx !== 0) {
                    $contexts[(string) $ctx] = $on;
                }
            }
            $plugin['enabled'] = [
                'site' => array_key_exists(0, $flags) ? $flags[0] : null,
                'contexts' => (object) $contexts,
            ];
            $plugins[] = $plugin;
        }

        return $response->withJson(['success' => true, 'plugins' => $plugins], 200);
    }

    /** GET system/plugins/gallery — OJS's own newest-compatible verdict per gallery plugin. */
    public function listGalleryVerdicts($slimRequest, $response, $args)
    {
        import('plugins.generic.xmlEditor.classes.SystemInventory');
        $galleryDao = DAORegistry::getDAO('PluginGalleryDAO'); /* @var $galleryDao PluginGalleryDAO */

        try {
            $galleryPlugins = $galleryDao->getNewestCompatible(Application::get());
        } catch (Throwable $e) {
            // 3.3 has no timeout or cache: an unreachable gallery throws. Report it, do not 500.
            return $response->withJson(['reachable' => false, 'error' => $e->getMessage(), 'plugins' => []], 200);
        }

        $out = [];
        foreach ($galleryPlugins as $gp) { /* @var $gp GalleryPlugin */
            $installed = $gp->getInstalledVersion();
            $galleryVersion = $gp->getVersion();
            $galleryVersion = $galleryVersion !== null && $galleryVersion !== '' ? (string) $galleryVersion : null;
            $out[] = [
                'category' => $gp->getCategory(),
                'product' => $gp->getProduct(),
                'name' => $gp->getLocalizedName(),
                'galleryVersion' => $galleryVersion,
                'installedVersion' => $installed ? $installed->getVersionString() : null,
                'status' => SystemInventory::mapGalleryStatus((int) $gp->getCurrentStatus(), $galleryVersion),
                'packageUrl' => $gp->getReleasePackage(),
                'md5' => $gp->getReleaseMD5(),
                'certifications' => array_values((array) $gp->getReleaseCertifications()),
                'homepage' => $gp->getHomepage(),
                'releaseDate' => $gp->getDate() ? date('Y-m-d', (int) $gp->getDate()) : null,
            ];
        }

        return $response->withJson(['reachable' => true, 'plugins' => $out], 200);
    }
}
