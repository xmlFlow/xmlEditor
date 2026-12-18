<?php

namespace APP\plugins\generic\xmlEditor\api\v1\xmlEditor;

use APP\core\Application;
use APP\core\Services;
use APP\facades\Repo;
use PKP\handler\APIHandler;
use PKP\security\authorization\ContextAccessPolicy;
use PKP\security\authorization\UserRolesRequiredPolicy;
use PKP\security\Role;
use PKP\plugins\PluginRegistry;
use PKP\db\DAORegistry;
use PKP\file\FileManager;
use PKP\file\PrivateFileManager;
use PKP\submission\PKPSubmission;
use PKP\submissionFile\SubmissionFile;
use PKP\facades\Locale;
use Illuminate\Support\Facades\DB;

use APP\plugins\generic\xmlEditor\FileApi;
use PKP\context\LibraryFile;
use PKP\plugins\Hook;
use APP\file\LibraryFileManager;

use APP\plugins\generic\xmlEditor\ContractFilingRequest;
use APP\plugins\generic\xmlEditor\JournalMetadataService;
use APP\plugins\generic\xmlEditor\LocaleFilterService;
use APP\plugins\generic\xmlEditor\SectionList;
use APP\plugins\generic\xmlEditor\SystemInventory;
use APP\plugins\generic\xmlEditor\WorkflowState;
use PKP\config\Config;
use PKP\core\Core;
use PKP\core\PKPString;
use PKP\plugins\PluginGalleryDAO;

class XmlEditorAPIHandler extends APIHandler
{
    protected $_handlerPath = 'xmlEditor';

    /** Activity-log event type of a filed publishing agreement (plugin-owned, outside the core ranges). */
    private const EVENT_TYPE_CONTRACT_FILED = 0x10000F01;

