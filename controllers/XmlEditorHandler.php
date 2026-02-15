<?php

namespace APP\plugins\generic\xmlEditor\controllers;

use APP\facades\Repo;
use APP\handler\Handler;
use APP\notification\NotificationManager;
use PKP\core\JSONMessage;
use PKP\config\Config;
use PKP\core\Core;
use PKP\db\DAORegistry;
use PKP\file\FileManager;
use PKP\file\PrivateFileManager;
use PKP\plugins\PluginRegistry;
use PKP\security\authorization\ContextAccessPolicy;
use PKP\security\authorization\WorkflowStageAccessPolicy;
use PKP\security\Validation;
use PKP\submissionFile\SubmissionFile;
use APP\file\IssueFileManager;
use APP\issue\IssueFile;
use APP\issue\IssueGalley;

require_once __DIR__ . "/../lib/docxToJats/vendor/autoload.php";
use docx2jats\DOCXArchive;
use docx2jats\jats\Document;

class XmlEditorHandler extends Handler
{
    public $submission;
    protected $plugin;

    public function __construct()
    {
        parent::__construct();

        $this->plugin = PluginRegistry::getPlugin('generic', XMLEDITOR_PLUGIN_NAME);
        $this->addRoleAssignment(
            [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR, ROLE_ID_ASSISTANT, ROLE_ID_REVIEWER, ROLE_ID_AUTHOR],
            ['convertWordToXml', 'diagnostic', 'createGalley']
        );
        // Issue galley operations - only for managers and editors
        $this->addRoleAssignment(
            [ROLE_ID_MANAGER, ROLE_ID_SUB_EDITOR],
            ['createIssueGalley', 'getIssueGalley', 'deleteIssueGalley', 'listIssueGalleys']
        );
    }

    public function initialize($request)
    {
        parent::initialize($request);

        if ($request->getUserVar('op') !== 'diagnostic') {
            $this->submission = $this->getAuthorizedContextObject(ASSOC_TYPE_SUBMISSION);
        }

        $this->setupTemplate($request);
    }

    public function authorize($request, &$args, $roleAssignments)
    {
        $router = $request->getRouter();
        $op = $router->getRequestedOp($request);

        if ($op === 'diagnostic') {
            return parent::authorize($request, $args, $roleAssignments);
        }

        // API token authentication for createGalley (article galleys)
        if ($op === 'createGalley') {
            $apiToken = $request->getUserVar('apiToken');
            if ($apiToken) {
                $userDao = DAORegistry::getDAO('UserDAO');
                $user = $userDao->getBySetting('apiKey', $apiToken);
                if ($user && $user->getData('apiKeyEnabled')) {
                    Validation::registerUserSession($user, $request);
                }
            }
        }

        // Issue galley operations - use JWT token authentication (same as OJS REST API)
        $issueGalleyOps = ['createIssueGalley', 'getIssueGalley', 'deleteIssueGalley', 'listIssueGalleys'];
        if (in_array($op, $issueGalleyOps)) {
            $apiToken = $request->getUserVar('apiToken');

            if ($apiToken) {
                // Try JWT token decoding first (OJS 3.4+ style)
                $user = $this->getUserFromJwtToken($apiToken);

                // Fall back to raw API key lookup
                if (!$user) {
                    $userDao = DAORegistry::getDAO('UserDAO');
                    $user = $userDao->getBySetting('apiKey', $apiToken);
                }

                if ($user) {
                    Validation::registerUserSession($user, $request);

                    // For issue galley ops, use context access policy instead of workflow stage
                    $this->addPolicy(new ContextAccessPolicy($request, $roleAssignments));
                    return parent::authorize($request, $args, $roleAssignments);
                }
            }

            // Fall back to session-based context authorization for issue galleys
            $this->addPolicy(new ContextAccessPolicy($request, $roleAssignments));
            return parent::authorize($request, $args, $roleAssignments);
        }

        $this->addPolicy(new WorkflowStageAccessPolicy($request, $args, $roleAssignments, 'submissionId', (int)$request->getUserVar('stageId')));
        return parent::authorize($request, $args, $roleAssignments);
    }

    public function getPlugin()
    {
        return $this->plugin;
    }

