<?php

namespace APP\plugins\generic\xmlEditor\api\v1\xmlEditor;

use APP\core\Application;
use APP\facades\Repo;
use PKP\core\PKPBaseController;
use PKP\security\Role;
use PKP\plugins\PluginRegistry;
use PKP\db\DAORegistry;
use PKP\file\FileManager;
use PKP\file\PrivateFileManager;
use PKP\submissionFile\SubmissionFile;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PKP\config\Config;
use PKP\core\Core;
use PKP\plugins\PluginGalleryDAO;
use PKP\site\VersionDAO;

use APP\plugins\generic\xmlEditor\DAR;
use APP\plugins\generic\xmlEditor\JournalMetadataService;
use APP\plugins\generic\xmlEditor\SystemInventory;

class XmlEditorController extends PKPBaseController
{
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
        Route::get('sync-status', $this->getSyncStatus(...))->name('xmlEditor.syncStatus');
        Route::get('stored-metadata', $this->getStoredMetadata(...))->name('xmlEditor.storedMetadata');
        Route::get('document/{submissionFileId}', $this->getDocument(...))->name('xmlEditor.document');
        Route::get('media/{submissionFileId}/{fileId}', $this->getMedia(...))->name('xmlEditor.media');
        Route::get('workflow-files/{submissionId}', $this->listWorkflowFiles(...))->name('xmlEditor.workflowFiles');
        Route::get('workflow-files/{submissionId}/{submissionFileId}/download', $this->downloadWorkflowFile(...))->name('xmlEditor.downloadWorkflowFile');

        Route::put('document/{submissionFileId}', $this->saveDocument(...))->name('xmlEditor.saveDocument');
        Route::put('galleyFile/{submissionId}/{submissionFileId}', $this->updateGalleyFile(...))->name('xmlEditor.updateGalleyFile');

        Route::post('sync-metadata', $this->syncMetadata(...))->name('xmlEditor.syncMetadata');
        Route::post('journals/{journalId}/sync', $this->syncJournalById(...))->name('xmlEditor.syncJournal');
        Route::post('convert/docx/{submissionFileId}', $this->convertDocxToJats(...))->name('xmlEditor.convertDocx');
        Route::post('convert/jats/{submissionFileId}', $this->convertJatsToJats(...))->name('xmlEditor.convertJats');
        Route::post('media/{submissionFileId}', $this->uploadMedia(...))->name('xmlEditor.uploadMedia');
        Route::post('galley/{submissionId}', $this->createGalley(...))->name('xmlEditor.createGalley');
        Route::post('production-file/{submissionId}', $this->createProductionFile(...))->name('xmlEditor.createProductionFile');
        Route::post('galleys/{submissionId}', $this->createMultipleGalleys(...))->name('xmlEditor.createGalleys');
        Route::post('htmlGalley/{submissionId}', $this->createHtmlGalley(...))->name('xmlEditor.createHtmlGalley');
        Route::post('dependentFile/{submissionId}', $this->uploadDependentFile(...))->name('xmlEditor.uploadDependentFile');

        Route::delete('media/{submissionFileId}/{fileId}', $this->deleteMedia(...))->name('xmlEditor.deleteMedia');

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

