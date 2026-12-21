<?php

namespace APP\plugins\generic\xmlEditor\api\v1\xmlEditor;

use APP\core\Application;
use APP\facades\Repo;
use APP\file\IssueFileManager;
use APP\file\LibraryFileManager;
use APP\issue\Issue;
use APP\issue\IssueFile;
use APP\plugins\generic\xmlEditor\CommentMailer;
use APP\plugins\generic\xmlEditor\CommentMailRules;
use APP\plugins\generic\xmlEditor\ContractFilingRequest;
use APP\plugins\generic\xmlEditor\DAR;
use APP\plugins\generic\xmlEditor\FileApi;
use APP\plugins\generic\xmlEditor\JournalMetadataService;
use APP\plugins\generic\xmlEditor\SectionList;
use APP\plugins\generic\xmlEditor\SystemInventory;
use APP\plugins\generic\xmlEditor\WorkflowState;
use APP\publication\Publication;
use APP\submission\Submission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PKP\config\Config;
use PKP\context\LibraryFile;
use PKP\core\Core;
use PKP\core\PKPBaseController;
use PKP\core\PKPString;
use PKP\db\DAORegistry;
use PKP\file\FileManager;
use PKP\log\event\PKPSubmissionEventLogEntry;
use PKP\plugins\PluginGalleryDAO;
use PKP\plugins\PluginRegistry;
use PKP\security\Role;
use PKP\site\VersionDAO;
use PKP\stageAssignment\StageAssignment;
use PKP\submissionFile\SubmissionFile;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class XmlEditorController extends PKPBaseController
{
    /** Raster types accepted as dependent images, by sniffed MIME type. */
    private const ALLOWED_IMAGE_TYPES = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'image/tiff' => 'tif',
    ];

    // Issue files are served publicly by OJS; the editor only builds these.
    private const ISSUE_GALLEY_TYPES = [
        'application/pdf' => 'pdf',
        'text/xml' => 'xml',
        'application/xml' => 'xml',
        'text/html' => 'html',
    ];

    /** Display name of a filed, signed publishing agreement in the submission library. */
    private const CONTRACT_LIBRARY_NAME = 'Publishing agreement (signed)';

    /** library_file_settings row that keeps the SHA-256 of a filed agreement. */
    private const CONTRACT_SHA256_SETTING = 'xmlEditorContractSha256';

    public function getHandlerPath(): string
    {
        return 'xmlEditor';
    }

    public function getRouteGroupMiddleware(): array
    {
        return [
            'has.user',
            self::roleAuthorizer([
                // Site admin is admitted so the read-only system/* routes below
                // work with a site-administrator key; those routes re-narrow.
                Role::ROLE_ID_SITE_ADMIN,
                Role::ROLE_ID_MANAGER,
                Role::ROLE_ID_SUB_EDITOR,
                Role::ROLE_ID_ASSISTANT,
                Role::ROLE_ID_AUTHOR,
            ]),
        ];
    }

    public function getGroupRoutes(): void
    {
        Route::get('journals', $this->listJournals(...))->name('xmlEditor.journals');
        Route::get('journals/{journalId}', $this->getJournalById(...))->name('xmlEditor.journal');
        Route::get('journal-metadata', $this->getJournalMetadata(...))->name('xmlEditor.journalMetadata');
        Route::get('sections', $this->listSections(...))->name('xmlEditor.sections');
        Route::get('sync-status', $this->getSyncStatus(...))->name('xmlEditor.syncStatus');
        Route::get('stored-metadata', $this->getStoredMetadata(...))->name('xmlEditor.storedMetadata');
        Route::get('document/{submissionFileId}', $this->getDocument(...))->name('xmlEditor.document');
        Route::get('media/{submissionFileId}/{fileId}', $this->getMedia(...))->name('xmlEditor.media');
        Route::get('workflow-files/{submissionId}', $this->listWorkflowFiles(...))->name('xmlEditor.workflowFiles');
        Route::get('workflow-files/{submissionId}/{submissionFileId}/download', $this->downloadWorkflowFile(...))->name('xmlEditor.downloadWorkflowFile');

        Route::put('document/{submissionFileId}', $this->saveDocument(...))->name('xmlEditor.saveDocument');

        Route::post('sync-metadata', $this->syncMetadata(...))->name('xmlEditor.syncMetadata');
        Route::post('journals/{journalId}/sync', $this->syncJournalById(...))->name('xmlEditor.syncJournal');
        Route::post('media/{submissionFileId}', $this->uploadMedia(...))->name('xmlEditor.uploadMedia');

        Route::delete('media/{submissionFileId}/{fileId}', $this->deleteMedia(...))->name('xmlEditor.deleteMedia');

        // Galley writes publish files on the article; authors are admitted by
        // the controller-wide authorizer, so narrow to editorial roles here.
        Route::middleware([
            self::roleAuthorizer([
                Role::ROLE_ID_SITE_ADMIN,
                Role::ROLE_ID_MANAGER,
                Role::ROLE_ID_SUB_EDITOR,
                Role::ROLE_ID_ASSISTANT,
            ]),
        ])->group(function () {
            Route::post('galley/{submissionId}', $this->createGalley(...))->name('xmlEditor.createGalley');
            Route::post('production-file/{submissionId}', $this->createProductionFile(...))->name('xmlEditor.createProductionFile');
            Route::post('galleys/{submissionId}', $this->createMultipleGalleys(...))->name('xmlEditor.createGalleys');
            Route::post('htmlGalley/{submissionId}', $this->createHtmlGalley(...))->name('xmlEditor.createHtmlGalley');
            Route::post('dependentFile/{submissionId}', $this->uploadDependentFile(...))->name('xmlEditor.uploadDependentFile');
            Route::put('galleyFile/{submissionId}/{submissionFileId}', $this->updateGalleyFile(...))->name('xmlEditor.updateGalleyFile');
            Route::post('contributors/{submissionId}/{publicationId}', $this->updateContributors(...))->name('xmlEditor.updateContributors');
            Route::post('submissions/{submissionId}/contracts', $this->fileContract(...))->name('xmlEditor.fileContract');
            Route::post('submissions/{submissionId}/comment-notice', $this->sendCommentNotice(...))->name('xmlEditor.sendCommentNotice');
        });

        // Workflow state for the pubReady Editorial Office: editorial roles
        // only; each id is still checked by denySubmissionAccess.
        Route::middleware([
            self::roleAuthorizer([
                Role::ROLE_ID_SITE_ADMIN,
                Role::ROLE_ID_MANAGER,
                Role::ROLE_ID_SUB_EDITOR,
                Role::ROLE_ID_ASSISTANT,
            ]),
        ])->group(function () {
            Route::get('submissions/workflow-state', $this->getWorkflowState(...))->name('xmlEditor.workflowState');
        });

        // Editorial roles only; each submission is still checked by
        // denyEditorialFileAccess (the role middleware cannot see assignments).
        Route::middleware([
            self::roleAuthorizer([
                Role::ROLE_ID_SITE_ADMIN,
                Role::ROLE_ID_MANAGER,
                Role::ROLE_ID_SUB_EDITOR,
                Role::ROLE_ID_ASSISTANT,
            ]),
        ])->group(function () {
            // File API level 4
            Route::get('genres', $this->listGenres(...))->name('xmlEditor.genres');
            Route::get('files/{submissionId}', $this->listFiles(...))->name('xmlEditor.files');
            Route::get('files/{submissionId}/{submissionFileId}/download', $this->downloadFile(...))->name('xmlEditor.downloadFile');
            Route::post('files/{submissionId}', $this->uploadFile(...))->name('xmlEditor.uploadFile');
            Route::post('files/{submissionId}/{submissionFileId}/revision', $this->reviseFile(...))->name('xmlEditor.reviseFile');
        });

        // Issue galleys and issue metadata: the roles IssueGalleyGridHandler
        // admits, no wider.
        Route::middleware([
            self::roleAuthorizer([
                Role::ROLE_ID_SITE_ADMIN,
                Role::ROLE_ID_MANAGER,
            ]),
        ])->group(function () {
            Route::get('issues/{issueId}/galleys', $this->listIssueGalleys(...))->name('xmlEditor.listIssueGalleys');
            Route::post('issues/{issueId}/galleys', $this->createIssueGalley(...))->name('xmlEditor.createIssueGalley');
            Route::get('issues/{issueId}/galleys/{galleyId}', $this->getIssueGalley(...))->name('xmlEditor.getIssueGalley');
            Route::delete('issues/{issueId}/galleys/{galleyId}', $this->deleteIssueGalley(...))->name('xmlEditor.deleteIssueGalley');
            Route::put('issues/{issueId}', $this->updateIssueMetadata(...))->name('xmlEditor.updateIssueMetadata');
        });

        // Read-only system inventory for the pubReady plugin dashboard.
        // Re-narrowed: the controller-wide authorizer admits authors/assistants.
        Route::middleware([
            self::roleAuthorizer([
                Role::ROLE_ID_MANAGER,
                Role::ROLE_ID_SITE_ADMIN,
            ]),
        ])->group(function () {
            Route::get('system/info', $this->getSystemInfo(...))->name('xmlEditor.systemInfo');
            Route::get('system/plugins', $this->listInstalledPlugins(...))->name('xmlEditor.systemPlugins');
            Route::get('system/plugins/gallery', $this->listGalleryVerdicts(...))->name('xmlEditor.systemGallery');
        });
    }

    public function getJournalMetadata(Request $illuminateRequest): JsonResponse
    {
        $request = $this->getRequest();
        $context = $request->getContext();

        if (!$context) {
            return response()->json(['error' => 'Context not found'], 404);
        }

        $journalDao = DAORegistry::getDAO('JournalDAO');
        $journal = $journalDao->getById($context->getId());

        if (!$journal) {
            return response()->json(['error' => 'Journal not found'], 404);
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

        return response()->json($metadata);
    }

    /**
     * GET sections — id, titles, abbreviations, inactive flag and order of
     * every section of the request journal. The journal is the routed context
     * only; the caller cannot name another one.
     */
    public function listSections(Request $illuminateRequest): JsonResponse
    {
        $request = $this->getRequest();
        $context = $request->getContext();

        if (!$context) {
            return response()->json(['error' => 'Context not found'], 404);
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

        return response()->json(['sections' => SectionList::ordered($rows)], 200);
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

    public function listJournals(Request $illuminateRequest): JsonResponse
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

        return response()->json([
            'success' => true,
            'journals' => $result,
            'count' => count($result),
        ]);
    }

    public function getJournalById(Request $illuminateRequest): JsonResponse
    {
        $journalId = (int) $illuminateRequest->route('journalId');
        $journalDao = DAORegistry::getDAO('JournalDAO');
        $journal = $journalDao->getById($journalId);

        if (!$journal) {
            return response()->json(['error' => 'Journal not found'], 404);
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

        return response()->json($metadata);
    }

    public function syncJournalById(Request $illuminateRequest): JsonResponse
    {
        $journalId = (int) $illuminateRequest->route('journalId');
        $journalDao = DAORegistry::getDAO('JournalDAO');
        $journal = $journalDao->getById($journalId);

        if (!$journal) {
            return response()->json(['error' => 'Journal not found'], 404);
        }

        $plugin = PluginRegistry::getPlugin('generic', 'xmleditorplugin');
        if (!$plugin) {
            return response()->json(['error' => 'Plugin not found'], 500);
        }

        $metadataService = new JournalMetadataService($plugin);
        $result = $metadataService->syncMetadata($journalId);

        if ($result['success']) {
            return response()->json($result);
        } else {
            return response()->json($result, 500);
        }
    }

    public function syncMetadata(Request $illuminateRequest): JsonResponse
    {
        $request = $this->getRequest();
        $context = $request->getContext();

        if (!$context) {
            return response()->json(['error' => 'Context not found'], 404);
        }

        $plugin = PluginRegistry::getPlugin('generic', 'xmleditorplugin');
        if (!$plugin) {
            return response()->json(['error' => 'Plugin not found'], 500);
        }

        $metadataService = new JournalMetadataService($plugin);
        $result = $metadataService->syncMetadata($context->getId());

        if ($result['success']) {
            return response()->json($result);
        } else {
            return response()->json($result, 500);
        }
    }

    public function getSyncStatus(Request $illuminateRequest): JsonResponse
    {
        $request = $this->getRequest();
        $context = $request->getContext();

        if (!$context) {
            return response()->json(['error' => 'Context not found'], 404);
        }

        $plugin = PluginRegistry::getPlugin('generic', 'xmleditorplugin');
        if (!$plugin) {
            return response()->json(['error' => 'Plugin not found'], 500);
        }

        $metadataService = new JournalMetadataService($plugin);
        $status = $metadataService->getSyncStatus($context->getId());

        return response()->json($status);
    }

    public function getStoredMetadata(Request $illuminateRequest): JsonResponse
    {
        $request = $this->getRequest();
        $context = $request->getContext();

        if (!$context) {
            return response()->json(['error' => 'Context not found'], 404);
        }

        $plugin = PluginRegistry::getPlugin('generic', 'xmleditorplugin');
        if (!$plugin) {
            return response()->json(['error' => 'Plugin not found'], 500);
        }

        $metadataService = new JournalMetadataService($plugin);
        $metadata = $metadataService->getStoredMetadata($context->getId());

        if ($metadata === null) {
            return response()->json([
                'synced' => false,
                'message' => 'Metadata not yet synced. Call POST /sync-metadata first.',
            ]);
        }

        return response()->json([
            'synced' => true,
            'metadata' => $metadata,
        ]);
    }

    public function getDocument(Request $illuminateRequest): JsonResponse
    {
        $submissionFileId = (int) $illuminateRequest->route('submissionFileId');
        $submissionFile = Repo::submissionFile()->get($submissionFileId);

        if (!$submissionFile) {
            return response()->json(['error' => 'File not found'], 404);
        }

        $submission = Repo::submission()->get($submissionFile->getData('submissionId'));
        if (!$submission) {
            return response()->json(['error' => 'Submission not found'], 404);
        }

        if ($denied = $this->denySubmissionAccess($submission, write: false)) {
            return $denied;
        }

        if (!in_array($submissionFile->getData('mimetype'), ['text/xml', 'application/xml'])) {
            return response()->json(['error' => 'Not an XML file'], 415);
        }

        $manuscript = app()->get('file')->fs->read($submissionFile->getData('path'));

        $dependentFiles = Repo::submissionFile()
            ->getCollector()
            ->filterByAssoc(ASSOC_TYPE_SUBMISSION_FILE, [$submissionFileId])
            ->filterBySubmissionIds([$submission->getId()])
            ->filterByFileStages([SubmissionFile::SUBMISSION_FILE_DEPENDENT])
            ->getMany();

        $request = $this->getRequest();
        $mediaUrls = [];
        foreach ($dependentFiles as $dependentFile) {
            $mediaUrls[$dependentFile->getLocalizedData('name')] = $request->getDispatcher()->url(
                $request,
                Application::ROUTE_API,
                $request->getContext()->getPath(),
                "xmlEditor/media/{$submissionFileId}/{$dependentFile->getData('fileId')}"
            );
        }

        try {
            return response()->json(DAR::build($manuscript, $mediaUrls));
        } catch (\InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function saveDocument(Request $illuminateRequest): JsonResponse
    {
        $submissionFileId = (int) $illuminateRequest->route('submissionFileId');
        $submissionFile = Repo::submissionFile()->get($submissionFileId);

        if (!$submissionFile) {
            return response()->json(['error' => 'File not found'], 404);
        }

        $request = $this->getRequest();
        $context = $request->getContext();
        $submission = Repo::submission()->get($submissionFile->getData('submissionId'));

        if (!$submission) {
            return response()->json(['error' => 'Submission not found'], 404);
        }

        if ($denied = $this->denySubmissionAccess($submission, write: true)) {
            return $denied;
        }

        $body = $illuminateRequest->all();
        if (empty($body)) {
            return response()->json(['error' => 'No content'], 400);
        }

        $modifiedData = null;
        $images = [];

        if (isset($body['jatsXml'])) {
            $modifiedData = $body['jatsXml'];
            $images = $body['images'] ?? [];
        } else {
            $resources = $body['archive']['resources'] ?? $body['resources'] ?? [];

            if (empty($resources) || !isset($resources[DAR::MANUSCRIPT_FILE])) {
                return response()->json(['error' => 'No content'], 400);
            }

            $manuscriptData = $resources[DAR::MANUSCRIPT_FILE];
            if (!is_array($manuscriptData) || !isset($manuscriptData['data'])) {
                return response()->json(['error' => 'No content'], 400);
            }

            $modifiedData = $manuscriptData['data'];
        }

        if (empty($modifiedData)) {
            return response()->json(['error' => 'No content'], 400);
        }

        $tmpfname = tempnam(sys_get_temp_dir(), 'xmleditor');
        file_put_contents($tmpfname, $modifiedData);

        $fileManager = new FileManager();
        $extension = $fileManager->parseFileExtension($submissionFile->getData('path'));
        $submissionDir = Repo::submissionFile()->getSubmissionDir(
            $context->getData('id'),
            $submission->getData('id')
        );
        $fileId = app()->get('file')->add(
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

                $mimeType = $image['mimeType'] ?? mime_content_type($tmpImageFile);
                $imgExtension = $fileManager->parseFileExtension($image['filename']);

                $imageFileId = app()->get('file')->add(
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

        return response()->json([
            'success' => true,
            'fileId' => $fileId,
            'dependentFiles' => $dependentFiles,
        ]);
    }

    public function getMedia(Request $illuminateRequest): SymfonyResponse
    {
        $submissionFileId = (int) $illuminateRequest->route('submissionFileId');
        $fileId = (int) $illuminateRequest->route('fileId');

        $submissionFile = Repo::submissionFile()->get($submissionFileId);

        if (!$submissionFile) {
            return response()->json(['error' => 'File not found'], 404);
        }

        $submission = Repo::submission()->get((int) $submissionFile->getData('submissionId'));
        if (!$submission) {
            return response()->json(['error' => 'Submission not found'], 404);
        }
        if ($denied = $this->denySubmissionAccess($submission, write: false)) {
            return $denied;
        }

        if (!in_array($submissionFile->getData('mimetype'), ['text/xml', 'application/xml'])) {
            return response()->json(['error' => 'Invalid request'], 400);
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
            return response()->json(['error' => 'Media not found'], 404);
        }

        $mediaFileContent = app()->get('file')->fs->read($mediaFile->getData('path'));

        return response($mediaFileContent)
            ->header('Content-Type', $mediaFile->getData('mimetype'))
            ->header('Content-Length', strlen($mediaFileContent));
    }

    public function uploadMedia(Request $illuminateRequest): JsonResponse
    {
        $submissionFileId = (int) $illuminateRequest->route('submissionFileId');
        $submissionFile = Repo::submissionFile()->get($submissionFileId);

        if (!$submissionFile) {
            return response()->json(['error' => 'File not found'], 404);
        }

        $request = $this->getRequest();
        $context = $request->getContext();
        $submission = Repo::submission()->get($submissionFile->getData('submissionId'));

        if (!$submission) {
            return response()->json(['error' => 'Submission not found'], 404);
        }

        if ($denied = $this->denySubmissionAccess($submission, write: true)) {
            return $denied;
        }

        $body = $illuminateRequest->all();
        $media = $body['media'] ?? $body;

        if (empty($media) || !isset($media['data']) || !isset($media['fileName'])) {
            return response()->json(['error' => 'No content'], 400);
        }

        $fileManager = new FileManager();
        $extension = $fileManager->parseFileExtension($media['fileName']);

        $genreId = $this->getImageGenreId($request, $extension);
        if (!$genreId) {
            return response()->json(['error' => 'Invalid request'], 400);
        }

        $mediaBlob = base64_decode(preg_replace('#^data:\w+/\w+;base64,#i', '', $media['data']));
        $tempMediaFile = tempnam(sys_get_temp_dir(), 'xmleditor');
        file_put_contents($tempMediaFile, $mediaBlob);

        $formLocales = $context->getSupportedFormLocales();
        $submissionDir = Repo::submissionFile()->getSubmissionDir(
            $context->getData('id'),
            $submission->getData('id')
        );
        $fileId = app()->get('file')->add(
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

        return response()->json([
            'success' => true,
            'submissionFileId' => $newSubmissionFileId,
            'fileId' => $fileId,
        ], 201);
    }

    public function deleteMedia(Request $illuminateRequest): JsonResponse
    {
        $submissionFileId = (int) $illuminateRequest->route('submissionFileId');
        $fileId = (int) $illuminateRequest->route('fileId');

        $submissionFile = Repo::submissionFile()->get($submissionFileId);

        if (!$submissionFile) {
            return response()->json(['error' => 'File not found'], 404);
        }

        $submission = Repo::submission()->get((int) $submissionFile->getData('submissionId'));
        if (!$submission) {
            return response()->json(['error' => 'Submission not found'], 404);
        }
        if ($denied = $this->denySubmissionAccess($submission, write: true)) {
            return $denied;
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
                return response()->json(['success' => true]);
            }
        }

        return response()->json(['error' => 'Media not found'], 404);
    }

    public function createGalley(Request $illuminateRequest): JsonResponse
    {
        $submissionId = (int) $illuminateRequest->route('submissionId');
        $submission = Repo::submission()->get($submissionId);

        if (!$submission) {
            return response()->json(['error' => 'Submission not found'], 404);
        }

        if ($denied = $this->denySubmissionAccess($submission, write: true)) {
            return $denied;
        }

        $request = $this->getRequest();
        $context = $request->getContext();
        $body = $illuminateRequest->all();

        if (empty($body['jatsXml'])) {
            return response()->json(['error' => 'No content'], 400);
        }

        $jatsXml = $body['jatsXml'];
        $images = $body['images'] ?? [];
        $label = $body['label'] ?? 'XML';
        $locale = $body['locale'] ?? $submission->getData('locale');
        $publicationId = $body['publicationId'] ?? null;

        if ($publicationId) {
            $publication = Repo::publication()->get($publicationId);
            if (!$publication || $publication->getData('submissionId') != $submissionId) {
                return response()->json(['error' => 'Invalid publication'], 400);
            }
        } else {
            $publication = $submission->getCurrentPublication();
        }

        if (!$publication) {
            return response()->json(['error' => 'Publication not found'], 404);
        }

        if ($publication->getData('status') == STATUS_PUBLISHED) {
            return response()->json(['error' => 'Cannot modify published publication'], 400);
        }

        try {
            $formLocales = $context->getSupportedFormLocales();
            $submissionDir = Repo::submissionFile()->getSubmissionDir(
                $context->getData('id'),
                $submissionId
            );

            $tmpXmlFile = tempnam(sys_get_temp_dir(), 'jats_galley_');
            file_put_contents($tmpXmlFile, $jatsXml);

            $xmlFileId = app()->get('file')->add(
                $tmpXmlFile,
                $submissionDir . '/' . uniqid() . '.xml'
            );
            unlink($tmpXmlFile);

            $xmlGenreId = $this->getXmlGenreId($request);
            $xmlFileName = 'article_' . $submissionId . '.xml';

            $xmlSubmissionFile = Repo::submissionFile()->newDataObject([
                'fileId' => $xmlFileId,
                'submissionId' => $submissionId,
                'fileStage' => SubmissionFile::SUBMISSION_FILE_PRODUCTION_READY,
                'genreId' => $xmlGenreId,
                'name' => array_fill_keys($formLocales, $xmlFileName),
                'mimetype' => 'text/xml',
                'uploaderUserId' => $request->getUser()->getId(),
            ]);

            // OJS 3.5: Repo::submissionFile()->add() returns the new id (int), not the entity.
            $xmlSubmissionFileId = Repo::submissionFile()->add($xmlSubmissionFile);
            $xmlSubmissionFile = Repo::submissionFile()->get($xmlSubmissionFileId);

            $dependentFiles = [];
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

                $tmpImageFile = tempnam(sys_get_temp_dir(), 'jats_img_');
                file_put_contents($tmpImageFile, $imageBinary);

                $mimeType = $image['mimeType'] ?? mime_content_type($tmpImageFile);
                $extension = $fileManager->parseFileExtension($image['filename']);

                $imageFileId = app()->get('file')->add(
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
                    'submissionId' => $submissionId,
                    'fileStage' => SubmissionFile::SUBMISSION_FILE_DEPENDENT,
                    'assocType' => ASSOC_TYPE_SUBMISSION_FILE,
                    'assocId' => $xmlSubmissionFile->getId(),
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

            $galley = Repo::galley()->newDataObject([
                'publicationId' => $publication->getId(),
                'submissionFileId' => $xmlSubmissionFile->getId(),
                'label' => $label,
                'locale' => $locale,
            ]);

            $existingGalleys = Repo::galley()->getCollector()
                ->filterByPublicationIds([$publication->getId()])
                ->getMany();
            $seq = 0;
            foreach ($existingGalleys as $existingGalley) {
                $seq = max($seq, $existingGalley->getSequence());
            }
            $galley->setSequence($seq + 1);

            $galleyId = Repo::galley()->add($galley);

            return response()->json([
                'success' => true,
                'galleyId' => $galleyId,
                'submissionFileId' => $xmlSubmissionFile->getId(),
                'dependentFiles' => $dependentFiles,
            ], 201);
        } catch (\Throwable $e) {
            error_log('XML Editor createGalley error: ' . $e->getMessage()
                . ' in ' . $e->getFile() . ':' . $e->getLine()
                . "\n" . $e->getTraceAsString());
            return response()->json([
                'success' => false,
                'error' => 'createGalley failed: ' . $e->getMessage(),
                'detail' => $e->getFile() . ':' . $e->getLine(),
            ], 500);
        }
    }

    /**
     * Create a production-ready submission file (fileStage=11) with optional
     * dependent images. Does NOT create a publication_galleys row. Use this
     * from the editor's "Save" flow; reserve createGalley for publish-time.
     *
     * POST /api/v1/xmlEditor/production-file/{submissionId}
     * Body: { jatsXml: string, images?: [{filename, data, mimeType}] }
     */
    public function createProductionFile(Request $illuminateRequest): JsonResponse
    {
        $submissionId = (int) $illuminateRequest->route('submissionId');
        $submission = Repo::submission()->get($submissionId);

        if (!$submission) {
            return response()->json(['error' => 'Submission not found'], 404);
        }

        if ($denied = $this->denySubmissionAccess($submission, write: true)) {
            return $denied;
        }

        $request = $this->getRequest();
        $context = $request->getContext();
        $body = $illuminateRequest->all();

        if (empty($body['jatsXml'])) {
            return response()->json(['error' => 'No content'], 400);
        }

        $jatsXml = $body['jatsXml'];
        $images = $body['images'] ?? [];

        try {
            $formLocales = $context->getSupportedFormLocales();
            $submissionDir = Repo::submissionFile()->getSubmissionDir(
                $context->getData('id'),
                $submissionId
            );

            $tmpXmlFile = tempnam(sys_get_temp_dir(), 'prodfile_');
            file_put_contents($tmpXmlFile, $jatsXml);

            $xmlFileId = app()->get('file')->add(
                $tmpXmlFile,
                $submissionDir . '/' . uniqid() . '.xml'
            );
            unlink($tmpXmlFile);

            $xmlGenreId = $this->getXmlGenreId($request);
            $xmlFileName = 'article_' . $submissionId . '.xml';

            $xmlSubmissionFile = Repo::submissionFile()->newDataObject([
                'fileId' => $xmlFileId,
                'submissionId' => $submissionId,
                'fileStage' => SubmissionFile::SUBMISSION_FILE_PRODUCTION_READY,
                'genreId' => $xmlGenreId,
                'name' => array_fill_keys($formLocales, $xmlFileName),
                'mimetype' => 'text/xml',
                'uploaderUserId' => $request->getUser()->getId(),
            ]);

            $xmlSubmissionFileId = Repo::submissionFile()->add($xmlSubmissionFile);

            $dependentFiles = [];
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

                $tmpImageFile = tempnam(sys_get_temp_dir(), 'prodfile_img_');
                file_put_contents($tmpImageFile, $imageBinary);

                $mimeType = $image['mimeType'] ?? mime_content_type($tmpImageFile);
                $extension = $fileManager->parseFileExtension($image['filename']);

                $imageFileId = app()->get('file')->add(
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
                    'submissionId' => $submissionId,
                    'fileStage' => SubmissionFile::SUBMISSION_FILE_DEPENDENT,
                    'assocType' => ASSOC_TYPE_SUBMISSION_FILE,
                    'assocId' => $xmlSubmissionFileId,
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

            return response()->json([
                'success' => true,
                'submissionFileId' => $xmlSubmissionFileId,
                'dependentFiles' => $dependentFiles,
            ], 201);
        } catch (\Throwable $e) {
            error_log('XML Editor createProductionFile error: ' . $e->getMessage()
                . ' in ' . $e->getFile() . ':' . $e->getLine()
                . "\n" . $e->getTraceAsString());
            return response()->json([
                'success' => false,
                'error' => 'createProductionFile failed: ' . $e->getMessage(),
                'detail' => $e->getFile() . ':' . $e->getLine(),
            ], 500);
        }
    }

    /**
     * Create one galley per requested format (xml, html, pdf) on a draft
     * publication, each backed by a new submission file; XML/HTML galleys get
     * the images as dependent files.
     *
     * POST /api/v1/xmlEditor/galleys/{submissionId}
     * Body: { jatsXml, formats?: [{format, label}], images?, htmlContent?,
     *         pdfContent? (base64), locale?, publicationId?, createProductionFiles? }
     */
    public function createMultipleGalleys(Request $illuminateRequest): JsonResponse
    {
        $submission = $this->findSubmissionInContext($illuminateRequest);
        if (!$submission) {
            return response()->json(['error' => 'Submission not found'], 404);
        }

        $body = $illuminateRequest->all();
        if (empty($body['jatsXml'])) {
            return response()->json(['error' => 'No content'], 400);
        }

        $publication = $this->resolveDraftPublication($submission, $body['publicationId'] ?? null);
        if ($publication instanceof JsonResponse) {
            return $publication;
        }

        $request = $this->getRequest();
        $images = $body['images'] ?? [];
        $locale = $body['locale'] ?? $submission->getData('locale');
        $formats = $body['formats'] ?? [['format' => 'xml', 'label' => 'XML']];
        $fileStage = ($body['createProductionFiles'] ?? true)
            ? SubmissionFile::SUBMISSION_FILE_PRODUCTION_READY
            : SubmissionFile::SUBMISSION_FILE_PROOF;
        $seq = $this->lastGalleySequence($publication);

        $results = [];
        foreach ($formats as $formatConfig) {
            $format = $formatConfig['format'] ?? 'xml';
            $label = $formatConfig['label'] ?? strtoupper($format);

            try {
                if ($format === 'xml') {
                    $result = $this->createProductionGalley(
                        $request,
                        $submission,
                        $publication,
                        $body['jatsXml'],
                        'text/xml',
                        'xml',
                        $fileStage,
                        $label,
                        $locale,
                        ++$seq,
                        $images
                    );
                } elseif ($format === 'html') {
                    $result = $this->createProductionGalley(
                        $request,
                        $submission,
                        $publication,
                        $body['htmlContent'] ?? $body['jatsXml'],
                        'text/html',
                        'html',
                        $fileStage,
                        $label,
                        $locale,
                        ++$seq,
                        $images
                    );
                } elseif ($format === 'pdf') {
                    $pdf = base64_decode(preg_replace('#^data:[^;]+;base64,#i', '', (string) ($body['pdfContent'] ?? '')), true);
                    $result = ($pdf === false || !str_starts_with($pdf, '%PDF-'))
                        ? ['success' => false, 'error' => 'PDF content missing or not a PDF']
                        : $this->createProductionGalley(
                            $request,
                            $submission,
                            $publication,
                            $pdf,
                            'application/pdf',
                            'pdf',
                            $fileStage,
                            $label,
                            $locale,
                            ++$seq,
                            []
                        );
                } else {
                    $result = ['success' => false, 'error' => 'Unsupported format'];
                }
            } catch (\Throwable $e) {
                error_log('XML Editor createMultipleGalleys error for ' . $format . ': ' . $e->getMessage()
                    . ' in ' . $e->getFile() . ':' . $e->getLine());
                $result = ['success' => false, 'error' => $e->getMessage()];
            }

            $results[] = ['format' => $format, 'label' => $label] + $result;
        }

        $anySuccess = in_array(true, array_column($results, 'success'), true);

        return response()->json([
            'success' => $anySuccess,
            'results' => $results,
        ], $anySuccess ? 201 : 500);
    }

    /**
     * POST /api/v1/xmlEditor/htmlGalley/{submissionId}
     * Body: { htmlContent, images?, label?, locale?, publicationId? }
     */
    public function createHtmlGalley(Request $illuminateRequest): JsonResponse
    {
        $submission = $this->findSubmissionInContext($illuminateRequest);
        if (!$submission) {
            return response()->json(['error' => 'Submission not found'], 404);
        }

        $body = $illuminateRequest->all();
        if (empty($body['htmlContent'])) {
            return response()->json(['error' => 'No content'], 400);
        }

        $publication = $this->resolveDraftPublication($submission, $body['publicationId'] ?? null);
        if ($publication instanceof JsonResponse) {
            return $publication;
        }

        try {
            $result = $this->createProductionGalley(
                $this->getRequest(),
                $submission,
                $publication,
                $body['htmlContent'],
                'text/html',
                'html',
                SubmissionFile::SUBMISSION_FILE_PRODUCTION_READY,
                $body['label'] ?? 'HTML',
                $body['locale'] ?? $submission->getData('locale'),
                $this->lastGalleySequence($publication) + 1,
                $body['images'] ?? []
            );
        } catch (\Throwable $e) {
            error_log('XML Editor createHtmlGalley error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            return response()->json(['success' => false, 'error' => 'createHtmlGalley failed: ' . $e->getMessage()], 500);
        }

        return response()->json($result + [
            'message' => 'HTML galley created with ' . count($result['dependentFiles']) . ' dependent images',
        ], 201);
    }

    /**
     * Attach one image to an existing submission file of the submission.
     *
     * POST /api/v1/xmlEditor/dependentFile/{submissionId}
     * Body: { parentFileId, filename, data (base64) }
     */
    public function uploadDependentFile(Request $illuminateRequest): JsonResponse
    {
        $submission = $this->findSubmissionInContext($illuminateRequest);
        if (!$submission) {
            return response()->json(['error' => 'Submission not found'], 404);
        }

        $body = $illuminateRequest->all();
        $parentFileId = (int) ($body['parentFileId'] ?? 0);
        if (!$parentFileId || empty($body['filename']) || empty($body['data'])) {
            return response()->json(['error' => 'No content'], 400);
        }

        $parentFile = Repo::submissionFile()->get($parentFileId);
        if (!$parentFile || (int) $parentFile->getData('submissionId') !== $submission->getId()) {
            return response()->json(['error' => 'File not found'], 404);
        }

        $request = $this->getRequest();
        try {
            $attached = $this->attachDependentImages(
                $request,
                $submission,
                $parentFileId,
                [['filename' => $body['filename'], 'data' => $body['data']]],
                ($request->getContext()->getSupportedFormLocales() ?? [])
            );
        } catch (\Throwable $e) {
            error_log('XML Editor uploadDependentFile error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            return response()->json(['success' => false, 'error' => 'uploadDependentFile failed: ' . $e->getMessage()], 500);
        }

        if (!$attached) {
            return response()->json(['error' => 'Not an accepted image, or the journal has no image file type'], 400);
        }

        return response()->json([
            'success' => true,
            'submissionFileId' => $attached[0]['submissionFileId'],
            'fileId' => $attached[0]['fileId'],
            'fileUrl' => $attached[0]['filename'],
        ], 201);
    }

    /**
     * Replace the content of a galley file (production-ready or proof stage).
     *
     * PUT /api/v1/xmlEditor/galleyFile/{submissionId}/{submissionFileId}
     * Body: { content }
     */
    public function updateGalleyFile(Request $illuminateRequest): JsonResponse
    {
        $submission = $this->findSubmissionInContext($illuminateRequest);
        if (!$submission) {
            return response()->json(['error' => 'Submission not found'], 404);
        }

        $submissionFileId = (int) $illuminateRequest->route('submissionFileId');
        $submissionFile = Repo::submissionFile()->get($submissionFileId);
        $galleyStages = [SubmissionFile::SUBMISSION_FILE_PRODUCTION_READY, SubmissionFile::SUBMISSION_FILE_PROOF];
        if (!$submissionFile
            || (int) $submissionFile->getData('submissionId') !== $submission->getId()
            || !in_array((int) $submissionFile->getData('fileStage'), $galleyStages, true)) {
            return response()->json(['error' => 'File not found'], 404);
        }

        $content = $illuminateRequest->input('content', '');
        if (!is_string($content) || $content === '') {
            return response()->json(['error' => 'No content'], 400);
        }

        $request = $this->getRequest();
        try {
            $extension = (new FileManager())->parseFileExtension($submissionFile->getData('path'));
            $newFileId = $this->storeSubmissionContent($content, $submission, $extension);
            Repo::submissionFile()->edit(
                $submissionFile,
                ['fileId' => $newFileId, 'uploaderUserId' => $request->getUser()->getId()]
            );
        } catch (\Throwable $e) {
            error_log('XML Editor updateGalleyFile error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            return response()->json(['success' => false, 'error' => 'updateGalleyFile failed: ' . $e->getMessage()], 500);
        }

        return response()->json([
            'success' => true,
            'fileId' => $newFileId,
            'submissionFileId' => $submissionFileId,
        ]);
    }

    /**
     * The route's submission, but only when it belongs to the journal in the
     * URL: role checks are per context, so a key for journal A must not reach
     * journal B's submissions through A's API path.
     */
    /**
     * GET /api/v1/xmlEditor/issues/{issueId}/galleys
     */
    public function listIssueGalleys(Request $illuminateRequest): JsonResponse
    {
        $issue = $this->findIssueInContext($illuminateRequest);
        if (!$issue) {
            return response()->json(['success' => false, 'error' => 'Issue not found'], 404);
        }

        $galleys = array_map(fn ($galley) => [
            'id' => $galley->getId(),
            'issueId' => $galley->getIssueId(),
            'fileId' => $galley->getFileId(),
            'label' => $galley->getLabel(),
            'locale' => $galley->getLocale(),
            'sequence' => $galley->getSequence(),
            'urlPath' => $galley->getData('urlPath'),
        ], array_values(DAORegistry::getDAO('IssueGalleyDAO')->getByIssueId($issue->getId())));

        return response()->json(['success' => true, 'galleys' => $galleys], 200);
    }

    /**
     * POST /api/v1/xmlEditor/issues/{issueId}/galleys
     * Body: { label?, locale?, jatsXml? | file: { content (base64), filename?, mimeType? } }
     *
     * The type of a `file` is sniffed from its bytes; an unsupported locale
     * falls back to the journal's primary one (pre-3.5 clients send en_US).
     */
    public function createIssueGalley(Request $illuminateRequest): JsonResponse
    {
        $issue = $this->findIssueInContext($illuminateRequest);
        if (!$issue) {
            return response()->json(['success' => false, 'error' => 'Issue not found'], 404);
        }
        $context = $this->getRequest()->getContext();
        $body = $illuminateRequest->all();

        if (!empty($body['jatsXml']) && is_string($body['jatsXml'])) {
            [$content, $mimeType, $extension] = [$body['jatsXml'], 'text/xml', 'xml'];
            $displayName = 'issue-galley.xml';
        } elseif (is_array($body['file'] ?? null) && !empty($body['file']['content'])) {
            $content = base64_decode((string) $body['file']['content'], true);
            if ($content === false || $content === '') {
                return response()->json(['success' => false, 'error' => 'File content is not valid base64'], 400);
            }
            $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->buffer($content);
            $extension = self::ISSUE_GALLEY_TYPES[$mimeType] ?? null;
            if (!$extension) {
                return response()->json(['success' => false, 'error' => "Unsupported issue galley type: $mimeType"], 415);
            }
            $displayName = basename((string) ($body['file']['filename'] ?? '')) ?: "issue-galley.$extension";
        } else {
            return response()->json(['success' => false, 'error' => 'No file content provided (jatsXml or file required)'], 400);
        }

        $locale = in_array($body['locale'] ?? null, $context->getSupportedFormLocales() ?? [], true)
            ? $body['locale']
            : $context->getPrimaryLocale();
        $label = trim((string) ($body['label'] ?? '')) ?: strtoupper($extension);

        $issueFileDao = DAORegistry::getDAO('IssueFileDAO');
        $issueFile = $issueFileDao->newDataObject();
        $issueFile->setIssueId($issue->getId());
        $issueFile->setServerFileName('pending.' . $extension);
        $issueFile->setFileType($mimeType);
        $issueFile->setFileSize(strlen($content));
        $issueFile->setContentType(IssueFile::ISSUE_FILE_PUBLIC);
        $issueFile->setOriginalFileName($displayName);
        $issueFile->setDateUploaded(Core::getCurrentDate());
        $issueFile->setDateModified(Core::getCurrentDate());

        try {
            $issueFileId = $issueFileDao->insertObject($issueFile);
            $issueFile->setServerFileName($issueFileId . '.' . $extension);
            $issueFileDao->updateObject($issueFile);

            $fileManager = new IssueFileManager($issue->getId());
            $dir = $fileManager->getFilesDir() . $fileManager->contentTypeToPath(IssueFile::ISSUE_FILE_PUBLIC);
            if (!$fileManager->writeFile($dir . '/' . $issueFile->getServerFileName(), $content)) {
                throw new \RuntimeException('Cannot write the issue file');
            }

            $issueGalleyDao = DAORegistry::getDAO('IssueGalleyDAO');
            $galley = $issueGalleyDao->newDataObject();
            $galley->setIssueId($issue->getId());
            $galley->setFileId($issueFileId);
            $galley->setLabel($label);
            $galley->setLocale($locale);
            $galley->setSequence($issueGalleyDao->getNextGalleySequence($issue->getId()));
            $galleyId = $issueGalleyDao->insertObject($galley);
        } catch (\Throwable $e) {
            if (isset($issueFileId)) {
                $issueFileDao->deleteById($issueFileId);
            }
            error_log('XML Editor createIssueGalley error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            return response()->json(['success' => false, 'error' => 'createIssueGalley failed: ' . $e->getMessage()], 500);
        }

        return response()->json([
            'success' => true,
            'galleyId' => $galleyId,
            'fileId' => $issueFileId,
            'label' => $label,
            'locale' => $locale,
        ], 201);
    }

    /**
     * GET /api/v1/xmlEditor/issues/{issueId}/galleys/{galleyId}
     */
    public function getIssueGalley(Request $illuminateRequest): JsonResponse
    {
        $issue = $this->findIssueInContext($illuminateRequest);
        if (!$issue) {
            return response()->json(['success' => false, 'error' => 'Issue not found'], 404);
        }
        $galley = DAORegistry::getDAO('IssueGalleyDAO')->getById(
            (int) $illuminateRequest->route('galleyId'),
            $issue->getId()
        );
        if (!$galley) {
            return response()->json(['success' => false, 'error' => 'Galley not found'], 404);
        }

        $issueFile = DAORegistry::getDAO('IssueFileDAO')->getById((int) $galley->getFileId(), $issue->getId());
        $fileManager = new IssueFileManager($issue->getId());
        $path = $issueFile
            ? $fileManager->getFilesDir() . $fileManager->contentTypeToPath($issueFile->getContentType()) . '/' . $issueFile->getServerFileName()
            : null;
        if (!$path || !is_file($path)) {
            return response()->json(['success' => false, 'error' => 'File not found'], 404);
        }

        return response()->json([
            'success' => true,
            'galleyId' => $galley->getId(),
            'fileId' => $issueFile->getId(),
            'label' => $galley->getLabel(),
            'locale' => $galley->getLocale(),
            'mimeType' => $issueFile->getFileType(),
            'content' => file_get_contents($path),
        ], 200);
    }

    /**
     * DELETE /api/v1/xmlEditor/issues/{issueId}/galleys/{galleyId}
     */
    public function deleteIssueGalley(Request $illuminateRequest): JsonResponse
    {
        $issue = $this->findIssueInContext($illuminateRequest);
        if (!$issue) {
            return response()->json(['success' => false, 'error' => 'Issue not found'], 404);
        }
        $issueGalleyDao = DAORegistry::getDAO('IssueGalleyDAO');
        $galley = $issueGalleyDao->getById(
            (int) $illuminateRequest->route('galleyId'),
            $issue->getId()
        );
        if (!$galley) {
            return response()->json(['success' => false, 'error' => 'Galley not found'], 404);
        }

        $issueGalleyDao->deleteObject($galley);

        return response()->json(['success' => true, 'deleted' => true], 200);
    }

    /**
     * PUT /api/v1/xmlEditor/issues/{issueId}
     * Body: { volume?, number?, title?: { locale: string } }
     *
     * Core 3.5 exposes issues read-only; this covers the three fields the
     * editor's Issue tab round-trips, validated by core's issue schema.
     */
    public function updateIssueMetadata(Request $illuminateRequest): JsonResponse
    {
        $issue = $this->findIssueInContext($illuminateRequest);
        if (!$issue) {
            return response()->json(['success' => false, 'error' => 'Issue not found'], 404);
        }
        $context = $this->getRequest()->getContext();

        $params = array_intersect_key($illuminateRequest->all(), ['volume' => true, 'number' => true, 'title' => true]);
        if (!$params) {
            return response()->json(['success' => false, 'error' => 'Nothing to update (volume, number or title)'], 400);
        }
        if (isset($params['volume']) && !preg_match('/^[0-9]+$/', (string) $params['volume'])) {
            return response()->json(['success' => false, 'error' => 'Invalid issue metadata', 'errors' => ['volume' => ['Volume must be a whole number']]], 400);
        }
        if (isset($params['title']) && is_array($params['title'])) {
            $params['title'] = array_map(fn ($value) => $value ?? '', $params['title']);
        }

        $errors = Repo::issue()->validate($issue, $params, $context->getSupportedFormLocales() ?? [], $context->getPrimaryLocale());
        if ($errors) {
            return response()->json(['success' => false, 'error' => 'Invalid issue metadata', 'errors' => $errors], 400);
        }

        Repo::issue()->edit($issue, $params);
        $issue = Repo::issue()->get($issue->getId(), (int) $context->getId());

        return response()->json([
            'success' => true,
            'id' => $issue->getId(),
            'volume' => $issue->getVolume(),
            'number' => $issue->getNumber(),
            'year' => $issue->getYear(),
            'title' => $issue->getTitle(null),
        ], 200);
    }

    /**
     * Upserts the publication's contributors from the editor's JATS authors,
     * matched by email, then by name. Per-author failures are reported, not
     * fatal. ORCID iDs are left alone: 3.5 only sets them through verification.
     */
    public function updateContributors(Request $illuminateRequest): JsonResponse
    {
        $submission = $this->findSubmissionInContext($illuminateRequest);
        if (!$submission) {
            return response()->json(['success' => false, 'error' => 'Submission not found'], 404);
        }
        $publication = $this->resolveDraftPublication($submission, $illuminateRequest->route('publicationId'));
        if ($publication instanceof JsonResponse) {
            return $publication;
        }

        $request = $this->getRequest();
        $context = $request->getContext();
        $user = $request->getUser();
        $isSiteAdmin = $user->hasRole([Role::ROLE_ID_SITE_ADMIN], Application::SITE_CONTEXT_ID);
        if (!$isSiteAdmin && !Repo::submission()->canEditPublication($submission->getId(), $user->getId())) {
            return response()->json(['success' => false, 'error' => 'You are not allowed to edit this publication'], 403);
        }

        $authors = $illuminateRequest->input('authors');
        if (!is_array($authors) || !$authors) {
            return response()->json(['success' => false, 'error' => 'authors array is required'], 400);
        }

        $authorUserGroup = Repo::userGroup()->getByRoleIds([Role::ROLE_ID_AUTHOR], (int) $context->getId(), true)->first()
            ?? Repo::userGroup()->getByRoleIds([Role::ROLE_ID_AUTHOR], (int) $context->getId())->first();
        if (!$authorUserGroup) {
            return response()->json(['success' => false, 'error' => 'Could not find Author user group'], 500);
        }

        // Core wants author and affiliation names in the submission locale.
        $locale = $submission->getData('locale');

        $affiliationNames = [];
        foreach ((array) $illuminateRequest->input('affiliations', []) as $aff) {
            if (is_array($aff) && isset($aff['id'])) {
                $parts = array_filter(array_map(
                    fn ($key) => is_string($aff[$key] ?? null) ? trim($aff[$key]) : '',
                    ['institution', 'department', 'city', 'country']
                ));
                $affiliationNames[(string) $aff['id']] = implode(', ', $parts);
            }
        }

        $existingByEmail = [];
        $existingByName = [];
        foreach (Repo::author()->getCollector()->filterByPublicationIds([$publication->getId()])->getMany() as $existing) {
            if ($existing->getData('email')) {
                $existingByEmail[strtolower($existing->getData('email'))] = $existing;
            }
            $existingByName[strtolower($existing->getGivenName($locale) . ' ' . $existing->getFamilyName($locale))] = $existing;
        }

        $results = [];
        foreach (array_values($authors) as $index => $authorData) {
            $givenName = is_string($authorData['givenNames'] ?? null) ? trim($authorData['givenNames']) : '';
            $familyName = is_string($authorData['surname'] ?? null) ? trim($authorData['surname']) : '';
            $email = is_string($authorData['email'] ?? null) ? trim($authorData['email']) : '';
            $authorName = trim($givenName . ' ' . $familyName);

            $existing = ($email !== '' ? ($existingByEmail[strtolower($email)] ?? null) : null)
                ?? ($existingByName[strtolower($authorName)] ?? null);

            $params = [
                'publicationId' => $publication->getId(),
                'givenName' => [$locale => $givenName],
                'familyName' => [$locale => $familyName],
                'seq' => $index + 1,
            ];
            if ($email !== '') {
                $params['email'] = $email;
            } elseif (!$existing) {
                // Email is required by core; JATS often has none.
                $params['email'] = 'author' . ($index + 1) . '@placeholder.local';
            }
            if (!$existing) {
                $params['userGroupId'] = $authorUserGroup->id;
                $params['includeInBrowse'] = true;
            }

            $affiliations = [];
            foreach ((array) ($authorData['affiliations'] ?? []) as $affId) {
                $name = $affiliationNames[(string) $affId] ?? '';
                if ($name !== '') {
                    $affiliations[] = Repo::affiliation()->newDataObject(['name' => [$locale => $name]]);
                }
            }

            $errors = Repo::author()->validate($existing, $params, $submission, $context);
            if ($errors) {
                $results[] = ['action' => 'error', 'authorName' => $authorName, 'success' => false, 'error' => json_encode($errors)];
                continue;
            }

            try {
                if ($existing) {
                    if ($affiliations) {
                        $existing->setAffiliations($affiliations);
                    }
                    Repo::author()->edit($existing, $params);
                    $authorId = $existing->getId();
                    $results[] = ['action' => 'updated', 'authorName' => $authorName, 'success' => true, 'authorId' => $authorId];
                } else {
                    $author = Repo::author()->newDataObject($params);
                    $author->setAffiliations($affiliations);
                    $authorId = Repo::author()->add($author);
                    $results[] = ['action' => 'created', 'authorName' => $authorName, 'success' => true, 'authorId' => $authorId];
                }
                if (!empty($authorData['corresp'])) {
                    Repo::publication()->edit($publication, ['primaryContactId' => $authorId]);
                }
            } catch (\Throwable $e) {
                error_log('xmlEditor updateContributors: ' . $e->getMessage());
                $results[] = ['action' => 'error', 'authorName' => $authorName, 'success' => false, 'error' => 'Could not save contributor'];
            }
        }

        return response()->json([
            'success' => true,
            'contributorResults' => $results,
            'authorUserGroupId' => $authorUserGroup->id,
        ], 200);
    }

    /**
     * File a signed publishing agreement in the submission library (type
     * CONTRACT) and write one activity-log entry.
     *
     * POST /api/v1/xmlEditor/submissions/{submissionId}/contracts
     * Body: { fileName, contentBase64, sha256, signedAt, signerName,
     *         signerEmail, provider: "docuseal", providerSubmissionId, logMessage }
     *
     * Idempotent on the SHA-256: the same file for the same submission
     * answers 200 with alreadyFiled and writes nothing.
     */
    public function fileContract(Request $illuminateRequest): JsonResponse
    {
        $submissionId = (int) $illuminateRequest->route('submissionId');
        $submission = Repo::submission()->get($submissionId);
        if (!$submission) {
            return $this->contractError(404, 'submission_not_found', 'Submission not found.');
        }

        if ($denied = $this->denySubmissionAccess($submission, write: true)) {
            return $denied->getStatusCode() === 404
                ? $this->contractError(404, 'submission_not_found', 'Submission not found.')
                : $this->contractError(403, 'forbidden', 'You are not allowed to file a contract for this submission.');
        }

        // Refuse an oversized body before json_decode builds it in memory again.
        $raw = (string) $illuminateRequest->getContent();
        if (strlen($raw) > ContractFilingRequest::maxEncodedLength() + 65536) {
            return $this->contractError(413, 'file_too_large', 'The file is larger than ' . ContractFilingRequest::MAX_BYTES . ' bytes.');
        }

        $parsed = ContractFilingRequest::parse(json_decode($raw, true));
        if (!$parsed['ok']) {
            return $this->contractError($parsed['status'], $parsed['error'], $parsed['errorMessage']);
        }
        $filing = $parsed['value'];

        $request = $this->getRequest();
        $context = $request->getContext();
        $contextId = (int) $context->getId();
        $libraryFileDao = DAORegistry::getDAO('LibraryFileDAO'); /** @var \PKP\context\LibraryFileDAO $libraryFileDao */
        $libraryFileManager = new LibraryFileManager($contextId);

        $filedIds = DB::table('library_files as lf')
            ->join('library_file_settings as lfs', 'lfs.file_id', '=', 'lf.file_id')
            ->where('lf.submission_id', $submissionId)
            ->where('lf.context_id', $contextId)
            ->where('lf.type', LibraryFile::LIBRARY_FILE_TYPE_CONTRACT)
            ->where('lfs.setting_name', self::CONTRACT_SHA256_SETTING)
            ->where('lfs.setting_value', $filing->sha256)
            ->orderBy('lf.file_id')
            ->pluck('lf.file_id');
        foreach ($filedIds as $filedId) {
            $filed = $libraryFileDao->getById((int) $filedId, $contextId);
            // A library file can be replaced in the OJS grid: only bytes that
            // still hash to the recorded value count as already filed.
            if ($filed && is_file($filed->getFilePath()) && hash_equals($filing->sha256, (string) hash_file('sha256', $filed->getFilePath()))) {
                return response()->json(['libraryFileId' => (int) $filed->getId(), 'logged' => false, 'alreadyFiled' => true], 200);
            }
        }

        // The server name is built here, never from the client's file name.
        // (generateFileName() cannot be used: OJS has no suffix for CONTRACT.)
        $baseName = 'publishing-agreement-' . $submissionId . '-' . substr($filing->sha256, 0, 12);
        $serverFileName = $baseName . '-CON.pdf';
        while ($libraryFileDao->filenameExists($contextId, $serverFileName)) {
            $serverFileName = $baseName . '-' . bin2hex(random_bytes(4)) . '-CON.pdf';
        }
        $path = $libraryFileManager->getBasePath() . $serverFileName;
        if (!$libraryFileManager->writeFile($path, $filing->content)) {
            error_log('xmlEditor fileContract: could not write the library file for submission ' . $submissionId);
            return $this->contractError(500, 'storage_failed', 'The file could not be stored.');
        }

        try {
            $libraryFileId = DB::transaction(function () use ($libraryFileDao, $filing, $serverFileName, $submissionId, $contextId, $context, $request) {
                $now = Core::getCurrentDate();
                $libraryFile = $libraryFileDao->newDataObject();
                $libraryFile->setContextId($contextId);
                $libraryFile->setSubmissionId($submissionId);
                $libraryFile->setServerFileName($serverFileName);
                $libraryFile->setOriginalFileName($filing->fileName);
                $libraryFile->setFileType('application/pdf');
                $libraryFile->setFileSize(strlen($filing->content));
                $libraryFile->setType(LibraryFile::LIBRARY_FILE_TYPE_CONTRACT);
                $libraryFile->setPublicAccess(false);
                $libraryFile->setDateUploaded($now);
                $libraryFile->setDateModified($now);
                $libraryFile->setName(self::CONTRACT_LIBRARY_NAME, $context->getPrimaryLocale());
                $libraryFileId = (int) $libraryFileDao->insertObject($libraryFile);

                DB::table('library_file_settings')->insert([
                    'file_id' => $libraryFileId,
                    'locale' => '',
                    'setting_name' => self::CONTRACT_SHA256_SETTING,
                    'setting_value' => $filing->sha256,
                    'setting_type' => 'string',
                ]);

                // The entry belongs to the API key's user; the signer is named
                // in the message, which is why it is stored as final text.
                $eventLog = Repo::eventLog()->newDataObject([
                    'assocType' => Application::ASSOC_TYPE_SUBMISSION,
                    'assocId' => $submissionId,
                    'eventType' => PKPSubmissionEventLogEntry::SUBMISSION_LOG_COPYRIGHT_AGREED,
                    'userId' => $request->getUser()->getId(),
                    'message' => $filing->logMessage,
                    'isTranslated' => true,
                    'dateLogged' => $now,
                ]);
                Repo::eventLog()->add($eventLog);

                return $libraryFileId;
            });
        } catch (\Throwable $e) {
            @unlink($path);
            error_log('xmlEditor fileContract: ' . $e->getMessage());
            return $this->contractError(500, 'storage_failed', 'The file could not be stored.');
        }

        return response()->json(['libraryFileId' => $libraryFileId, 'logged' => true, 'alreadyFiled' => false], 201);
    }

    /**
     * GET submissions/workflow-state?ids=1,2,3 — stage, status, latest review
     * round and newest decision for up to WorkflowState::MAX_IDS submissions.
     * An id outside this journal and an id the user may not read both land in
     * `notFound`, so a key cannot tell them apart.
     */
    public function getWorkflowState(Request $illuminateRequest): JsonResponse
    {
        $parsed = WorkflowState::parseIds($illuminateRequest->query('ids'));
        if (!$parsed['ok']) {
            return response()->json(
                ['error' => $parsed['error'], 'errorMessage' => $parsed['errorMessage']],
                $parsed['status']
            );
        }

        /** @var \PKP\submission\reviewRound\ReviewRoundDAO $reviewRoundDao */
        $reviewRoundDao = DAORegistry::getDAO('ReviewRoundDAO');
        $rows = [];
        $notFound = [];
        foreach ($parsed['ids'] as $id) {
            $submission = Repo::submission()->get($id);
            if (!$submission || $this->denySubmissionAccess($submission, false) !== null) {
                $notFound[] = $id;
                continue;
            }

            // The latest round PER review stage: a later stage's round must not hide
            // whether an earlier review stage ran or was skipped. OJS has one review stage: External Review (3).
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
            $decision = Repo::decision()->getCollector()
                ->filterBySubmissionIds([$id])
                ->orderBy(\PKP\decision\Collector::ORDERBY_DATE_DECIDED, \PKP\decision\Collector::ORDER_DIR_DESC)
                ->getMany()
                ->first();

            $rows[] = WorkflowState::row(
                submissionId: $id,
                status: self::intOrNull($submission->getData('status')),
                stageId: self::intOrNull($submission->getData('stageId')),
                dateLastActivity: $submission->getData('dateLastActivity') ?: null,
                reviewRounds: $reviewRounds,
                lastDecision: $decision ? [
                    'decision' => (int) $decision->getData('decision'),
                    'stageId' => self::intOrNull($decision->getData('stageId')),
                    'dateDecided' => $decision->getData('dateDecided') ?: null,
                ] : null,
            );
        }

        return response()->json(['submissions' => $rows, 'notFound' => $notFound], 200);
    }

    /**
     * POST submissions/{submissionId}/comment-notice: pubReady asks the plugin
     * to tell the submission's authors that comments wait for them. pubReady
     * never sends addresses; the recipients are read here.
     */
    public function sendCommentNotice(Request $illuminateRequest): JsonResponse
    {
        $submission = Repo::submission()->get((int) $illuminateRequest->route('submissionId'));
        if (!$submission) {
            return $this->contractError(404, 'submission_not_found', 'Submission not found.');
        }

        if ($denied = $this->denySubmissionAccess($submission, write: true)) {
            return $denied->getStatusCode() === 404
                ? $this->contractError(404, 'submission_not_found', 'Submission not found.')
                : $this->contractError(403, 'forbidden', 'You are not allowed to notify the authors of this submission.');
        }

        $raw = (string) $illuminateRequest->getContent();
        if (strlen($raw) > CommentMailRules::MAX_BODY_BYTES) {
            return $this->contractError(400, 'invalid_body', 'The request body is too large.');
        }
        $parsed = CommentMailRules::parseNoticeBody(json_decode($raw, true));
        if (!$parsed['ok']) {
            return $this->contractError($parsed['status'], $parsed['error'], $parsed['errorMessage']);
        }

        $plugin = PluginRegistry::getPlugin('generic', 'xmleditorplugin');
        $sent = $plugin
            ? (new CommentMailer($plugin))->notifyAuthorsShared($submission, $parsed['value']['count'])
            : 0;

        return response()->json(['sent' => $sent], 200);
    }

    private static function intOrNull(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    private function contractError(int $status, string $error, string $errorMessage): JsonResponse
    {
        return response()->json(['error' => $error, 'errorMessage' => $errorMessage], $status);
    }

    /**
     * Per-submission check the role middleware cannot make. Mirrors core:
     * the submission must be in this journal; writes need canEditPublication
     * (managers pass without an assignment), reads any stage assignment.
     */
    private function denySubmissionAccess(Submission $submission, bool $write): ?JsonResponse
    {
        $request = $this->getRequest();
        $context = $request->getContext();
        if (!$context || (int) $submission->getData('contextId') !== (int) $context->getId()) {
            return response()->json(['error' => 'Submission not found'], 404);
        }

        $user = $request->getUser();
        if ($user->hasRole([Role::ROLE_ID_SITE_ADMIN], Application::SITE_CONTEXT_ID)
            || Repo::submission()->canEditPublication($submission->getId(), $user->getId())) {
            return null;
        }
        if (!$write && StageAssignment::withSubmissionIds([$submission->getId()])->withUserId($user->getId())->exists()) {
            return null;
        }
        return response()->json(['error' => 'You are not allowed to access this submission'], 403);
    }

    private function findIssueInContext(Request $illuminateRequest): ?Issue
    {
        $context = $this->getRequest()->getContext();
        if (!$context) {
            return null;
        }
        return Repo::issue()->get(
            (int) $illuminateRequest->route('issueId'),
            (int) $context->getId()
        );
    }

    private function findSubmissionInContext(Request $illuminateRequest): ?Submission
    {
        $context = $this->getRequest()->getContext();
        $submission = Repo::submission()->get((int) $illuminateRequest->route('submissionId'));

        if (!$submission || !$context || (int) $submission->getData('contextId') !== (int) $context->getId()) {
            return null;
        }
        return $submission;
    }

    private function resolveDraftPublication(Submission $submission, mixed $publicationId): Publication|JsonResponse
    {
        if ($publicationId) {
            $publication = Repo::publication()->get((int) $publicationId);
            if (!$publication || (int) $publication->getData('submissionId') !== $submission->getId()) {
                return response()->json(['error' => 'Invalid publication'], 400);
            }
        } else {
            $publication = $submission->getCurrentPublication();
        }

        if (!$publication) {
            return response()->json(['error' => 'Publication not found'], 404);
        }
        if ($publication->getData('status') == Submission::STATUS_PUBLISHED) {
            return response()->json(['error' => 'Cannot modify published publication'], 400);
        }
        return $publication;
    }

    private function lastGalleySequence(Publication $publication): int
    {
        $seq = 0;
        foreach (Repo::galley()->getCollector()->filterByPublicationIds([$publication->getId()])->getMany() as $galley) {
            $seq = max($seq, (int) $galley->getSequence());
        }
        return $seq;
    }

    /** Writes $content into the submission's file directory; returns the new file id. */
    private function storeSubmissionContent(string $content, Submission $submission, string $extension): int
    {
        $submissionDir = Repo::submissionFile()->getSubmissionDir((int) $submission->getData('contextId'), $submission->getId());
        $tmpFile = tempnam(sys_get_temp_dir(), 'xmleditor_');
        try {
            file_put_contents($tmpFile, $content);
            return app()->get('file')->add($tmpFile, $submissionDir . '/' . uniqid() . '.' . $extension);
        } finally {
            if (is_file($tmpFile)) {
                unlink($tmpFile);
            }
        }
    }

    /** @return array{success: true, galleyId: int, submissionFileId: int, dependentFiles: array} */
    private function createProductionGalley(
        $request,
        Submission $submission,
        Publication $publication,
        string $content,
        string $mimeType,
        string $extension,
        int $fileStage,
        string $label,
        string $locale,
        int $seq,
        array $images
    ): array {
        $formLocales = ($request->getContext()->getSupportedFormLocales() ?? []);

        $submissionFileId = Repo::submissionFile()->add(Repo::submissionFile()->newDataObject([
            'fileId' => $this->storeSubmissionContent($content, $submission, $extension),
            'submissionId' => $submission->getId(),
            'fileStage' => $fileStage,
            'genreId' => $this->getXmlGenreId($request),
            'name' => array_fill_keys($formLocales, 'article_' . $submission->getId() . '.' . $extension),
            'mimetype' => $mimeType,
            'uploaderUserId' => $request->getUser()->getId(),
        ]));

        $dependentFiles = $images
            ? $this->attachDependentImages($request, $submission, $submissionFileId, $images, $formLocales)
            : [];

        $galley = Repo::galley()->newDataObject([
            'publicationId' => $publication->getId(),
            'submissionFileId' => $submissionFileId,
            'label' => $label,
            'locale' => $locale,
        ]);
        $galley->setSequence($seq);

        return [
            'success' => true,
            'galleyId' => Repo::galley()->add($galley),
            'submissionFileId' => $submissionFileId,
            'dependentFiles' => $dependentFiles,
        ];
    }

    /**
     * Stores each accepted image as a dependent file of $parentSubmissionFileId.
     * Images that are not an allowed type are skipped.
     *
     * @return list<array{filename: string, submissionFileId: int, fileId: int}>
     */
    private function attachDependentImages($request, Submission $submission, int $parentSubmissionFileId, array $images, array $formLocales): array
    {
        $genreId = $this->getImageGenreId($request, '') ?? $this->firstDependentGenreId($request);
        if (!$genreId) {
            return [];
        }

        $attached = [];
        foreach ($images as $image) {
            $decoded = $this->decodeImage($image);
            if (!$decoded) {
                continue;
            }
            [$binary, $mimeType, $extension] = $decoded;

            $fileId = $this->storeSubmissionContent($binary, $submission, $extension);
            $attached[] = [
                'filename' => $image['filename'],
                'submissionFileId' => Repo::submissionFile()->add(Repo::submissionFile()->newDataObject([
                    'fileId' => $fileId,
                    'submissionId' => $submission->getId(),
                    'fileStage' => SubmissionFile::SUBMISSION_FILE_DEPENDENT,
                    'assocType' => Application::ASSOC_TYPE_SUBMISSION_FILE,
                    'assocId' => $parentSubmissionFileId,
                    'genreId' => $genreId,
                    'name' => array_fill_keys($formLocales, basename($image['filename'])),
                    'mimetype' => $mimeType,
                    'uploaderUserId' => $request->getUser()->getId(),
                ])),
                'fileId' => $fileId,
            ];
        }
        return $attached;
    }

    /**
     * Image bytes, sniffed type and extension; null when the payload is not an
     * allowed raster image. The client's mimeType is ignored on purpose: the
     * file is later served with the stored type.
     *
     * @return array{0: string, 1: string, 2: string}|null
     */
    private function decodeImage(mixed $image): ?array
    {
        if (!is_array($image) || empty($image['filename']) || !is_string($image['filename']) || empty($image['data'])) {
            return null;
        }

        $binary = base64_decode(preg_replace('#^data:[^;]+;base64,#i', '', (string) $image['data']), true);
        if ($binary === false || $binary === '') {
            return null;
        }

        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->buffer($binary);
        $extension = self::ALLOWED_IMAGE_TYPES[$mimeType] ?? null;
        return $extension ? [$binary, $mimeType, $extension] : null;
    }

    private function firstDependentGenreId($request): ?int
    {
        $genre = DAORegistry::getDAO('GenreDAO')
            ->getByDependenceAndContextId(true, $request->getContext()->getId())
            ->next();
        return $genre ? (int) $genre->getId() : null;
    }

    public function listWorkflowFiles(Request $illuminateRequest): JsonResponse
    {
        $submissionId = (int) $illuminateRequest->route('submissionId');
        $submission = Repo::submission()->get($submissionId);

        if (!$submission) {
            return response()->json(['error' => 'Submission not found'], 404);
        }

        if ($denied = $this->denySubmissionAccess($submission, write: false)) {
            return $denied;
        }

        $requestedStages = $illuminateRequest->query('stages')
            ? array_map('intval', explode(',', $illuminateRequest->query('stages')))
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
            return response()->json([
                'success' => true,
                'submissionId' => $submissionId,
                'files' => [],
            ]);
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

        return response()->json([
            'success' => true,
            'submissionId' => $submissionId,
            'files' => $files,
        ]);
    }

    public function downloadWorkflowFile(Request $illuminateRequest): SymfonyResponse
    {
        $submissionId = (int) $illuminateRequest->route('submissionId');
        $submissionFileId = (int) $illuminateRequest->route('submissionFileId');

        $submissionFile = Repo::submissionFile()->get($submissionFileId);

        if (!$submissionFile) {
            return response()->json(['error' => 'File not found'], 404);
        }

        if ($submissionFile->getData('submissionId') != $submissionId) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $submission = Repo::submission()->get($submissionId);
        if (!$submission) {
            return response()->json(['error' => 'Submission not found'], 404);
        }
        if ($denied = $this->denySubmissionAccess($submission, write: false)) {
            return $denied;
        }

        $allowedStages = [
            SubmissionFile::SUBMISSION_FILE_COPYEDIT,
            SubmissionFile::SUBMISSION_FILE_FINAL,
            SubmissionFile::SUBMISSION_FILE_PRODUCTION_READY,
            SubmissionFile::SUBMISSION_FILE_PROOF,
            SubmissionFile::SUBMISSION_FILE_DEPENDENT,
        ];

        if (!in_array($submissionFile->getData('fileStage'), $allowedStages)) {
            return response()->json(['error' => 'Unauthorized'], 403);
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
                    return response()->json(['error' => 'Unauthorized'], 403);
                }
            }
        }

        $fileContent = app()->get('file')->fs->read($submissionFile->getData('path'));

        if ($fileContent === false) {
            return response()->json(['error' => 'Internal server error'], 500);
        }

        $filename = $submissionFile->getLocalizedData('name');

        return response($fileContent)
            ->header('Content-Type', $submissionFile->getData('mimetype'))
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->header('Content-Length', strlen($fileContent));
    }

    // ------------------------------------------------------------------
    // File API level 4 (pubReady Editorial Office)
    // ------------------------------------------------------------------

    /**
     * GET /api/v1/xmlEditor/genres — enabled genres of this journal.
     */
    public function listGenres(Request $illuminateRequest): JsonResponse
    {
        $context = $this->getRequest()->getContext();
        if (!$context) {
            return response()->json(['error' => 'Journal not found'], 404);
        }
        $genres = DAORegistry::getDAO('GenreDAO')->getEnabledByContextId((int) $context->getId());
        $rows = [];
        while ($genre = $genres->next()) {
            $rows[] = FileApi::genreRow($genre->getId(), $genre->getLocalizedName(), $genre->getCategory());
        }
        return response()->json($rows, 200);
    }

    /**
     * GET /api/v1/xmlEditor/files/{submissionId}?stages=1,2,3,4,5
     */
    public function listFiles(Request $illuminateRequest): JsonResponse
    {
        $submission = $this->findSubmissionInContext($illuminateRequest);
        if (!$submission) {
            return response()->json(['error' => 'Submission not found'], 404);
        }
        if ($denied = $this->denyEditorialFileAccess($submission)) {
            return $denied;
        }

        $fileStages = FileApi::fileStagesFor(FileApi::parseStages(is_string($illuminateRequest->query('stages')) ? $illuminateRequest->query('stages') : null));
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

        return response()->json([
            'fileApi' => FileApi::LEVEL,
            'files' => $this->fileRows($submission, $files),
        ], 200);
    }

    /**
     * GET /api/v1/xmlEditor/files/{submissionId}/{submissionFileId}/download
     */
    public function downloadFile(Request $illuminateRequest): SymfonyResponse
    {
        $submission = $this->findSubmissionInContext($illuminateRequest);
        if (!$submission) {
            return response()->json(['error' => 'Submission not found'], 404);
        }
        if ($denied = $this->denyEditorialFileAccess($submission)) {
            return $denied;
        }

        $submissionFileId = (int) $illuminateRequest->route('submissionFileId');
        $submissionFile = Repo::submissionFile()->get($submissionFileId, $submission->getId());
        if (!$submissionFile || FileApi::stageIdFor((int) $submissionFile->getData('fileStage')) === null) {
            return response()->json(['error' => 'File not found'], 404);
        }

        $content = app()->get('file')->fs->read($submissionFile->getData('path'));
        if ($content === false) {
            return response()->json(['error' => 'File not readable'], 500);
        }

        $name = FileApi::cleanName((string) $submissionFile->getLocalizedData('name')) ?? ('file-' . $submissionFileId);
        return response($content)
            ->header('Content-Type', $submissionFile->getData('mimetype') ?: 'application/octet-stream')
            ->header('Content-Disposition', FileApi::contentDisposition($name))
            ->header('Content-Length', (string) strlen($content))
            ->header('X-Content-Type-Options', 'nosniff');
    }

    /**
     * POST /api/v1/xmlEditor/files/{submissionId}
     * Body: { fileStage: int, genreId: int, name: string, data: base64 }
     */
    public function uploadFile(Request $illuminateRequest): JsonResponse
    {
        $submission = $this->findSubmissionInContext($illuminateRequest);
        if (!$submission) {
            return response()->json(['error' => 'Submission not found'], 404);
        }
        if ($denied = $this->denyEditorialFileAccess($submission)) {
            return $denied;
        }

        $fileStage = filter_var($illuminateRequest->input('fileStage'), FILTER_VALIDATE_INT);
        if ($fileStage === false || !FileApi::canUploadTo($fileStage)) {
            return response()->json(['error' => 'stage_not_allowed'], 400);
        }
        $name = FileApi::cleanName($illuminateRequest->input('name'));
        if ($name === null) {
            return response()->json(['error' => 'invalid_name'], 400);
        }
        $request = $this->getRequest();
        $context = $request->getContext();
        $genreId = filter_var($illuminateRequest->input('genreId'), FILTER_VALIDATE_INT);
        $genre = $genreId === false ? null : DAORegistry::getDAO('GenreDAO')->getById($genreId, (int) $context->getId());
        if (!$genre || !$genre->getEnabled()) {
            return response()->json(['error' => 'invalid_genre'], 400);
        }
        if ($denied = $this->decodeUpload($illuminateRequest->input('data'), $bytes)) {
            return $denied;
        }

        try {
            $fileId = $this->storeUploadedBytes($bytes, $submission, $name);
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
            return response()->json(['error' => 'upload_failed'], 500);
        }

        $rows = $this->fileRows($submission, [Repo::submissionFile()->get($submissionFileId)]);
        return response()->json($rows[0], 201);
    }

    /**
     * POST /api/v1/xmlEditor/files/{submissionId}/{submissionFileId}/revision
     * Body: { name: string, data: base64 }
     */
    public function reviseFile(Request $illuminateRequest): JsonResponse
    {
        $submission = $this->findSubmissionInContext($illuminateRequest);
        if (!$submission) {
            return response()->json(['error' => 'Submission not found'], 404);
        }
        if ($denied = $this->denyEditorialFileAccess($submission)) {
            return $denied;
        }

        $submissionFileId = (int) $illuminateRequest->route('submissionFileId');
        $submissionFile = Repo::submissionFile()->get($submissionFileId, $submission->getId());
        $fileStage = $submissionFile ? (int) $submissionFile->getData('fileStage') : 0;
        if (!$submissionFile || FileApi::stageIdFor($fileStage) === null) {
            return response()->json(['error' => 'File not found'], 404);
        }
        if (!FileApi::canReviseIn($fileStage)) {
            return response()->json(['error' => 'stage_not_allowed'], 400);
        }
        $name = FileApi::cleanName($illuminateRequest->input('name'));
        if ($name === null) {
            return response()->json(['error' => 'invalid_name'], 400);
        }
        if ($denied = $this->decodeUpload($illuminateRequest->input('data'), $bytes)) {
            return $denied;
        }

        try {
            $fileId = $this->storeUploadedBytes($bytes, $submission, $name);
            $names = array_map(fn () => $name, array_filter((array) $submissionFile->getData('name')));
            // Same as saveDocument/updateGalleyFile: a new fileId on the row is
            // what makes OJS record the previous file as a revision.
            Repo::submissionFile()->edit($submissionFile, [
                'fileId' => $fileId,
                'name' => $names ?: [$submission->getData('locale') => $name],
                'uploaderUserId' => $this->getRequest()->getUser()->getId(),
            ]);
        } catch (\Throwable $e) {
            error_log('XML Editor reviseFile error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            return response()->json(['error' => 'revision_failed'], 500);
        }

        $rows = $this->fileRows($submission, [Repo::submissionFile()->get($submissionFileId)]);
        return response()->json($rows[0], 200);
    }

    /**
     * Stores an upload and sets the files row's MIME type to the one read
     * from the bytes: the file service may judge by the stored name, which
     * comes from the client.
     */
    private function storeUploadedBytes(string $bytes, Submission $submission, string $name): int
    {
        $extension = FileApi::extension($name);
        $fileId = $this->storeSubmissionContent($bytes, $submission, $extension);
        DB::table('files')->where('file_id', '=', $fileId)->update(['mimetype' => FileApi::detectMimetype($bytes, $extension, PKPString::getAmbiguousExtensionsMap())]);
        return $fileId;
    }

    /** null when $data decoded into $bytes; else the 400/413 reply. */
    private function decodeUpload(mixed $data, ?string &$bytes): ?JsonResponse
    {
        $error = null;
        $bytes = FileApi::decodeData($data, $error);
        if ($bytes !== null) {
            return null;
        }
        return response()->json(['error' => $error], $error === 'file_too_large' ? 413 : 400);
    }

    /**
     * File routes serve review files and reviewer attachments, so they are for
     * the editorial team only: a manager or site admin, or a user whose stage
     * assignment on THIS submission is editorial. An author who is also an
     * assistant in the journal passes the role middleware but not this.
     */
    private function denyEditorialFileAccess(Submission $submission): ?JsonResponse
    {
        if ($denied = $this->denySubmissionAccess($submission, write: false)) {
            return $denied;
        }
        $request = $this->getRequest();
        $user = $request->getUser();
        if ($user->hasRole([Role::ROLE_ID_SITE_ADMIN], Application::SITE_CONTEXT_ID)
            || $user->hasRole([Role::ROLE_ID_MANAGER], (int) $request->getContext()->getId())) {
            return null;
        }
        $stageRoles = $this->stageRolesByUser($submission->getId())[(int) $user->getId()] ?? [];
        if (FileApi::hasEditorialRole($stageRoles)) {
            return null;
        }
        return response()->json(['error' => 'You are not allowed to access this submission'], 403);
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
     *
     * @param SubmissionFile[] $files
     */
    private function fileRows(Submission $submission, array $files): array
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
        $rowsOut = [];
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
            $rowsOut[] = FileApi::listItem(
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
        return $rowsOut;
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

    // ------------------------------------------------------------------
    // Read-only system inventory (pubReady plugin dashboard)
    // ------------------------------------------------------------------

    public function getSystemInfo(Request $illuminateRequest): JsonResponse
    {
        /** @var VersionDAO $versionDao */
        $versionDao = DAORegistry::getDAO('VersionDAO');
        $core = $versionDao->getCurrentVersion();
        $self = $versionDao->getCurrentVersion('plugins.generic', 'xmlEditor');

        $tar = Config::getVar('cli', 'tar');
        $galleryUrls = json_decode((string) Config::getVar('security', 'plugin_gallery_urls', '["' . PluginGalleryDAO::PLUGIN_GALLERY_XML_URL . '"]'), true);

        return response()->json([
            'application' => Application::get()->getName(),
            'version' => $core?->getVersionString(),
            'pluginApiVersion' => SystemInventory::API_VERSION,
            'fileApi' => FileApi::LEVEL,
            'php' => PHP_VERSION,
            // allow_plugin_install arrives with OJS 3.6; PluginHelper::getInstallMode() does not exist on 3.5.
            'installMode' => method_exists(\PKP\plugins\PluginHelper::class, 'getInstallMode') ? \PKP\plugins\PluginHelper::getInstallMode() : 'n/a',
            'execAvailable' => SystemInventory::isExecAvailable(),
            'tarAvailable' => !empty($tar) && file_exists($tar),
            'galleryUrls' => is_array($galleryUrls) ? array_values($galleryUrls) : [PluginGalleryDAO::PLUGIN_GALLERY_XML_URL],
            'xmlEditor' => [
                'version' => $self?->getVersionString(),
                'branch' => SystemInventory::readGitBranch(Core::getBaseDir() . '/plugins/generic/xmlEditor'),
            ],
        ], 200);
    }

    public function listInstalledPlugins(Request $illuminateRequest): JsonResponse
    {
        $baseDir = Core::getBaseDir();

        // enabled flags: plugin_settings.plugin_name is the lower-cased class name; context_id 0 = site.
        $enabledByPlugin = [];
        foreach (DB::table('plugin_settings')->where('setting_name', 'enabled')->get() as $s) {
            $name = strtolower((string) $s->plugin_name);
            $enabledByPlugin[$name][(int) $s->context_id] = ((string) $s->setting_value) === '1';
        }

        $plugins = [];
        $rows = DB::table('versions')->where('current', 1)->where('product_type', 'like', 'plugins.%')
            ->orderBy('product_type')->orderBy('product')->get();
        foreach ($rows as $row) {
            $plugin = SystemInventory::versionRowToArray((array) $row, $baseDir);
            $flags = $enabledByPlugin[strtolower((string) $plugin['className'])] ?? [];
            $contexts = [];
            foreach ($flags as $ctx => $on) {
                if ($ctx !== 0) {
                    $contexts[(string) $ctx] = $on;
                }
            }
            $plugin['enabled'] = ['site' => $flags[0] ?? null, 'contexts' => (object) $contexts];
            $plugins[] = $plugin;
        }

        return response()->json(['success' => true, 'plugins' => $plugins], 200);
    }

    public function listGalleryVerdicts(Request $illuminateRequest): JsonResponse
    {
        /** @var PluginGalleryDAO $galleryDao */
        $galleryDao = DAORegistry::getDAO('PluginGalleryDAO');
        try {
            $galleryPlugins = $galleryDao->getNewestCompatible(Application::get());
        } catch (\Throwable $e) {
            return response()->json(['reachable' => false, 'error' => $e->getMessage(), 'plugins' => []], 200);
        }

        $out = [];
        foreach ($galleryPlugins as $gp) {
            $installed = $gp->getInstalledVersion();
            $galleryVersion = $gp->getVersion();
            $galleryVersion = $galleryVersion !== '' ? $galleryVersion : null;
            $out[] = [
                'category' => $gp->getCategory(),
                'product' => $gp->getProduct(),
                'name' => $gp->getLocalizedName(),
                'galleryVersion' => $galleryVersion,
                'installedVersion' => $installed?->getVersionString(),
                'status' => SystemInventory::mapGalleryStatus((int) $gp->getCurrentStatus(), $galleryVersion),
                'packageUrl' => $gp->getReleasePackage(),
                'md5' => $gp->getReleaseMD5(),
                'certifications' => array_values($gp->getReleaseCertifications()),
                'homepage' => $gp->getHomepage(),
                'releaseDate' => $gp->getDate() ? date('Y-m-d', (int) $gp->getDate()) : null,
            ];
        }

        return response()->json(['reachable' => true, 'plugins' => $out], 200);
    }
}