    private function getGenreId($request, $extension)
    {
        $genreId = null;
        $journal = $request->getJournal();
        $genreDao = DAORegistry::getDAO('GenreDAO');
        $genres = $genreDao->getByDependenceAndContextId(true, $journal->getId());

        while ($candidateGenre = $genres->next()) {
            if ($extension) {
                if ($candidateGenre->getKey() == 'IMAGE') {
                    $genreId = $candidateGenre->getId();
                    break;
                }
            } else {
                if ($candidateGenre->getKey() == 'MULTIMEDIA') {
                    $genreId = $candidateGenre->getId();
                    break;
                }
            }
        }
        return $genreId;
    }

    public function convertWordToXml($args, $request)
    {
        $submissionFileId = (int)$request->getUserVar('submissionFileId');
        $submissionId = (int)$request->getUserVar('submissionId');
        $stageId = (int)$request->getUserVar('stageId');

        $submissionFile = Repo::submissionFile()->get($submissionFileId);

        if (!$submissionFile) {
            return new JSONMessage(false, __('plugins.generic.xmlEditor.conversion.error'));
        }

        $submission = $this->getAuthorizedContextObject(ASSOC_TYPE_SUBMISSION);
        $context = $request->getContext();

        $mimeType = $submissionFile->getData('mimetype');
        if ($mimeType !== 'application/vnd.openxmlformats-officedocument.wordprocessingml.document') {
            return new JSONMessage(false, __('plugins.generic.xmlEditor.conversion.error'));
        }

        try {
            $fileManager = new PrivateFileManager();
            $filePath = $fileManager->getBasePath() . '/' . $submissionFile->getData('path');

            $docxArchive = new DOCXArchive($filePath);
            $jatsDocument = new Document($docxArchive);
            $jatsXML = $jatsDocument->saveXML();

            $tmpfname = tempnam(sys_get_temp_dir(), 'xmleditor');
            file_put_contents($tmpfname, $jatsXML);

            $submissionDir = Repo::submissionFile()->getSubmissionDir($context->getData('id'), $submissionId);
            $newFileId = app()->get('file')->add(
                $tmpfname,
                $submissionDir . DIRECTORY_SEPARATOR . uniqid() . '.xml'
            );

            $newName = [];
            $existingNames = $submissionFile->getData('name');
            if (!empty($existingNames)) {
                foreach ($existingNames as $localeKey => $name) {
                    $newName[$localeKey] = pathinfo($name, PATHINFO_FILENAME) . '.xml';
                }
            } else {
                $formLocales = $context->getSupportedFormLocales();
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
                'submissionId' => $submissionId,
            ]);

            $newSubmissionFile = Repo::submissionFile()->add($newSubmissionFile);
            unlink($tmpfname);

            $mediaData = $docxArchive->getMediaFilesContent();
            if (!empty($mediaData)) {
                foreach ($mediaData as $originalName => $singleData) {
                    $this->attachImageFile($request, $submission, $newSubmissionFile, $fileManager, $originalName, $singleData);
                }
            }

            return new JSONMessage(true, [
                'submissionId' => $submissionId,
                'fileId' => $newSubmissionFile->getData('fileId'),
                'fileStage' => $newSubmissionFile->getData('fileStage'),
            ]);

        } catch (\Exception $e) {
            error_log('XML Editor conversion error: ' . $e->getMessage());
            return new JSONMessage(false, __('plugins.generic.xmlEditor.conversion.error'));
        }
    }

    private function attachImageFile($request, $submission, $newSubmissionFile, $fileManager, $originalName, $singleData)
    {
        $tmpfnameSuppl = tempnam(sys_get_temp_dir(), 'xmleditor');
        file_put_contents($tmpfnameSuppl, $singleData);
        $mimeType = mime_content_type($tmpfnameSuppl);

        $genreDao = DAORegistry::getDAO('GenreDAO');
        $genres = $genreDao->getByDependenceAndContextId(true, $request->getContext()->getId());
        $supplGenreId = null;
        while ($genre = $genres->next()) {
            if (($mimeType == "image/png" || $mimeType == "image/jpeg") && $genre->getKey() == "IMAGE") {
                $supplGenreId = $genre->getId();
                break;
            }
        }

        if (!$supplGenreId) {
            unlink($tmpfnameSuppl);
            return;
        }

        $submissionDir = Repo::submissionFile()->getSubmissionDir($submission->getData('contextId'), $submission->getId());
        $newFileId = app()->get('file')->add(
            $tmpfnameSuppl,
            $submissionDir . '/' . uniqid() . '.' . $fileManager->parseFileExtension($originalName)
        );

        $imageName = !empty($originalName) ? basename($originalName) : 'image_' . date('YmdHis') . '.' . $fileManager->parseFileExtension($originalName);
        $newSupplementaryFile = Repo::submissionFile()->newDataObject([
            'fileId' => $newFileId,
            'assocId' => $newSubmissionFile->getId(),
            'assocType' => ASSOC_TYPE_SUBMISSION_FILE,
            'fileStage' => SubmissionFile::SUBMISSION_FILE_DEPENDENT,
            'submissionId' => $submission->getId(),
            'genreId' => $supplGenreId,
            'name' => array_fill_keys(array_keys($newSubmissionFile->getData('name')), $imageName)
        ]);

        Repo::submissionFile()->add($newSupplementaryFile);
        unlink($tmpfnameSuppl);
    }

    public function diagnostic($args, $request)
    {
        $stageId = (int)$request->getUserVar('stageId');
        $submissionFileId = (int)$request->getUserVar('submissionFileId');
        $submissionId = (int)$request->getUserVar('submissionId');

        $html = '<!DOCTYPE html>
<html>
<head>
    <title>OJS XML Editor Diagnostic</title>
    <style>
        body { font-family: monospace; padding: 20px; background: #f5f5f5; }
        .section { background: white; padding: 15px; margin: 10px 0; border-radius: 5px; border: 1px solid #ddd; }
        .success { color: green; }
        .error { color: red; }
        .warning { color: orange; }
        pre { background: #f0f0f0; padding: 10px; overflow-x: auto; }
    </style>
</head>
<body>
    <h1>OJS XML Editor Diagnostic</h1>

    <div class="section">
        <h2>1. URL Parameters</h2>';

        if ($submissionId && $stageId && $submissionFileId) {
            $html .= '<div class="success">✓ All required parameters present:</div>
                <pre>submissionId: ' . $submissionId . '
submissionFileId: ' . $submissionFileId . '
stageId: ' . $stageId . '</pre>';
        } else {
            $html .= '<div class="error">✗ Missing required parameters</div>
                <pre>submissionId: ' . ($submissionId ?: 'MISSING') . '
submissionFileId: ' . ($submissionFileId ?: 'MISSING') . '
stageId: ' . ($stageId ?: 'MISSING') . '</pre>';
        }

        $html .= '</div>

    <div class="section">
        <h2>2. Authentication Status</h2>';

        $user = $request->getUser();
        if ($user) {
            $html .= '<div class="success">✓ User logged in: ' . htmlspecialchars($user->getUsername()) . '</div>
                <div>User ID: ' . $user->getId() . '</div>';
        } else {
            $html .= '<div class="error">✗ Not logged in</div>
                <p><a href="' . $request->url(null, 'login') . '">Please log in</a></p>';
        }

        $html .= '</div>

    <div class="section">
        <h2>3. Submission File Check</h2>';

        if ($submissionFileId) {
            $submissionFile = Repo::submissionFile()->get($submissionFileId);
            if ($submissionFile) {
                $html .= '<div class="success">✓ Submission file found</div>
                    <pre>File ID: ' . $submissionFile->getId() . '
File Name: ' . $submissionFile->getLocalizedData('name') . '
MIME Type: ' . $submissionFile->getData('mimetype') . '</pre>';
            } else {
                $html .= '<div class="error">✗ Submission file not found (ID: ' . $submissionFileId . ')</div>';
            }
        } else {
            $html .= '<div class="warning">⚠ No submission file ID provided</div>';
        }

        $html .= '</div>
</body>
</html>';

        echo $html;
        exit;
    }

    public function createGalley($args, $request)
    {
        if ($_SERVER["REQUEST_METHOD"] !== "POST") {
            return new JSONMessage(false, 'Only POST requests are accepted');
        }

        $context = $request->getContext();
        $submission = $this->getAuthorizedContextObject(ASSOC_TYPE_SUBMISSION);
        $stageId = (int)$request->getUserVar('stageId');

        if ($stageId !== WORKFLOW_STAGE_ID_PRODUCTION) {
            return new JSONMessage(false, 'Galley creation is only allowed in production stage');
        }

        $postData = file_get_contents('php://input');
        if (empty($postData)) {
            return new JSONMessage(false, 'Empty request body');
        }

        $data = json_decode($postData, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return new JSONMessage(false, 'Invalid JSON: ' . json_last_error_msg());
        }

        if (empty($data['jatsXml'])) {
            return new JSONMessage(false, 'Missing required field: jatsXml');
        }

        $jatsXml = $data['jatsXml'];
        $images = $data['images'] ?? [];
        $label = $data['label'] ?? 'XML';
        $locale = $data['locale'] ?? $submission->getData('locale');

        $publicationId = $data['publicationId'] ?? null;
        if ($publicationId) {
            $publication = Repo::publication()->get($publicationId);
            if (!$publication || $publication->getData('submissionId') != $submission->getId()) {
                return new JSONMessage(false, 'Invalid publication ID');
            }
        } else {
            $publication = $submission->getCurrentPublication();
        }

        if (!$publication) {
            return new JSONMessage(false, 'No publication found for this submission');
        }

        if ($publication->getData('status') == STATUS_PUBLISHED) {
            return new JSONMessage(false, 'Cannot add galley to a published publication. Please create a new version first.');
        }

        try {
            $formLocales = $context->getSupportedFormLocales();
            $submissionDir = Repo::submissionFile()->getSubmissionDir(
                $context->getData('id'),
                $submission->getData('id')
            );

            $tmpXmlFile = tempnam(sys_get_temp_dir(), 'jats_galley_');
            file_put_contents($tmpXmlFile, $jatsXml);

            $xmlFileId = app()->get('file')->add(
                $tmpXmlFile,
                $submissionDir . '/' . uniqid() . '.xml'
            );
            unlink($tmpXmlFile);

            $xmlGenreId = $this->getXmlGenreId($request);
            if (!$xmlGenreId) {
                $genreDao = DAORegistry::getDAO('GenreDAO');
                $genres = $genreDao->getByContextId($context->getId());
                $firstGenre = $genres->next();
                $xmlGenreId = $firstGenre ? $firstGenre->getId() : null;
            }

            $xmlFileName = 'article_' . $submission->getId() . '.xml';
            $xmlSubmissionFile = Repo::submissionFile()->newDataObject([
                'fileId' => $xmlFileId,
                'submissionId' => $submission->getId(),
                'fileStage' => SubmissionFile::SUBMISSION_FILE_PRODUCTION_READY,
                'genreId' => $xmlGenreId,
                'name' => array_fill_keys($formLocales, $xmlFileName),
                'mimetype' => 'text/xml',
                'uploaderUserId' => $request->getUser()->getId(),
            ]);

            $xmlSubmissionFile = Repo::submissionFile()->add($xmlSubmissionFile);

            $dependentFiles = [];
            foreach ($images as $image) {
                if (empty($image['filename']) || empty($image['data'])) {
                    continue;
                }

                $imageData = preg_replace('#^data:[^;]+;base64,#i', '', $image['data']);
                $imageBinary = base64_decode($imageData);

                if ($imageBinary === false) {
                    error_log("Failed to decode base64 for image: " . $image['filename']);
                    continue;
                }

                $tmpImageFile = tempnam(sys_get_temp_dir(), 'jats_img_');
                file_put_contents($tmpImageFile, $imageBinary);

                $mimeType = $image['mimeType'] ?? mime_content_type($tmpImageFile);

                $fileManager = new FileManager();
                $extension = $fileManager->parseFileExtension($image['filename']);

                $imageFileId = app()->get('file')->add(
                    $tmpImageFile,
                    $submissionDir . '/' . uniqid() . '.' . $extension
                );
                unlink($tmpImageFile);

                $imageGenreId = $this->getGenreId($request, $extension);
                if (!$imageGenreId) {
                    error_log("No genre found for image: " . $image['filename']);
                    continue;
                }

                $depSubmissionFile = Repo::submissionFile()->newDataObject([
                    'fileId' => $imageFileId,
                    'submissionId' => $submission->getId(),
                    'fileStage' => SubmissionFile::SUBMISSION_FILE_DEPENDENT,
                    'assocType' => ASSOC_TYPE_SUBMISSION_FILE,
                    'assocId' => $xmlSubmissionFile->getId(),
                    'genreId' => $imageGenreId,
                    'name' => array_fill_keys($formLocales, $image['filename']),
                    'mimetype' => $mimeType,
                    'uploaderUserId' => $request->getUser()->getId(),
                ]);

                $depSubmissionFile = Repo::submissionFile()->add($depSubmissionFile);

                $dependentFiles[] = [
                    'filename' => $image['filename'],
                    'submissionFileId' => $depSubmissionFile->getId(),
                ];
            }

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

            $notificationMgr = new NotificationManager();
            $notificationMgr->createTrivialNotification(
                $request->getUser()->getId(),
                NOTIFICATION_TYPE_SUCCESS,
                ['contents' => __('plugins.generic.xmlEditor.galley.created')]
            );

            return new JSONMessage(true, [
                'success' => true,
                'galleyId' => $galleyId,
                'submissionFileId' => $xmlSubmissionFile->getId(),
                'dependentFiles' => $dependentFiles,
                'message' => 'Galley created successfully'
            ]);

        } catch (\Exception $e) {
            error_log('XML Editor createGalley error: ' . $e->getMessage());
            return new JSONMessage(false, 'Error creating galley: ' . $e->getMessage());
        }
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

    /**
     * Decode JWT token and get user
     * Uses the same approach as OJS REST API authentication
     */
    private function getUserFromJwtToken(string $jwt): ?\PKP\user\User
    {
        $secret = Config::getVar('security', 'api_key_secret', '');
        if (!$secret) {
            return null;
        }

        try {
            $decoded = \Firebase\JWT\JWT::decode($jwt, new \Firebase\JWT\Key($secret, 'HS256'));

            $apiKey = $decoded;

            // Handle compatibility with old API keys that might be double-encoded
            if (is_string($apiKey) && substr($apiKey, 0, 2) === '""') {
                $apiKey = json_decode($apiKey);
            }

            if (!$apiKey) {
                return null;
            }

            $userDao = DAORegistry::getDAO('UserDAO');
            $user = $userDao->getBySetting('apiKey', $apiKey);

            if ($user && $user->getData('apiKeyEnabled')) {
                return $user;
            }

            return null;
        } catch (\Firebase\JWT\ExpiredException $e) {
            return null;
        } catch (\Firebase\JWT\SignatureInvalidException $e) {
            return null;
        } catch (\Exception $e) {
            return null;
        }
    }

    // ============================================================================
    // Issue Galley Methods
    // ============================================================================

    /**
     * Create an issue galley
     * POST xmlEditor/createIssueGalley?issueId=X&apiToken=Y
     */
    public function createIssueGalley(array $args, \PKP\core\PKPRequest $request): JSONMessage
    {
        $context = $request->getContext();
        $contextId = $context->getId();

        // Get JSON input
        $jsonInput = file_get_contents('php://input');
        $data = json_decode($jsonInput, true);

        if (!$data) {
            return new JSONMessage(false, ['error' => 'Invalid JSON input']);
        }

        $issueId = isset($data['issueId']) ? (int)$data['issueId'] : (int)$request->getUserVar('issueId');
        $label = $data['label'] ?? 'XML';
        $locale = $data['locale'] ?? $context->getPrimaryLocale();
        $jatsXml = $data['jatsXml'] ?? null;
        $fileData = $data['file'] ?? null;

        if (!$issueId) {
            return new JSONMessage(false, ['error' => 'issueId is required']);
        }

        // Validate issue exists and belongs to this journal
        $issueDao = DAORegistry::getDAO('IssueDAO');
        $issue = $issueDao->getById($issueId, $contextId);

        if (!$issue) {
            return new JSONMessage(false, ['error' => 'Issue not found']);
        }

        // Create issue file
        $issueFileManager = new IssueFileManager($issueId);
        $issueFileDao = DAORegistry::getDAO('IssueFileDAO');
        $issueGalleyDao = DAORegistry::getDAO('IssueGalleyDAO');

        // Determine file content and type
        $fileContent = null;
        $mimeType = 'text/xml';
        $originalFilename = 'issue-galley.xml';

        if ($jatsXml) {
            $fileContent = $jatsXml;
            $mimeType = 'text/xml';
            $originalFilename = 'issue-galley.xml';
        } elseif ($fileData && isset($fileData['content'])) {
            $fileContent = base64_decode($fileData['content']);
            $mimeType = $fileData['mimeType'] ?? 'application/octet-stream';
            $originalFilename = $fileData['filename'] ?? 'issue-galley';
        }

        if (!$fileContent) {
            return new JSONMessage(false, ['error' => 'No file content provided (jatsXml or file required)']);
        }

        // Create temporary file
        $tempFile = tempnam(sys_get_temp_dir(), 'issuegalley_');
        file_put_contents($tempFile, $fileContent);

        // Generate unique filename with extension upfront
        $extension = pathinfo($originalFilename, PATHINFO_EXTENSION) ?: 'xml';
        $uniqueId = uniqid('', true);
        $tempStoredFilename = $uniqueId . '.' . $extension;

        // Create IssueFile
        $issueFile = new IssueFile();
        $issueFile->setIssueId($issueId);
        $issueFile->setData('serverFileName', $tempStoredFilename);
        $issueFile->setData('fileType', $mimeType);
        $issueFile->setData('fileSize', strlen($fileContent));
        $issueFile->setContentType(IssueFile::ISSUE_FILE_PUBLIC);
        $issueFile->setData('originalFileName', $originalFilename);
        $issueFile->setData('dateUploaded', Core::getCurrentDate());
        $issueFile->setData('dateModified', Core::getCurrentDate());

        // Insert file record to get ID
        $issueFileId = $issueFileDao->insertObject($issueFile);

        // Update filename to use the actual file ID
        $storedFilename = $issueFileId . '.' . $extension;
        $issueFile->setData('serverFileName', $storedFilename);
        $issueFileDao->updateObject($issueFile);

        // Copy to issue files directory
        $contentTypePath = $issueFileManager->contentTypeToPath(IssueFile::ISSUE_FILE_PUBLIC);
        $destPath = $issueFileManager->getFilesDir() . $contentTypePath . '/' . $storedFilename;
        $destDir = dirname($destPath);
        if (!file_exists($destDir)) {
            mkdir($destDir, 0777, true);
        }
        copy($tempFile, $destPath);
        unlink($tempFile);

        // Create IssueGalley
        $issueGalley = new IssueGalley();
        $issueGalley->setData('issueId', $issueId);
        $issueGalley->setFileId($issueFileId);
        $issueGalley->setLabel($label);
        $issueGalley->setLocale($locale);
        $issueGalley->setSequence($issueGalleyDao->getNextGalleySequence($issueId));

        $galleyId = $issueGalleyDao->insertObject($issueGalley);

        return new JSONMessage(true, [
            'success' => true,
            'galleyId' => $galleyId,
            'fileId' => $issueFileId,
            'label' => $label,
            'locale' => $locale
        ]);
    }

    /**
     * Get issue galley content
     * GET xmlEditor/getIssueGalley?issueId=X&galleyId=Y
     */
    public function getIssueGalley(array $args, \PKP\core\PKPRequest $request): JSONMessage
    {
        $context = $request->getContext();
        $contextId = $context->getId();

        $issueId = (int)$request->getUserVar('issueId');
        $galleyId = (int)$request->getUserVar('galleyId');

        if (!$issueId || !$galleyId) {
            return new JSONMessage(false, ['error' => 'issueId and galleyId are required']);
        }

        // Validate issue
        $issueDao = DAORegistry::getDAO('IssueDAO');
        $issue = $issueDao->getById($issueId, $contextId);

        if (!$issue) {
            return new JSONMessage(false, ['error' => 'Issue not found']);
        }

        // Get galley
        $issueGalleyDao = DAORegistry::getDAO('IssueGalleyDAO');
        $galley = $issueGalleyDao->getById($galleyId, $issueId);

        if (!$galley) {
            return new JSONMessage(false, ['error' => 'Galley not found']);
        }

        // Get file content
        $issueFileManager = new IssueFileManager($issueId);
        $issueFileDao = DAORegistry::getDAO('IssueFileDAO');
        $issueFile = $issueFileDao->getById($galley->getFileId());

        if (!$issueFile) {
            return new JSONMessage(false, ['error' => 'File not found']);
        }

        $contentTypePath = $issueFileManager->contentTypeToPath(IssueFile::ISSUE_FILE_PUBLIC);
        $filePath = $issueFileManager->getFilesDir() . $contentTypePath . '/' . $issueFile->getData('serverFileName');

        if (!file_exists($filePath)) {
            return new JSONMessage(false, ['error' => 'File not found on disk']);
        }

        $content = file_get_contents($filePath);

        return new JSONMessage(true, [
            'success' => true,
            'galleyId' => $galleyId,
            'fileId' => $issueFile->getId(),
            'label' => $galley->getLabel(),
            'locale' => $galley->getLocale(),
            'mimeType' => $issueFile->getData('fileType'),
            'content' => $content
        ]);
    }

    /**
     * Delete an issue galley
     * POST xmlEditor/deleteIssueGalley?issueId=X&galleyId=Y
     */
    public function deleteIssueGalley(array $args, \PKP\core\PKPRequest $request): JSONMessage
    {
        $context = $request->getContext();
        $contextId = $context->getId();

        $issueId = (int)$request->getUserVar('issueId');
        $galleyId = (int)$request->getUserVar('galleyId');

        if (!$issueId || !$galleyId) {
            return new JSONMessage(false, ['error' => 'issueId and galleyId are required']);
        }

        // Validate issue
        $issueDao = DAORegistry::getDAO('IssueDAO');
        $issue = $issueDao->getById($issueId, $contextId);

        if (!$issue) {
            return new JSONMessage(false, ['error' => 'Issue not found']);
        }

        // Get and delete galley
        $issueGalleyDao = DAORegistry::getDAO('IssueGalleyDAO');
        $galley = $issueGalleyDao->getById($galleyId, $issueId);

        if (!$galley) {
            return new JSONMessage(false, ['error' => 'Galley not found']);
        }

        // Delete file
        $issueFileManager = new IssueFileManager($issueId);
        $issueFileManager->deleteById($galley->getFileId());

        // Delete galley record
        $issueGalleyDao->deleteObject($galley);

        return new JSONMessage(true, [
            'success' => true,
            'deleted' => true
        ]);
    }

    /**
     * List all galleys for an issue
     * GET xmlEditor/listIssueGalleys?issueId=X
     */
    public function listIssueGalleys(array $args, \PKP\core\PKPRequest $request): JSONMessage
    {
        $context = $request->getContext();
        $contextId = $context->getId();

        $issueId = (int)$request->getUserVar('issueId');

        if (!$issueId) {
            return new JSONMessage(false, ['error' => 'issueId is required']);
        }

        // Validate issue
        $issueDao = DAORegistry::getDAO('IssueDAO');
        $issue = $issueDao->getById($issueId, $contextId);

        if (!$issue) {
            return new JSONMessage(false, ['error' => 'Issue not found']);
        }

        // Get galleys
        $issueGalleyDao = DAORegistry::getDAO('IssueGalleyDAO');
        $galleysIterator = $issueGalleyDao->getByIssueId($issueId);

        $galleys = [];
        while ($galley = $galleysIterator->next()) {
            $galleys[] = [
                'id' => $galley->getId(),
                'issueId' => $galley->getData('issueId'),
                'fileId' => $galley->getFileId(),
                'label' => $galley->getLabel(),
                'locale' => $galley->getLocale(),
                'sequence' => $galley->getSequence(),
                'urlPath' => $galley->getData('urlPath')
            ];
        }

        return new JSONMessage(true, [
            'success' => true,
            'galleys' => $galleys
        ]);
    }
}

if (!PKP_STRICT_MODE) {
    class_alias('\APP\plugins\generic\xmlEditor\controllers\XmlEditorHandler', '\XmlEditorHandler');
}