    public function getMedia(Request $illuminateRequest): Response
    {
        $submissionFileId = (int) $illuminateRequest->route('submissionFileId');
        $fileId = (int) $illuminateRequest->route('fileId');

        $submissionFile = Repo::submissionFile()->get($submissionFileId);

        if (!$submissionFile) {
            return response()->json(['error' => 'File not found'], 404);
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

    public function convertDocxToJats(Request $illuminateRequest): JsonResponse
    {
        $submissionFileId = (int) $illuminateRequest->route('submissionFileId');
        $submissionFile = Repo::submissionFile()->get($submissionFileId);

        if (!$submissionFile) {
            return response()->json(['error' => 'File not found'], 404);
        }

        $mimeType = $submissionFile->getData('mimetype');
        if ($mimeType !== 'application/vnd.openxmlformats-officedocument.wordprocessingml.document') {
            return response()->json(['error' => 'Invalid file type'], 400);
        }

        $request = $this->getRequest();
        $context = $request->getContext();
        $submission = Repo::submission()->get($submissionFile->getData('submissionId'));

        if (!$submission) {
            return response()->json(['error' => 'Submission not found'], 404);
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
            $newFileId = app()->get('file')->add(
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

            return response()->json([
                'success' => true,
                'submissionFileId' => $newSubmissionFileId,
                'fileId' => $newFileId,
            ], 201);
        } catch (\Exception $e) {
            error_log('XML Editor DOCX conversion error: ' . $e->getMessage());
            return response()->json(['error' => 'Internal server error'], 500);
        }
    }

    public function convertJatsToJats(Request $illuminateRequest): JsonResponse
    {
        $submissionFileId = (int) $illuminateRequest->route('submissionFileId');
        $submissionFile = Repo::submissionFile()->get($submissionFileId);

        if (!$submissionFile) {
            return response()->json(['error' => 'File not found'], 404);
        }

        $mimeType = $submissionFile->getData('mimetype');
        if (!in_array(strtolower($mimeType), ['text/xml', 'application/xml'])) {
            return response()->json(['error' => 'Invalid file type'], 400);
        }

        $request = $this->getRequest();
        $context = $request->getContext();
        $submission = Repo::submission()->get($submissionFile->getData('submissionId'));

        if (!$submission) {
            return response()->json(['error' => 'Submission not found'], 404);
        }

        $body = $illuminateRequest->all();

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
                return response()->json(['error' => 'Conversion failed'], 500);
            }

            $submissionDir = Repo::submissionFile()->getSubmissionDir(
                $context->getData('id'),
                $submission->getData('id')
            );
            $newFileId = app()->get('file')->add(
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

            return response()->json([
                'success' => true,
                'submissionFileId' => $newSubmissionFileId,
                'fileId' => $newFileId,
                'messages' => $result->getMessages(),
            ], 201);
        } catch (\Exception $e) {
            error_log('XML Editor JATS conversion error: ' . $e->getMessage());
            return response()->json(['error' => 'Internal server error'], 500);
        }
    }

    public function createGalley(Request $illuminateRequest): JsonResponse
    {
        $submissionId = (int) $illuminateRequest->route('submissionId');
        $submission = Repo::submission()->get($submissionId);

        if (!$submission) {
            return response()->json(['error' => 'Submission not found'], 404);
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

    public function createMultipleGalleys(Request $illuminateRequest): JsonResponse
    {
        return response()->json(['error' => 'Not implemented'], 501);
    }

    public function createHtmlGalley(Request $illuminateRequest): JsonResponse
    {
        return response()->json(['error' => 'Not implemented'], 501);
    }

    public function uploadDependentFile(Request $illuminateRequest): JsonResponse
    {
        return response()->json(['error' => 'Not implemented'], 501);
    }

    public function updateGalleyFile(Request $illuminateRequest): JsonResponse
    {
        return response()->json(['error' => 'Not implemented'], 501);
    }

    public function listWorkflowFiles(Request $illuminateRequest): JsonResponse
    {
        $submissionId = (int) $illuminateRequest->route('submissionId');
        $submission = Repo::submission()->get($submissionId);

        if (!$submission) {
            return response()->json(['error' => 'Submission not found'], 404);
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

    public function downloadWorkflowFile(Request $illuminateRequest): Response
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

            $newFileId = app()->get('file')->add(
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
            $dependentFileContent = app()->get('file')->fs->read($dependentFile->getData('path'));

            $tmpFile = tempnam(sys_get_temp_dir(), 'xmleditor_dep_');
            file_put_contents($tmpFile, $dependentFileContent);

            $fileName = $dependentFile->getLocalizedData('name');
            $extension = $fileManager->parseFileExtension($fileName);

            $submissionDir = Repo::submissionFile()->getSubmissionDir(
                $context->getData('id'),
                $submission->getData('id')
            );
            $newFileId = app()->get('file')->add(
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