    public function __construct()
    {
        $this->_endpoints = [
            'GET' => [
                [
                    'pattern' => $this->getEndpointPattern() . '/journals',
                    'handler' => [$this, 'listJournals'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/journals/{journalId}',
                    'handler' => [$this, 'getJournalById'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/journal-metadata',
                    'handler' => [$this, 'getJournalMetadata'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT, Role::ROLE_ID_AUTHOR],
                ],
                // Read-only list of the request journal's sections (pubReady).
                [
                    'pattern' => $this->getEndpointPattern() . '/sections',
                    'handler' => [$this, 'listSections'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT, Role::ROLE_ID_AUTHOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/sync-status',
                    'handler' => [$this, 'getSyncStatus'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/stored-metadata',
                    'handler' => [$this, 'getStoredMetadata'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT, Role::ROLE_ID_AUTHOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/document/{submissionFileId}',
                    'handler' => [$this, 'getDocument'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT, Role::ROLE_ID_AUTHOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/media/{submissionFileId}/{fileId}',
                    'handler' => [$this, 'getMedia'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT, Role::ROLE_ID_AUTHOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/workflow-files/{submissionId}',
                    'handler' => [$this, 'listWorkflowFiles'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT, Role::ROLE_ID_AUTHOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/workflow-files/{submissionId}/{submissionFileId}/download',
                    'handler' => [$this, 'downloadWorkflowFile'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT, Role::ROLE_ID_AUTHOR],
                ],
                // File API level 4 (pubReady): editorial roles only; each submission is
                // re-checked by editorialFileSubmission.
                [
                    'pattern' => $this->getEndpointPattern() . '/files/{submissionId}',
                    'handler' => [$this, 'listFiles'],
                    'roles' => [Role::ROLE_ID_SITE_ADMIN, Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/files/{submissionId}/{submissionFileId}/download',
                    'handler' => [$this, 'downloadFile'],
                    'roles' => [Role::ROLE_ID_SITE_ADMIN, Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/genres',
                    'handler' => [$this, 'listGenres'],
                    'roles' => [Role::ROLE_ID_SITE_ADMIN, Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/submissions',
                    'handler' => [$this, 'listSubmissions'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR],
                ],
                // Read-only workflow state of several submissions (pubReady Editorial Office).
                [
                    'pattern' => $this->getEndpointPattern() . '/submissions/workflow-state',
                    'handler' => [$this, 'getWorkflowState'],
                    'roles' => [Role::ROLE_ID_SITE_ADMIN, Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT],
                ],
                // Read-only system inventory for the pubReady plugin dashboard.
                [
                    'pattern' => $this->getEndpointPattern() . '/system/info',
                    'handler' => [$this, 'getSystemInfo'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SITE_ADMIN],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/system/plugins',
                    'handler' => [$this, 'listInstalledPlugins'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SITE_ADMIN],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/system/plugins/gallery',
                    'handler' => [$this, 'listGalleryVerdicts'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SITE_ADMIN],
                ],
            ],
            'PUT' => [
                [
                    'pattern' => $this->getEndpointPattern() . '/document/{submissionFileId}',
                    'handler' => [$this, 'saveDocument'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT, Role::ROLE_ID_AUTHOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/galleyFile/{submissionId}/{submissionFileId}',
                    'handler' => [$this, 'updateGalleyFile'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR],
                ],
            ],
            'POST' => [
                // File API level 4 (pubReady): editorial roles only.
                [
                    'pattern' => $this->getEndpointPattern() . '/files/{submissionId}',
                    'handler' => [$this, 'uploadFile'],
                    'roles' => [Role::ROLE_ID_SITE_ADMIN, Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/files/{submissionId}/{submissionFileId}/revision',
                    'handler' => [$this, 'reviseFile'],
                    'roles' => [Role::ROLE_ID_SITE_ADMIN, Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/sync-metadata',
                    'handler' => [$this, 'syncMetadata'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/journals/{journalId}/sync',
                    'handler' => [$this, 'syncJournalById'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/convert/docx/{submissionFileId}',
                    'handler' => [$this, 'convertDocxToJats'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT, Role::ROLE_ID_AUTHOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/convert/jats/{submissionFileId}',
                    'handler' => [$this, 'convertJatsToJats'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT, Role::ROLE_ID_AUTHOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/media/{submissionFileId}',
                    'handler' => [$this, 'uploadMedia'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT, Role::ROLE_ID_AUTHOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/galley/{submissionId}',
                    'handler' => [$this, 'createGalley'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/production-file/{submissionId}',
                    'handler' => [$this, 'createProductionFile'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/galleys/{submissionId}',
                    'handler' => [$this, 'createMultipleGalleys'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/htmlGalley/{submissionId}',
                    'handler' => [$this, 'createHtmlGalley'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/dependentFile/{submissionId}',
                    'handler' => [$this, 'uploadDependentFile'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/contributors/{submissionId}/{publicationId}',
                    'handler' => [$this, 'updateContributors'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/publication-metadata/{submissionId}/{publicationId}',
                    'handler' => [$this, 'updatePublicationMetadata'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/submissions/{submissionId}/contracts',
                    'handler' => [$this, 'fileContract'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR],
                ],
            ],
            'DELETE' => [
                [
                    'pattern' => $this->getEndpointPattern() . '/media/{submissionFileId}/{fileId}',
                    'handler' => [$this, 'deleteMedia'],
                    'roles' => [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT, Role::ROLE_ID_AUTHOR],
                ],
            ],
        ];

        parent::__construct();
    }

    public function authorize($request, &$args, $roleAssignments)
    {
        $this->addPolicy(new ContextAccessPolicy($request, $roleAssignments));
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
     */
    public function listSections($slimRequest, $response, $args)
    {
        $request = $this->getRequest();
        $context = $request->getContext();

        if (!$context) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $sections = Repo::section()
            ->getCollector()
            ->filterByContextIds([$context->getId()])
            ->getMany();

        $rows = [];
        foreach ($sections as $section) {
            // getData, not getIsInactive()/getSequence(): their bool/float return
            // types throw on a row that holds NULL.
            $rows[] = SectionList::row(
                $section->getId(),
                $section->getData('title'),
                $section->getData('abbrev'),
                $section->getData('isInactive'),
                $section->getData('sequence')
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

    public function listJournals($slimRequest, $response, $args)
    {
        $journalDao = DAORegistry::getDAO('JournalDAO');
        $journals = $journalDao->getAll(true);

        $plugin = PluginRegistry::getPlugin('generic', 'xmleditorplugin');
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
            $request = Application::get()->getRequest();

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
                'ojsUrl' => $request->getBaseUrl() . '/' . $journal->getPath(),
                'ojsImportUrl' => $request->getBaseUrl() . '/' . $journal->getPath() . '/management/importexport',
                'ojsSubmissionsUrl' => $request->getBaseUrl() . '/' . $journal->getPath() . '/submissions',
                'ojsSettingsUrl' => $request->getBaseUrl() . '/' . $journal->getPath() . '/management/settings/context',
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
        $metadataService = $plugin ? new JournalMetadataService($plugin) : null;

        $syncStatus = null;
        $storedMetadata = null;
        if ($metadataService) {
            $syncStatus = $metadataService->getSyncStatus($journalId);
            $storedMetadata = $metadataService->getStoredMetadata($journalId);
        }

        $slug = $this->generateSlug($journal->getLocalizedName(), $journal->getPath());
        $request = Application::get()->getRequest();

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
            'ojsUrl' => $request->getBaseUrl() . '/' . $journal->getPath(),
            'ojsImportUrl' => $request->getBaseUrl() . '/' . $journal->getPath() . '/management/importexport',
            'ojsSubmissionsUrl' => $request->getBaseUrl() . '/' . $journal->getPath() . '/submissions',
            'ojsSettingsUrl' => $request->getBaseUrl() . '/' . $journal->getPath() . '/management/settings/context',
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
        $submissionFile = Repo::submissionFile()->get($submissionFileId);

        if (!$submissionFile) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $submission = Repo::submission()->get($submissionFile->getData('submissionId'));
        if (!$submission) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $dar = new \APP\plugins\generic\xmlEditor\DAR();
        $request = $this->getRequest();

        $documentData = $dar->build($request, $submissionFile);

        return $response->withJson($documentData, 200);
    }

    public function saveDocument($slimRequest, $response, $args)
    {
        $submissionFileId = (int) $args['submissionFileId'];
        $submissionFile = Repo::submissionFile()->get($submissionFileId);

        if (!$submissionFile) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $request = $this->getRequest();
        $context = $request->getContext();
        $submission = Repo::submission()->get($submissionFile->getData('submissionId'));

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

        $fileManager = new FileManager();
        $extension = $fileManager->parseFileExtension($submissionFile->getData('path'));
        $submissionDir = Repo::submissionFile()->getSubmissionDir(
            $context->getData('id'),
            $submission->getData('id')
        );
        $fileId = Services::get('file')->add(
            $tmpfname,
            $submissionDir . '/' . uniqid() . '.' . $extension
        );

        Repo::submissionFile()->edit(
            $submissionFile,
            ['fileId' => $fileId, 'uploaderUserId' => $request->getUser()->getId()]
        );

        unlink($tmpfname);

        $dependentFiles = [];
        if (!empty($images)) {
            $formLocales = $context->getSupportedFormLocales();

            foreach ($images as $image) {
                if (empty($image['filename']) || empty($image['data'])) {
                    continue;
                }

                $existingDependentFiles = Repo::submissionFile()
                    ->getCollector()
                    ->filterByAssoc(ASSOC_TYPE_SUBMISSION_FILE, [$submissionFile->getId()])
                    ->filterBySubmissionIds([$submission->getId()])
                    ->filterByFileStages([SubmissionFile::SUBMISSION_FILE_DEPENDENT])
                    ->getMany();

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
                    Repo::submissionFile()->edit(
                        $existingFile,
                        ['fileId' => $imageFileId, 'uploaderUserId' => $request->getUser()->getId()]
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

                    $depSubmissionFile = Repo::submissionFile()->newDataObject([
                        'fileId' => $imageFileId,
                        'submissionId' => $submission->getId(),
                        'fileStage' => SubmissionFile::SUBMISSION_FILE_DEPENDENT,
                        'assocType' => ASSOC_TYPE_SUBMISSION_FILE,
                        'assocId' => $submissionFile->getId(),
                        'genreId' => $imageGenreId,
                        'name' => array_fill_keys($formLocales, $image['filename']),
                        'mimetype' => $mimeType,
                        'uploaderUserId' => $request->getUser()->getId(),
                    ]);

                    $depSubmissionFileId = Repo::submissionFile()->add($depSubmissionFile);

                    $dependentFiles[] = [
                        'filename' => $image['filename'],
                        'submissionFileId' => $depSubmissionFileId,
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

        $submissionFile = Repo::submissionFile()->get($submissionFileId);

        if (!$submissionFile) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        if (!in_array($submissionFile->getData('mimetype'), ['text/xml', 'application/xml'])) {
            return $response->withStatus(400)->withJsonError('api.400.invalidRequest');
        }

        $dependentFiles = Repo::submissionFile()
            ->getCollector()
            ->filterByAssoc(ASSOC_TYPE_SUBMISSION_FILE, [$submissionFileId])
            ->filterBySubmissionIds([$submissionFile->getData('submissionId')])
            ->filterByFileStages([SubmissionFile::SUBMISSION_FILE_DEPENDENT])
            ->getMany();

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
        $submissionFile = Repo::submissionFile()->get($submissionFileId);

        if (!$submissionFile) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $request = $this->getRequest();
        $context = $request->getContext();
        $submission = Repo::submission()->get($submissionFile->getData('submissionId'));

        if (!$submission) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $body = $slimRequest->getParsedBody();
        $media = isset($body['media']) ? $body['media'] : $body;

        if (empty($media) || !isset($media['data']) || !isset($media['fileName'])) {
            return $response->withStatus(400)->withJsonError('api.400.noContent');
        }

        $fileManager = new FileManager();
        $extension = $fileManager->parseFileExtension($media['fileName']);

        $genreId = $this->getImageGenreId($request, $extension);
        if (!$genreId) {
            return $response->withStatus(400)->withJsonError('api.400.invalidRequest');
        }

        $mediaBlob = base64_decode(preg_replace('#^data:\w+/\w+;base64,#i', '', $media['data']));
        $tempMediaFile = tempnam(sys_get_temp_dir(), 'xmleditor');
        file_put_contents($tempMediaFile, $mediaBlob);

        $formLocales = $context->getSupportedFormLocales();
        $submissionDir = Repo::submissionFile()->getSubmissionDir(
            $context->getData('id'),
            $submission->getData('id')
        );
        $fileId = Services::get('file')->add(
            $tempMediaFile,
            $submissionDir . '/' . uniqid() . '.' . $extension
        );
        unlink($tempMediaFile);

        $mediaFileName = !empty($media['fileName']) ? $media['fileName'] : 'media_' . date('YmdHis') . '.' . $extension;
        $newSubmissionFile = Repo::submissionFile()->newDataObject([
            'fileId' => $fileId,
            'name' => array_fill_keys($formLocales, $mediaFileName),
            'submissionId' => $submission->getData('id'),
            'uploaderUserId' => $request->getUser()->getId(),
            'assocType' => ASSOC_TYPE_SUBMISSION_FILE,
            'assocId' => $submissionFile->getData('id'),
            'genreId' => $genreId,
            'fileStage' => SubmissionFile::SUBMISSION_FILE_DEPENDENT,
        ]);

        $newSubmissionFileId = Repo::submissionFile()->add($newSubmissionFile);

        return $response->withJson([
            'success' => true,
            'submissionFileId' => $newSubmissionFileId,
            'fileId' => $fileId,
        ], 201);
    }

    public function deleteMedia($slimRequest, $response, $args)
    {
        $submissionFileId = (int) $args['submissionFileId'];
        $fileId = (int) $args['fileId'];

        $submissionFile = Repo::submissionFile()->get($submissionFileId);

        if (!$submissionFile) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $dependentFiles = Repo::submissionFile()
            ->getCollector()
            ->filterByAssoc(ASSOC_TYPE_SUBMISSION_FILE, [$submissionFileId])
            ->filterBySubmissionIds([$submissionFile->getData('submissionId')])
            ->filterByFileStages([SubmissionFile::SUBMISSION_FILE_DEPENDENT])
            ->getMany();

        foreach ($dependentFiles as $dependentFile) {
            if ($dependentFile->getData('fileId') == $fileId) {
                Repo::submissionFile()->delete($dependentFile);
                return $response->withJson(['success' => true], 200);
            }
        }

        return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
    }

    public function convertDocxToJats($slimRequest, $response, $args)
    {
        $submissionFileId = (int) $args['submissionFileId'];
        $submissionFile = Repo::submissionFile()->get($submissionFileId);

        if (!$submissionFile) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $mimeType = $submissionFile->getData('mimetype');
        if ($mimeType !== 'application/vnd.openxmlformats-officedocument.wordprocessingml.document') {
            return $response->withStatus(400)->withJsonError('api.400.invalidRequest');
        }

        $request = $this->getRequest();
        $context = $request->getContext();
        $submission = Repo::submission()->get($submissionFile->getData('submissionId'));

        if (!$submission) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        try {
            require_once dirname(__FILE__) . '/../../../lib/docxToJats/vendor/autoload.php';

            $fileManager = new PrivateFileManager();
            $filePath = $fileManager->getBasePath() . '/' . $submissionFile->getData('path');

            $docxArchive = new \docx2jats\DOCXArchive($filePath);
            $jatsDocument = new \docx2jats\jats\Document($docxArchive);
            $jatsXML = $jatsDocument->saveXML();

            $tmpfname = tempnam(sys_get_temp_dir(), 'xmleditor');
            file_put_contents($tmpfname, $jatsXML);

            $submissionDir = Repo::submissionFile()->getSubmissionDir(
                $context->getData('id'),
                $submission->getData('id')
            );
            $newFileId = Services::get('file')->add(
                $tmpfname,
                $submissionDir . '/' . uniqid() . '.xml'
            );

            $newName = [];
            $existingNames = $submissionFile->getData('name');
            $formLocales = $context->getSupportedFormLocales();

            if (!empty($existingNames)) {
                foreach ($existingNames as $localeKey => $name) {
                    $newName[$localeKey] = pathinfo($name, PATHINFO_FILENAME) . '.xml';
                }
            } else {
                $defaultName = 'manuscript_' . date('YmdHis') . '.xml';
                $newName = array_fill_keys($formLocales, $defaultName);
            }

            $newSubmissionFile = Repo::submissionFile()->newDataObject([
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

            $newSubmissionFileId = Repo::submissionFile()->add($newSubmissionFile);
            $newSubmissionFile = Repo::submissionFile()->get($newSubmissionFileId);
            unlink($tmpfname);

            $mediaData = $docxArchive->getMediaFilesContent();
            if (!empty($mediaData)) {
                $this->attachImagesFromDocx($request, $submission, $newSubmissionFile, $mediaData);
            }

            return $response->withJson([
                'success' => true,
                'submissionFileId' => $newSubmissionFileId,
                'fileId' => $newFileId,
            ], 201);
        } catch (\Exception $e) {
            error_log('XML Editor DOCX conversion error: ' . $e->getMessage());
            return $response->withStatus(500)->withJsonError('api.500.internalServerError');
        }
    }

    public function convertJatsToJats($slimRequest, $response, $args)
    {
        $submissionFileId = (int) $args['submissionFileId'];
        $submissionFile = Repo::submissionFile()->get($submissionFileId);

        if (!$submissionFile) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $mimeType = $submissionFile->getData('mimetype');
        if (!in_array(strtolower($mimeType), ['text/xml', 'application/xml'])) {
            return $response->withStatus(400)->withJsonError('api.400.invalidRequest');
        }

        $request = $this->getRequest();
        $context = $request->getContext();
        $submission = Repo::submission()->get($submissionFile->getData('submissionId'));

        if (!$submission) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $body = $slimRequest->getParsedBody();

        try {
            require_once dirname(__FILE__) . '/../../../lib/jatsConverter/vendor/autoload.php';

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

            $submissionDir = Repo::submissionFile()->getSubmissionDir(
                $context->getData('id'),
                $submission->getData('id')
            );
            $newFileId = Services::get('file')->add(
                $tmpOutputFile,
                $submissionDir . '/' . uniqid() . '_converted.xml'
            );

            $newName = [];
            $existingNames = $submissionFile->getData('name');
            $formLocales = $context->getSupportedFormLocales();

            if (!empty($existingNames)) {
                foreach ($existingNames as $localeKey => $name) {
                    $baseName = pathinfo($name, PATHINFO_FILENAME);
                    $newName[$localeKey] = $baseName . '_converted.xml';
                }
            } else {
                $defaultName = 'manuscript_converted_' . date('YmdHis') . '.xml';
                $newName = array_fill_keys($formLocales, $defaultName);
            }

            $newSubmissionFile = Repo::submissionFile()->newDataObject([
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

            $newSubmissionFileId = Repo::submissionFile()->add($newSubmissionFile);
            $newSubmissionFile = Repo::submissionFile()->get($newSubmissionFileId);

            $this->copyDependentFiles($request, $submission, $submissionFile, $newSubmissionFile, $context);

            unlink($tmpInputFile);
            unlink($tmpOutputFile);

            return $response->withJson([
                'success' => true,
                'submissionFileId' => $newSubmissionFileId,
                'fileId' => $newFileId,
                'messages' => $result->getMessages(),
            ], 201);
        } catch (\Exception $e) {
            error_log('XML Editor JATS conversion error: ' . $e->getMessage());
            return $response->withStatus(500)->withJsonError('api.500.internalServerError');
        }
    }

    public function createGalley($slimRequest, $response, $args)
    {
      try {
        $submissionId = (int) $args['submissionId'];
        $submission = Repo::submission()->get($submissionId);

        if (!$submission) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $request = $this->getRequest();
        $context = $request->getContext();
        $body = $slimRequest->getParsedBody();

        if (empty($body['jatsXml'])) {
            return $response->withStatus(400)->withJsonError('api.400.noContent');
        }

        $publication = $this->resolvePublication($submission, $body['publicationId'] ?? null);
        if ($publication instanceof \Slim\Http\Response) {
            return $publication;
        }
        if (!$publication) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }
        if ($publication->getData('status') == PKPSubmission::STATUS_PUBLISHED) {
            return $response->withStatus(400)->withJsonError('api.400.invalidRequest');
        }

            $result = $this->createSingleGalley(
                $request,
                $context,
                $submission,
                $publication,
                $body['jatsXml'],
                'text/xml',
                '.xml',
                $body['label'] ?? 'XML',
                $body['locale'] ?? $submission->getData('locale'),
                $this->nextGalleySequence($publication),
                $body['images'] ?? []
            );

            return $response->withJson($result, 201);
        } catch (\Throwable $e) {
            error_log('XML Editor createGalley error: ' . $e->getMessage()
                . ' in ' . $e->getFile() . ':' . $e->getLine()
                . "\n" . $e->getTraceAsString());
            return $response->withStatus(500)->withJson([
                'success' => false,
                'error' => 'createGalley failed: ' . $e->getMessage(),
                'detail' => $e->getFile() . ':' . $e->getLine(),
            ]);
        }
    }

    public function createMultipleGalleys($slimRequest, $response, $args)
    {
        $submissionId = (int) $args['submissionId'];
        $submission = Repo::submission()->get($submissionId);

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
        $htmlContent = $body['htmlContent'] ?? null;
        $pdfContent = $body['pdfContent'] ?? null;
        $formats = $body['formats'] ?? [['format' => 'xml', 'label' => 'XML']];

        $publication = $this->resolvePublication($submission, $body['publicationId'] ?? null);
        if ($publication instanceof \Slim\Http\Response) {
            return $publication;
        }
        if (!$publication) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }
        if ($publication->getData('status') == PKPSubmission::STATUS_PUBLISHED) {
            return $response->withStatus(400)->withJsonError('api.400.invalidRequest');
        }

        $results = [];
        $seq = $this->nextGalleySequence($publication) - 1;

        foreach ($formats as $formatConfig) {
            $format = $formatConfig['format'] ?? 'xml';
            $label = $formatConfig['label'] ?? strtoupper($format);
            $seq++;

            try {
                if ($format === 'xml') {
                    $result = $this->createSingleGalley(
                        $request, $context, $submission, $publication,
                        $jatsXml, 'text/xml', '.xml', $label, $locale, $seq, $images
                    );
                } elseif ($format === 'html') {
                    $content = $htmlContent ?: $jatsXml;
                    $result = $this->createSingleGalley(
                        $request, $context, $submission, $publication,
                        $content, 'text/html', '.html', $label, $locale, $seq, $images
                    );
                } elseif ($format === 'pdf') {
                    if (!$pdfContent) {
                        $results[] = [
                            'format' => 'pdf',
                            'label' => $label,
                            'success' => false,
                            'error' => 'PDF content not provided',
                        ];
                        continue;
                    }
                    $pdfBinary = base64_decode($pdfContent);
                    $result = $this->createSingleGalley(
                        $request, $context, $submission, $publication,
                        $pdfBinary, 'application/pdf', '.pdf', $label, $locale, $seq, []
                    );
                } else {
                    $results[] = [
                        'format' => $format,
                        'label' => $label,
                        'success' => false,
                        'error' => 'Unsupported format',
                    ];
                    continue;
                }

                $result['format'] = $format;
                $result['label'] = $label;
                $results[] = $result;
            } catch (\Exception $e) {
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
        $submission = Repo::submission()->get($submissionId);

        if (!$submission) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $request = $this->getRequest();
        $context = $request->getContext();
        $body = $slimRequest->getParsedBody();

        if (empty($body['htmlContent'])) {
            return $response->withStatus(400)->withJsonError('api.400.noContent');
        }

        $publication = $this->resolvePublication($submission, $body['publicationId'] ?? null);
        if ($publication instanceof \Slim\Http\Response) {
            return $publication;
        }
        if (!$publication) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        try {
            $result = $this->createSingleGalley(
                $request,
                $context,
                $submission,
                $publication,
                $body['htmlContent'],
                'text/html',
                '.html',
                $body['label'] ?? 'HTML',
                $body['locale'] ?? $submission->getData('locale'),
                $this->nextGalleySequence($publication),
                $body['images'] ?? []
            );

            $result['message'] = 'HTML galley created with ' . count($result['dependentFiles']) . ' dependent images';
            return $response->withJson($result, 201);
        } catch (\Exception $e) {
            error_log('XML Editor createHtmlGalley error: ' . $e->getMessage());
            return $response->withStatus(500)->withJsonError('api.500.internalServerError');
        }
    }

    private function resolvePublication($submission, $publicationId)
    {
        if (!$publicationId) {
            return $submission->getCurrentPublication();
        }
        $publication = Repo::publication()->get((int) $publicationId);
        if (!$publication || $publication->getData('submissionId') != $submission->getId()) {
            $response = $this->getResponse();
            return $response->withStatus(400)->withJsonError('api.400.invalidRequest');
        }
        return $publication;
    }

    private function nextGalleySequence($publication): int
    {
        $existingGalleys = Repo::galley()->getCollector()
            ->filterByPublicationIds([$publication->getId()])
            ->getMany();
        $seq = 0;
        foreach ($existingGalleys as $existingGalley) {
            $seq = max($seq, (int) $existingGalley->getSequence());
        }
        return $seq + 1;
    }

    /**
     * Create a production-ready submission file (fileStage=11) with optional
     * dependent images. Does NOT create a publication_galleys row. Use this
     * from the editor's "Save" flow; reserve createGalley for publish-time.
     *
     * POST {baseUrl}/{contextPath}/api/v1/xmlEditor/production-file/{submissionId}
     * Body: { jatsXml: string, images?: [{filename, data, mimeType}] }
     */
    public function createProductionFile($slimRequest, $response, $args)
    {
      try {
        $submissionId = (int) $args['submissionId'];
        $submission = Repo::submission()->get($submissionId);

        if (!$submission) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $request = $this->getRequest();
        $context = $request->getContext();
        $body = $slimRequest->getParsedBody();

        if (empty($body['jatsXml'])) {
            return $response->withStatus(400)->withJsonError('api.400.noContent');
        }

        $formLocales = $context->getSupportedFormLocales();
        $submissionDir = Repo::submissionFile()->getSubmissionDir(
            $context->getData('id'),
            $submissionId
        );

        $tmpFile = tempnam(sys_get_temp_dir(), 'prodfile_');
        file_put_contents($tmpFile, $body['jatsXml']);
        $fileId = Services::get('file')->add(
            $tmpFile,
            $submissionDir . '/' . uniqid() . '.xml'
        );
        unlink($tmpFile);

        $genreId = $this->getGenreIdForMimeType($request, 'text/xml');
        $fileName = 'article_' . $submissionId . '.xml';

        $submissionFile = Repo::submissionFile()->newDataObject([
            'fileId' => $fileId,
            'submissionId' => $submissionId,
            'fileStage' => SubmissionFile::SUBMISSION_FILE_PRODUCTION_READY,
            'genreId' => $genreId,
            'name' => array_fill_keys($formLocales, $fileName),
            'mimetype' => 'text/xml',
            'uploaderUserId' => $request->getUser()->getId(),
        ]);
        $submissionFileId = Repo::submissionFile()->add($submissionFile);
        $submissionFile = Repo::submissionFile()->get($submissionFileId);

        $dependentFiles = $this->attachDependentImages(
            $request,
            $context,
            $submissionFile,
            $submissionDir,
            $formLocales,
            $body['images'] ?? []
        );

        return $response->withJson([
            'success' => true,
            'submissionFileId' => $submissionFileId,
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

    private function createSingleGalley(
        $request,
        $context,
        $submission,
        $publication,
        $content,
        string $mimeType,
        string $extension,
        string $label,
        string $locale,
        int $seq,
        array $images
    ): array {
        $submissionId = $submission->getId();
        $formLocales = $context->getSupportedFormLocales();
        $submissionDir = Repo::submissionFile()->getSubmissionDir(
            $context->getData('id'),
            $submissionId
        );

        $tmpFile = tempnam(sys_get_temp_dir(), 'galley_');
        file_put_contents($tmpFile, $content);
        $fileId = Services::get('file')->add(
            $tmpFile,
            $submissionDir . '/' . uniqid() . $extension
        );
        unlink($tmpFile);

        $genreId = $this->getGenreIdForMimeType($request, $mimeType);
        $fileName = 'article_' . $submissionId . $extension;

        $submissionFile = Repo::submissionFile()->newDataObject([
            'fileId' => $fileId,
            'submissionId' => $submissionId,
            'fileStage' => SubmissionFile::SUBMISSION_FILE_PRODUCTION_READY,
            'genreId' => $genreId,
            'name' => array_fill_keys($formLocales, $fileName),
            'mimetype' => $mimeType,
            'uploaderUserId' => $request->getUser()->getId(),
        ]);
        // OJS 3.4: Repo::submissionFile()->add() returns the new id (int), not the entity.
        $submissionFileId = Repo::submissionFile()->add($submissionFile);
        $submissionFile = Repo::submissionFile()->get($submissionFileId);

        $dependentFiles = $this->attachDependentImages(
            $request,
            $context,
            $submissionFile,
            $submissionDir,
            $formLocales,
            $images
        );

        $galley = Repo::galley()->newDataObject([
            'publicationId' => $publication->getId(),
            'submissionFileId' => $submissionFile->getId(),
            'label' => $label,
            'locale' => $locale,
        ]);
        $galley->setSequence($seq);

        $galleyId = Repo::galley()->add($galley);

        return [
            'success' => true,
            'galleyId' => $galleyId,
            'submissionFileId' => $submissionFile->getId(),
            'dependentFiles' => $dependentFiles,
        ];
    }

    private function attachDependentImages(
        $request,
        $context,
        $parentSubmissionFile,
        string $submissionDir,
        array $formLocales,
        array $images
    ): array {
        if (empty($images)) {
            return [];
        }

        $fileManager = new FileManager();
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

            $tmpImageFile = tempnam(sys_get_temp_dir(), 'galley_img_');
            file_put_contents($tmpImageFile, $imageBinary);

            $mimeType = $image['mimeType'] ?? mime_content_type($tmpImageFile);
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

            $depSubmissionFile = Repo::submissionFile()->newDataObject([
                'fileId' => $imageFileId,
                'submissionId' => $parentSubmissionFile->getData('submissionId'),
                'fileStage' => SubmissionFile::SUBMISSION_FILE_DEPENDENT,
                'assocType' => ASSOC_TYPE_SUBMISSION_FILE,
                'assocId' => $parentSubmissionFile->getId(),
                'genreId' => $imageGenreId,
                'name' => array_fill_keys($formLocales, $image['filename']),
                'mimetype' => $mimeType,
                'uploaderUserId' => $request->getUser()->getId(),
            ]);
            $depSubmissionFileId = Repo::submissionFile()->add($depSubmissionFile);

            $dependentFiles[] = [
                'filename' => $image['filename'],
                'submissionFileId' => $depSubmissionFileId,
            ];
        }

        return $dependentFiles;
    }

    public function uploadDependentFile($slimRequest, $response, $args)
    {
        return $response->withJson([
            'success' => false,
            'error' => 'Not implemented in this version',
        ], 501);
    }

    public function updateGalleyFile($slimRequest, $response, $args)
    {
        return $response->withJson([
            'success' => false,
            'error' => 'Not implemented in this version',
        ], 501);
    }

    public function listWorkflowFiles($slimRequest, $response, $args)
    {
        $submissionId = (int) $args['submissionId'];
        $submission = Repo::submission()->get($submissionId);

        if (!$submission) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        $queryParams = $slimRequest->getQueryParams();
        $requestedStages = isset($queryParams['stages'])
            ? array_map('intval', explode(',', $queryParams['stages']))
            : [4, 5];

        $fileStageMap = [
            4 => [SubmissionFile::SUBMISSION_FILE_COPYEDIT, SubmissionFile::SUBMISSION_FILE_FINAL],
            5 => [SubmissionFile::SUBMISSION_FILE_PRODUCTION_READY, SubmissionFile::SUBMISSION_FILE_PROOF],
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

        $filesIterator = Repo::submissionFile()
            ->getCollector()
            ->filterBySubmissionIds([$submissionId])
            ->filterByFileStages(array_unique($fileStages))
            ->getMany();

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
                'workflowStageName' => $workflowStage == 4 ? 'Copyediting' : 'Production',
                'createdAt' => $file->getData('createdAt'),
                'updatedAt' => $file->getData('updatedAt'),
                'uploaderUserId' => $file->getData('uploaderUserId'),
                'isDependent' => false,
                'parentFileId' => null,
            ];
        }

        foreach ($mainFileIds as $mainFileId) {
            $dependentFilesIterator = Repo::submissionFile()
                ->getCollector()
                ->filterByAssoc(ASSOC_TYPE_SUBMISSION_FILE, [$mainFileId])
                ->filterBySubmissionIds([$submissionId])
                ->filterByFileStages([SubmissionFile::SUBMISSION_FILE_DEPENDENT])
                ->getMany();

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
                    'fileStage' => SubmissionFile::SUBMISSION_FILE_DEPENDENT,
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

        $submissionFile = Repo::submissionFile()->get($submissionFileId);

        if (!$submissionFile) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        if ($submissionFile->getData('submissionId') != $submissionId) {
            return $response->withStatus(403)->withJsonError('api.403.unauthorized');
        }

        $allowedStages = [
            SubmissionFile::SUBMISSION_FILE_COPYEDIT,
            SubmissionFile::SUBMISSION_FILE_FINAL,
            SubmissionFile::SUBMISSION_FILE_PRODUCTION_READY,
            SubmissionFile::SUBMISSION_FILE_PROOF,
            SubmissionFile::SUBMISSION_FILE_DEPENDENT,
        ];

        if (!in_array($submissionFile->getData('fileStage'), $allowedStages)) {
            return $response->withStatus(403)->withJsonError('api.403.unauthorized');
        }

        if ($submissionFile->getData('fileStage') == SubmissionFile::SUBMISSION_FILE_DEPENDENT) {
            $parentFileId = $submissionFile->getData('assocId');
            if ($parentFileId) {
                $parentFile = Repo::submissionFile()->get($parentFileId);
                if (!$parentFile || !in_array($parentFile->getData('fileStage'), [
                    SubmissionFile::SUBMISSION_FILE_COPYEDIT,
                    SubmissionFile::SUBMISSION_FILE_FINAL,
                    SubmissionFile::SUBMISSION_FILE_PRODUCTION_READY,
                    SubmissionFile::SUBMISSION_FILE_PROOF,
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
        $context = $this->getRequest()->getContext();
        if (!$context) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }
        $genres = DAORegistry::getDAO('GenreDAO')->getEnabledByContextId((int) $context->getId());
        $rows = [];
        while ($genre = $genres->next()) {
            $rows[] = FileApi::genreRow($genre->getId(), $genre->getLocalizedName(), $genre->getCategory());
        }
        return $response->withJson($rows, 200);
    }

    /** GET files/{submissionId}?stages=1,2,3,4,5 */
    public function listFiles($slimRequest, $response, $args)
    {
        $submission = $this->editorialFileSubmission($args, $denied);
        if (!$submission) {
            return $response->withJson(['error' => $denied['error']], $denied['status']);
        }

        $queryParams = $slimRequest->getQueryParams();
        $fileStages = FileApi::fileStagesFor(FileApi::parseStages(isset($queryParams['stages']) && is_string($queryParams['stages']) ? $queryParams['stages'] : null));
        $files = [];
        if ($fileStages) {
            $files = Repo::submissionFile()
                ->getCollector()
                ->filterBySubmissionIds([$submission->getId()])
                ->filterByFileStages($fileStages)
                ->getMany()
                ->values()
                ->all();
        }

        return $response->withJson([
            'fileApi' => FileApi::LEVEL,
            'files' => $this->fileRows($submission, $files),
        ], 200);
    }

    /** GET files/{submissionId}/{submissionFileId}/download */
    public function downloadFile($slimRequest, $response, $args)
    {
        $submission = $this->editorialFileSubmission($args, $denied);
        if (!$submission) {
            return $response->withJson(['error' => $denied['error']], $denied['status']);
        }

        $submissionFileId = (int) $args['submissionFileId'];
        $submissionFile = Repo::submissionFile()->get($submissionFileId, $submission->getId());
        if (!$submissionFile || FileApi::stageIdFor((int) $submissionFile->getData('fileStage')) === null) {
            return $response->withJson(['error' => 'File not found'], 404);
        }

        $content = Services::get('file')->fs->read($submissionFile->getData('path'));
        if ($content === false) {
            return $response->withJson(['error' => 'File not readable'], 500);
        }

        $name = FileApi::cleanName((string) $submissionFile->getLocalizedData('name')) ?? ('file-' . $submissionFileId);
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
     */
    public function uploadFile($slimRequest, $response, $args)
    {
        $submission = $this->editorialFileSubmission($args, $denied);
        if (!$submission) {
            return $response->withJson(['error' => $denied['error']], $denied['status']);
        }

        $body = (array) $slimRequest->getParsedBody();
        $fileStage = filter_var($body['fileStage'] ?? null, FILTER_VALIDATE_INT);
        if ($fileStage === false || !FileApi::canUploadTo($fileStage)) {
            return $response->withJson(['error' => 'stage_not_allowed'], 400);
        }
        $name = FileApi::cleanName($body['name'] ?? null);
        if ($name === null) {
            return $response->withJson(['error' => 'invalid_name'], 400);
        }
        $request = $this->getRequest();
        $context = $request->getContext();
        $genreId = filter_var($body['genreId'] ?? null, FILTER_VALIDATE_INT);
        $genre = $genreId === false ? null : DAORegistry::getDAO('GenreDAO')->getById($genreId, (int) $context->getId());
        if (!$genre || !$genre->getEnabled()) {
            return $response->withJson(['error' => 'invalid_genre'], 400);
        }
        $bytes = $this->decodeUpload($body['data'] ?? null, $error);
        if ($bytes === null) {
            return $response->withJson(['error' => $error['error']], $error['status']);
        }

        try {
            $fileId = $this->storeFileBytes($bytes, $submission, FileApi::extension($name));
            $submissionFileId = Repo::submissionFile()->add(Repo::submissionFile()->newDataObject([
                'fileId' => $fileId,
                'submissionId' => $submission->getId(),
                'fileStage' => $fileStage,
                'genreId' => (int) $genre->getId(),
                'name' => array_fill_keys($context->getSupportedFormLocales(), $name),
                'uploaderUserId' => $request->getUser()->getId(),
            ]));
        } catch (\Throwable $e) {
            error_log('XML Editor uploadFile error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            return $response->withJson(['error' => 'upload_failed'], 500);
        }

        $rows = $this->fileRows($submission, [Repo::submissionFile()->get($submissionFileId)]);
        return $response->withJson($rows[0], 201);
    }

    /**
     * POST files/{submissionId}/{submissionFileId}/revision
     * Body: { name: string, data: base64 }
     */
    public function reviseFile($slimRequest, $response, $args)
    {
        $submission = $this->editorialFileSubmission($args, $denied);
        if (!$submission) {
            return $response->withJson(['error' => $denied['error']], $denied['status']);
        }

        $submissionFileId = (int) $args['submissionFileId'];
        $submissionFile = Repo::submissionFile()->get($submissionFileId, $submission->getId());
        $fileStage = $submissionFile ? (int) $submissionFile->getData('fileStage') : 0;
        if (!$submissionFile || FileApi::stageIdFor($fileStage) === null) {
            return $response->withJson(['error' => 'File not found'], 404);
        }
        if (!FileApi::canReviseIn($fileStage)) {
            return $response->withJson(['error' => 'stage_not_allowed'], 400);
        }
        $body = (array) $slimRequest->getParsedBody();
        $name = FileApi::cleanName($body['name'] ?? null);
        if ($name === null) {
            return $response->withJson(['error' => 'invalid_name'], 400);
        }
        $bytes = $this->decodeUpload($body['data'] ?? null, $error);
        if ($bytes === null) {
            return $response->withJson(['error' => $error['error']], $error['status']);
        }

        try {
            $fileId = $this->storeFileBytes($bytes, $submission, FileApi::extension($name));
            $names = array_map(fn () => $name, array_filter((array) $submissionFile->getData('name')));
            // As in saveDocument: a new fileId on the row is what makes OJS
            // keep the previous file as a revision.
            Repo::submissionFile()->edit($submissionFile, [
                'fileId' => $fileId,
                'name' => $names ?: [$submission->getData('locale') => $name],
                'uploaderUserId' => $this->getRequest()->getUser()->getId(),
            ]);
        } catch (\Throwable $e) {
            error_log('XML Editor reviseFile error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            return $response->withJson(['error' => 'revision_failed'], 500);
        }

        $rows = $this->fileRows($submission, [Repo::submissionFile()->get($submissionFileId)]);
        return $response->withJson($rows[0], 200);
    }

    /** Decoded bytes, or null with $error = ['error' => code, 'status' => 400|413]. */
    private function decodeUpload($data, ?array &$error): ?string
    {
        $code = null;
        $bytes = FileApi::decodeData($data, $code);
        $error = $bytes === null ? ['error' => $code, 'status' => $code === 'file_too_large' ? 413 : 400] : null;
        return $bytes;
    }

    /** Writes $bytes into the submission's file directory with the MIME type read from the bytes; returns the new file id. */
    private function storeFileBytes(string $bytes, $submission, string $extension): int
    {
        $submissionDir = Repo::submissionFile()->getSubmissionDir((int) $submission->getData('contextId'), $submission->getId());
        $tmpFile = tempnam(sys_get_temp_dir(), 'xmleditor_');
        try {
            file_put_contents($tmpFile, $bytes);
            $fileId = (int) Services::get('file')->add($tmpFile, $submissionDir . '/' . uniqid() . '.' . $extension);
            // The file service may judge by the stored name, which comes from the client.
            DB::table('files')->where('file_id', '=', $fileId)->update(['mimetype' => FileApi::detectMimetype($bytes, $extension, PKPString::getAmbiguousExtensionsMap())]);
            return $fileId;
        } finally {
            if (is_file($tmpFile)) {
                unlink($tmpFile);
            }
        }
    }

    /**
     * The route's submission when the caller may use the file routes on it:
     * it must be in this journal and readable (canReadSubmission), and the
     * caller a site admin, a journal manager, or holding an editorial stage
     * assignment on it. Review files and reviewer attachments are served
     * here, so an author who is also an assistant in the journal (and thus
     * passes the route's role list) is refused. Else null and $denied.
     */
    private function editorialFileSubmission(array $args, ?array &$denied): ?\APP\submission\Submission
    {
        $denied = ['error' => 'Submission not found', 'status' => 404];
        $submission = Repo::submission()->get((int) ($args['submissionId'] ?? 0));
        $context = $this->getRequest()->getContext();
        if (!$submission || !$context || (int) $submission->getData('contextId') !== (int) $context->getId()) {
            return null;
        }
        $denied = ['error' => 'You are not allowed to access this submission', 'status' => 403];
        if (!$this->canReadSubmission($submission)) {
            return null;
        }
        $user = $this->getRequest()->getUser();
        if ($user->hasRole([Role::ROLE_ID_SITE_ADMIN], Application::CONTEXT_SITE)
            || $user->hasRole([Role::ROLE_ID_MANAGER], (int) $context->getId())) {
            return $submission;
        }
        $stageRoles = $this->stageRolesByUser($submission->getId())[(int) $user->getId()] ?? [];
        return FileApi::hasEditorialRole($stageRoles) ? $submission : null;
    }

    /** @return array<int, int[]> user id => role ids of their stage assignments on the submission */
    private function stageRolesByUser(int $submissionId): array
    {
        $rows = DB::table('stage_assignments as sa')
            ->join('user_groups as ug', 'ug.user_group_id', '=', 'sa.user_group_id')
            ->where('sa.submission_id', '=', $submissionId)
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
    private function fileRows($submission, array $files): array
    {
        if (!$files) {
            return [];
        }
        $contextId = (int) $submission->getData('contextId');
        $fileIds = array_map(fn ($file) => (int) $file->getId(), $files);
        $uploaderIds = array_values(array_unique(array_filter(array_map(fn ($file) => (int) $file->getData('uploaderUserId'), $files))));

        $revisions = DB::table('submission_file_revisions')
            ->whereIn('submission_file_id', $fileIds)
            ->groupBy('submission_file_id')
            ->select(['submission_file_id', DB::raw('COUNT(*) as revision_count')])
            ->pluck('revision_count', 'submission_file_id')
            ->all();

        $reviewers = [];
        $reviewRoundByAssignment = [];
        foreach (DB::table('review_assignments')->where('submission_id', '=', $submission->getId())->select(['review_id', 'reviewer_id', 'review_round_id'])->get() as $row) {
            $reviewers[(int) $row->reviewer_id] = true;
            $reviewRoundByAssignment[(int) $row->review_id] = (int) $row->review_round_id;
        }

        $stageRoles = $this->stageRolesByUser($submission->getId());
        $contextRoles = [];
        if ($uploaderIds) {
            $rows = DB::table('user_user_groups as uug')
                ->join('user_groups as ug', 'ug.user_group_id', '=', 'uug.user_group_id')
                ->whereIn('uug.user_id', $uploaderIds)
                ->where(fn ($q) => $q->where('ug.context_id', '=', $contextId)->orWhere('ug.role_id', '=', Role::ROLE_ID_SITE_ADMIN))
                ->select(['uug.user_id', 'ug.role_id'])
                ->get();
            foreach ($rows as $row) {
                $contextRoles[(int) $row->user_id][] = (int) $row->role_id;
            }
        }

        $genreDao = DAORegistry::getDAO('GenreDAO');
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
            $reviewRoundId = match ($assocType) {
                Application::ASSOC_TYPE_REVIEW_ROUND => $assocId,
                Application::ASSOC_TYPE_REVIEW_ASSIGNMENT => $reviewRoundByAssignment[$assocId] ?? null,
                default => null,
            };
            $uploaderId = (int) $file->getData('uploaderUserId') ?: null;
            $out[] = FileApi::listItem(
                $file->getId(),
                $file->getLocalizedData('name'),
                $file->getData('fileStage'),
                $genreId ?: null,
                $genreId ? $genreNames[$genreId] : null,
                $reviewRoundId,
                $file->getData('mimetype'),
                $file->getData('updatedAt'),
                $revisions[$file->getId()] ?? 1,
                FileApi::uploaderRole(
                    $uploaderId,
                    (int) $file->getData('fileStage'),
                    $stageRoles[$uploaderId] ?? [],
                    isset($reviewers[$uploaderId]),
                    $contextRoles[$uploaderId] ?? []
                )
            );
        }
        return $out;
    }

    private function getWorkflowStageFromFileStage($fileStage)
    {
        $copyeditingStages = [SubmissionFile::SUBMISSION_FILE_COPYEDIT, SubmissionFile::SUBMISSION_FILE_FINAL];
        $productionStages = [SubmissionFile::SUBMISSION_FILE_PRODUCTION_READY, SubmissionFile::SUBMISSION_FILE_PROOF];

        if (in_array($fileStage, $copyeditingStages)) {
            return 4;
        }
        if (in_array($fileStage, $productionStages)) {
            return 5;
        }
        return null;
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

    private function getGenreIdForMimeType($request, $mimeType)
    {
        $journal = $request->getJournal();
        $genreDao = DAORegistry::getDAO('GenreDAO');
        $genres = $genreDao->getByContextId($journal->getId());

        $expectedKeys = ['ARTICLE_TEXT', 'SUBMISSION', 'DOCUMENT'];

        while ($genre = $genres->next()) {
            if (in_array($genre->getKey(), $expectedKeys)) {
                return $genre->getId();
            }
        }

        $genres = $genreDao->getByDependenceAndContextId(false, $journal->getId());
        $genre = $genres->next();
        return $genre ? $genre->getId() : null;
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
        $formLocales = $context->getSupportedFormLocales();
        $submissionDir = Repo::submissionFile()->getSubmissionDir(
            $context->getData('id'),
            $submission->getData('id')
        );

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
            $newDependentFile = Repo::submissionFile()->newDataObject([
                'fileId' => $newFileId,
                'assocId' => $submissionFile->getId(),
                'assocType' => ASSOC_TYPE_SUBMISSION_FILE,
                'fileStage' => SubmissionFile::SUBMISSION_FILE_DEPENDENT,
                'submissionId' => $submission->getId(),
                'genreId' => $genreId,
                'name' => array_fill_keys($formLocales, $imageName),
                'mimetype' => $mimeType,
            ]);

            Repo::submissionFile()->add($newDependentFile);
            unlink($tmpfname);
        }
    }

    private function copyDependentFiles($request, $submission, $sourceFile, $targetFile, $context)
    {
        $dependentFilesIterator = Repo::submissionFile()
            ->getCollector()
            ->filterByAssoc(ASSOC_TYPE_SUBMISSION_FILE, [$sourceFile->getData('id')])
            ->filterBySubmissionIds([$submission->getData('id')])
            ->filterByFileStages([SubmissionFile::SUBMISSION_FILE_DEPENDENT])
            ->getMany();

        $formLocales = $context->getSupportedFormLocales();
        $fileManager = new FileManager();

        foreach ($dependentFilesIterator as $dependentFile) {
            $dependentFileContent = Services::get('file')->fs->read($dependentFile->getData('path'));

            $tmpFile = tempnam(sys_get_temp_dir(), 'xmleditor_dep_');
            file_put_contents($tmpFile, $dependentFileContent);

            $fileName = $dependentFile->getLocalizedData('name');
            $extension = $fileManager->parseFileExtension($fileName);

            $submissionDir = Repo::submissionFile()->getSubmissionDir(
                $context->getData('id'),
                $submission->getData('id')
            );
            $newFileId = Services::get('file')->add(
                $tmpFile,
                $submissionDir . '/' . uniqid() . '.' . $extension
            );

            $newDependentFile = Repo::submissionFile()->newDataObject([
                'fileId' => $newFileId,
                'assocId' => $targetFile->getId(),
                'assocType' => ASSOC_TYPE_SUBMISSION_FILE,
                'fileStage' => SubmissionFile::SUBMISSION_FILE_DEPENDENT,
                'submissionId' => $submission->getId(),
                'genreId' => $dependentFile->getData('genreId'),
                'name' => array_fill_keys($formLocales, $fileName),
                'mimetype' => $dependentFile->getData('mimetype'),
            ]);

            Repo::submissionFile()->add($newDependentFile);
            unlink($tmpFile);
        }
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
        $submission = Repo::submission()->get($submissionId);
        if (!$submission || $submission->getData('contextId') !== $context->getId()) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }

        // Get publication
        $publication = Repo::publication()->get($publicationId);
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
        $affiliations = $body['affiliations'] ?? [];
        $results = [];

        // Get the Author user group for this context using OJS 3.4 pattern
        $authorUserGroup = Repo::userGroup()->getFirstSubmitAsAuthorUserGroup($context->getId());
        if (!$authorUserGroup) {
            // Fallback: try to get any author user group
            $authorUserGroups = Repo::userGroup()
                ->getCollector()
                ->filterByContextIds([$context->getId()])
                ->filterByRoleIds([Role::ROLE_ID_AUTHOR])
                ->getMany();

            $authorUserGroup = $authorUserGroups->first();
        }

        if (!$authorUserGroup) {
            return $response->withStatus(500)->withJson([
                'success' => false,
                'error' => 'Could not find Author user group'
            ]);
        }

        $authorUserGroupId = $authorUserGroup->getId();

        // Get existing authors for this publication
        $existingAuthors = Repo::author()->getCollector()
            ->filterByPublicationIds([$publicationId])
            ->getMany();

        $existingAuthorsByEmail = [];
        $existingAuthorsByName = [];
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
                    $aff['institution'] ?? null,
                    $aff['department'] ?? null,
                    $aff['city'] ?? null,
                    $aff['country'] ?? null
                ]);
                $affiliationMap[$aff['id']] = implode(', ', $parts);
            }
        }

        $locale = $context->getPrimaryLocale();

        foreach ($authors as $index => $authorData) {
            $givenNames = $authorData['givenNames'] ?? '';
            $surname = $authorData['surname'] ?? '';
            $email = $authorData['email'] ?? '';
            $orcid = $authorData['orcid'] ?? null;
            $corresp = $authorData['corresp'] ?? false;
            $authorAffiliations = $authorData['affiliations'] ?? [];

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
                    // Update existing author using the Repo to ensure hooks are called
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

                    Repo::author()->edit($existingAuthor, $updateParams);

                    // Handle primary contact
                    if ($corresp) {
                        Repo::publication()->edit($publication, [
                            'primaryContactId' => $existingAuthor->getId()
                        ]);
                    }

                    $results[] = [
                        'action' => 'updated',
                        'authorName' => $givenNames . ' ' . $surname,
                        'success' => true
                    ];
                } else {
                    // Create new author
                    $author = Repo::author()->newDataObject([
                        'publicationId' => $publicationId,
                        'email' => $email ?: 'author' . ($index + 1) . '@placeholder.local',
                        'seq' => $index + 1,
                        'userGroupId' => $authorUserGroupId,
                        'includeInBrowse' => true,
                    ]);

                    $author->setGivenName($givenNames, $locale);
                    $author->setFamilyName($surname, $locale);
                    $author->setAffiliation($affiliationString, $locale);

                    if ($orcid) {
                        $orcidUrl = strpos($orcid, 'http') === 0 ? $orcid : 'https://orcid.org/' . $orcid;
                        $author->setData('orcid', $orcidUrl);
                    }

                    $authorId = Repo::author()->add($author);

                    // Handle primary contact
                    if ($corresp) {
                        Repo::publication()->edit($publication, [
                            'primaryContactId' => $authorId
                        ]);
                    }

                    $results[] = [
                        'action' => 'created',
                        'authorName' => $givenNames . ' ' . $surname,
                        'success' => true,
                        'authorId' => $authorId
                    ];
                }
            } catch (\Exception $e) {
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
        $submission = Repo::submission()->get($submissionId);
        if (!$submission || $submission->getData('contextId') !== $context->getId()) {
            return $response->withStatus(404)->withJson([
                'success' => false,
                'error' => 'Submission not found'
            ]);
        }

        // Get publication
        $publication = Repo::publication()->get($publicationId);
        if (!$publication || $publication->getData('submissionId') !== $submissionId) {
            return $response->withStatus(404)->withJson([
                'success' => false,
                'error' => 'Publication not found'
            ]);
        }

        // Check if publication is published
        if ($publication->getData('status') === PKPSubmission::STATUS_PUBLISHED) {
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

        // Use the LocaleFilterService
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
            Repo::publication()->edit($publication, $filteredData);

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
        } catch (\Exception $e) {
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

        $collector = Repo::submission()->getCollector()
            ->filterByContextIds([$context->getId()])
            ->filterByStatus([
                PKPSubmission::STATUS_QUEUED,
                PKPSubmission::STATUS_DECLINED,
                PKPSubmission::STATUS_SCHEDULED
            ])
            ->orderBy(\PKP\submission\Collector::ORDERBY_DATE_SUBMITTED, \PKP\submission\Collector::ORDER_DIR_DESC)
            ->limit($count)
            ->offset($offset);

        if ($searchPhrase) {
            $collector->searchPhrase($searchPhrase);
        }

        if ($stageId) {
            $collector->filterByStageIds([$stageId]);
        }

        $submissions = $collector->getMany();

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

        $totalCollector = Repo::submission()->getCollector()
            ->filterByContextIds([$context->getId()])
            ->filterByStatus([
                PKPSubmission::STATUS_QUEUED,
                PKPSubmission::STATUS_DECLINED,
                PKPSubmission::STATUS_SCHEDULED
            ]);

        if ($searchPhrase) {
            $totalCollector->searchPhrase($searchPhrase);
        }

        if ($stageId) {
            $totalCollector->filterByStageIds([$stageId]);
        }

        $total = $totalCollector->getCount();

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
     * @param \PKP\submission\Submission $submission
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
            PKPSubmission::STATUS_QUEUED => 'Queued',
            PKPSubmission::STATUS_PUBLISHED => 'Published',
            PKPSubmission::STATUS_DECLINED => 'Declined',
            PKPSubmission::STATUS_SCHEDULED => 'Scheduled',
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
     * @param \PKP\core\PKPRequest $request
     * @param \PKP\context\Context $context
     * @param \PKP\submission\Submission $submission
     * @return string
     */
    private function getSubmissionWorkflowUrl($request, $context, $submission): string
    {
        return $request->getBaseUrl() . '/' . $context->getPath()
            . '/workflow/access/' . $submission->getId();
    }

    /**
     * GET submissions/workflow-state?ids=1,2,3 — status, stage, latest review
     * round and newest decision of up to 100 submissions in one call.
     *
     * Every id passes canReadSubmission(). An id that does not exist, lies in
     * another journal or is not visible to the caller lands in `notFound`, so
     * the answer never tells those apart.
     *
     * @param \Slim\Http\Request $slimRequest
     * @param \Slim\Http\Response $response
     * @param array $args
     *
     * @return \Slim\Http\Response
     */
    public function getWorkflowState($slimRequest, $response, $args)
    {
        $queryParams = $slimRequest->getQueryParams();
        $parsed = WorkflowState::parseIds($queryParams['ids'] ?? null);
        if (!$parsed['ok']) {
            return $response->withJson(['error' => $parsed['error'], 'errorMessage' => $parsed['errorMessage']], $parsed['status']);
        }

        /** @var \PKP\submission\reviewRound\ReviewRoundDAO $reviewRoundDao */
        $reviewRoundDao = DAORegistry::getDAO('ReviewRoundDAO');
        $rows = [];
        $notFound = [];
        foreach ($parsed['ids'] as $id) {
            $submission = Repo::submission()->get($id);
            if (!$submission || !$this->canReadSubmission($submission)) {
                $notFound[] = $id;
                continue;
            }

            // OJS has one review stage: External Review (3).
            $reviewRounds = [];
            foreach ([3] as $reviewStage) {
                $round = $reviewRoundDao->getLastReviewRoundBySubmissionId($id, $reviewStage);
                if ($round) {
                    $reviewRounds[] = [
                        'stageId' => (int) $round->getStageId(),
                        'round' => (int) $round->getRound(),
                        'status' => self::intOrNull($round->getStatus()),
                    ];
                }
            }

            $decisions = [];
            foreach (Repo::decision()->getCollector()->filterBySubmissionIds([$id])->getMany() as $decision) {
                $decisions[] = [
                    'editDecisionId' => (int) $decision->getId(),
                    'stageId' => $decision->getData('stageId'),
                    'decision' => $decision->getData('decision'),
                    'dateDecided' => $decision->getData('dateDecided'),
                ];
            }

            $rows[] = WorkflowState::row(
                $id,
                self::intOrNull($submission->getData('status')),
                self::intOrNull($submission->getData('stageId')),
                $submission->getData('dateLastActivity') ?: null,
                $reviewRounds,
                WorkflowState::latestDecision($decisions)
            );
        }

        return $response->withJson(['submissions' => $rows, 'notFound' => $notFound], 200);
    }

    /**
     * Per-submission read check the role list cannot make. Mirrors core: the
     * submission must be in this journal; a site admin or anyone who may edit
     * the publication (managers without an assignment) may read it, everyone
     * else needs a stage assignment on it.
     */
    private function canReadSubmission(\APP\submission\Submission $submission): bool
    {
        $request = $this->getRequest();
        $context = $request->getContext();
        if (!$context || (int) $submission->getData('contextId') !== (int) $context->getId()) {
            return false;
        }
        $user = $request->getUser();
        if (!$user) {
            return false;
        }
        if ($user->hasRole([Role::ROLE_ID_SITE_ADMIN], Application::CONTEXT_SITE)
            || Repo::submission()->canEditPublication($submission->getId(), $user->getId())) {
            return true;
        }
        /** @var \PKP\stageAssignment\StageAssignmentDAO $stageAssignmentDao */
        $stageAssignmentDao = DAORegistry::getDAO('StageAssignmentDAO');
        return (bool) $stageAssignmentDao->getBySubmissionAndUserIdAndStageId($submission->getId(), $user->getId())->next();
    }

    private static function intOrNull(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    // ---------------------------------------------------------------------
    // Signed publishing agreement (pubReady signing)
    // ---------------------------------------------------------------------

    /**
     * POST submissions/{submissionId}/contracts
     *
     * Files a signed publishing agreement (PDF) in the submission library as
     * type "contract" and writes one activity-log entry. The audit trail stays
     * in pubReady; OJS keeps the signed PDF only.
     *
     * Idempotent per submission and sha256: a repeat answers 200 with the
     * existing file and writes nothing.
     */
    public function fileContract($slimRequest, $response, $args)
    {
        $request = $this->getRequest();
        $context = $request->getContext();
        if (!$context) {
            return $this->contractError($response, 404, 'context_not_found', 'Journal not found.');
        }

        $submissionId = (int) ($args['submissionId'] ?? 0);
        $submission = $submissionId > 0 ? Repo::submission()->get($submissionId) : null;
        // A submission of another journal is reported as missing, never as forbidden.
        if (!$submission || (int) $submission->getData('contextId') !== (int) $context->getId()) {
            return $this->contractError($response, 404, 'submission_not_found', 'Submission not found.');
        }

        $result = ContractFilingRequest::validate($slimRequest->getParsedBody());
        if (!$result['ok']) {
            return $this->contractError($response, $result['status'], $result['error'], $result['errorMessage']);
        }
        $filing = $result['value'];
        $contextId = (int) $context->getId();

        $libraryFileDao = DAORegistry::getDAO('LibraryFileDAO'); /** @var \PKP\context\LibraryFileDAO $libraryFileDao */
        // Filtered here: with both a type and a context id, core 3.4 binds the
        // two parameters in the wrong order (LibraryFileDAO::getBySubmissionId).
        $existing = $libraryFileDao->getBySubmissionId($submissionId);
        while ($candidate = $existing->next()) {
            if (
                (int) $candidate->getContextId() !== $contextId
                || (int) $candidate->getType() !== LibraryFile::LIBRARY_FILE_TYPE_CONTRACT
            ) {
                continue;
            }
            if (hash_equals((string) $candidate->getData(ContractFilingRequest::SETTING_SHA256), $filing['sha256'])) {
                return $response->withJson([
                    'libraryFileId' => (int) $candidate->getId(),
                    'logged' => false,
                    'alreadyFiled' => true,
                ], 200);
            }
        }

        $fileManager = new LibraryFileManager($contextId);
        $path = $fileManager->getBasePath() . ContractFilingRequest::serverFileName($submissionId, $filing['sha256']);
        $written = false;
        try {
            if (!$fileManager->writeFile($path, $filing['content'])) {
                throw new \RuntimeException('could not write the library file');
            }
            $written = true;

            $primaryLocale = (string) $context->getPrimaryLocale();
            $name = __('plugins.generic.xmlEditor.contract.libraryName', [], $primaryLocale);
            if (!is_string($name) || $name === '' || strncmp($name, '##', 2) === 0) {
                // No translation for the journal's primary locale.
                $name = 'Publishing agreement (signed)';
            }

            $libraryFile = $libraryFileDao->newDataObject();
            $libraryFile->setContextId($contextId);
            $libraryFile->setSubmissionId($submissionId);
            $libraryFile->setServerFileName(basename($path));
            $libraryFile->setOriginalFileName($filing['fileName']);
            $libraryFile->setFileType('application/pdf');
            $libraryFile->setFileSize(strlen($filing['content']));
            $libraryFile->setType(LibraryFile::LIBRARY_FILE_TYPE_CONTRACT);
            $libraryFile->setName($name, $primaryLocale);
            $libraryFile->setDateUploaded(Core::getCurrentDate());
            $libraryFile->setDateModified(Core::getCurrentDate());
            $libraryFile->setPublicAccess(false);
            $libraryFile->setData(ContractFilingRequest::SETTING_SHA256, $filing['sha256']);
            $libraryFile->setData(ContractFilingRequest::SETTING_SIGNED_DATE, $filing['signedDate']);

            // The DAO stores only the setting names it is told about.
            Hook::add('libraryfiledao::getAdditionalFieldNames', function ($hookName, $hookArgs) {
                $fields = &$hookArgs[1];
                $fields[] = ContractFilingRequest::SETTING_SHA256;
                $fields[] = ContractFilingRequest::SETTING_SIGNED_DATE;
                return Hook::CONTINUE;
            });
            $libraryFileDao->insertObject($libraryFile);
            $libraryFileId = (int) $libraryFile->getId();
        } catch (\Throwable $e) {
            error_log('xmlEditor fileContract (submission ' . $submissionId . '): ' . $e->getMessage());
            if ($written && file_exists($path)) {
                @unlink($path);
            }
            return $this->contractError($response, 500, 'filing_failed', 'The signed agreement could not be filed.');
        }

        // The entry is attributed to the API user, so the signer is named in the message.
        $logged = false;
        try {
            $user = $request->getUser();
            Repo::eventLog()->add(Repo::eventLog()->newDataObject([
                'assocType' => Application::ASSOC_TYPE_SUBMISSION,
                'assocId' => $submissionId,
                'eventType' => self::EVENT_TYPE_CONTRACT_FILED,
                'userId' => $user ? (int) $user->getId() : null,
                'message' => $filing['logMessage'],
                'isTranslated' => true,
                'dateLogged' => Core::getCurrentDate(),
            ]));
            $logged = true;
        } catch (\Throwable $e) {
            error_log('xmlEditor fileContract log (submission ' . $submissionId . '): ' . $e->getMessage());
        }

        return $response->withJson([
            'libraryFileId' => $libraryFileId,
            'logged' => $logged,
            'alreadyFiled' => false,
        ], 201);
    }

    private function contractError($response, int $status, string $error, string $errorMessage)
    {
        return $response->withStatus($status)->withJson([
            'error' => $error,
            'errorMessage' => $errorMessage,
        ]);
    }

    // ---------------------------------------------------------------------
    // Read-only system inventory (pubReady plugin dashboard)
    // ---------------------------------------------------------------------

    /** GET system/info — application, core version, plugin API version, host capabilities. */
    public function getSystemInfo($slimRequest, $response, $args)
    {
        $versionDao = DAORegistry::getDAO('VersionDAO'); /** @var \PKP\site\VersionDAO $versionDao */
        $core = $versionDao->getCurrentVersion();
        $self = $versionDao->getCurrentVersion('plugins.generic', 'xmlEditor');

        $tar = Config::getVar('cli', 'tar');
        $pluginDir = Core::getBaseDir() . '/plugins/generic/xmlEditor';

        return $response->withJson([
            'application' => Application::get()->getName(),
            'version' => $core ? $core->getVersionString() : null,
            'pluginApiVersion' => SystemInventory::API_VERSION,
            'fileApi' => FileApi::LEVEL,
            'php' => PHP_VERSION,
            // allow_plugin_install exists only from OJS 3.6; older releases have no switch.
            'installMode' => 'n/a',
            'execAvailable' => SystemInventory::isExecAvailable(),
            'tarAvailable' => !empty($tar) && file_exists($tar),
            // 3.4 has no plugin_gallery_urls setting; report the hard-coded default.
            'galleryUrls' => [PluginGalleryDAO::PLUGIN_GALLERY_XML_URL],
            'xmlEditor' => [
                'version' => $self ? $self->getVersionString() : null,
                'branch' => SystemInventory::readGitBranch($pluginDir),
            ],
        ], 200);
    }

    /** GET system/plugins — every current `versions` row for a plugin, with per-context enabled flags. */
    public function listInstalledPlugins($slimRequest, $response, $args)
    {
        $versionDao = DAORegistry::getDAO('VersionDAO'); /** @var \PKP\site\VersionDAO $versionDao */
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
        $galleryDao = DAORegistry::getDAO('PluginGalleryDAO'); /** @var PluginGalleryDAO $galleryDao */

        try {
            $galleryPlugins = $galleryDao->getNewestCompatible(Application::get());
        } catch (\Throwable $e) {
            // 3.4 has no timeout or cache: an unreachable gallery throws. Report it, do not 500.
            return $response->withJson(['reachable' => false, 'error' => $e->getMessage(), 'plugins' => []], 200);
        }

        $out = [];
        foreach ($galleryPlugins as $gp) {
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

if (!PKP_STRICT_MODE) {
    class_alias('\APP\plugins\generic\xmlEditor\api\v1\xmlEditor\XmlEditorAPIHandler', '\XmlEditorAPIHandler');
}
