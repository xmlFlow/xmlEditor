<?php

namespace APP\plugins\generic\xmlEditor;

use APP\core\Application;
use PKP\db\DAORegistry;

class JournalMetadataService
{
    private XmlEditorPlugin $plugin;

    public function __construct(XmlEditorPlugin $plugin)
    {
        $this->plugin = $plugin;
    }

    public function syncMetadata(int $contextId): array
    {
        $journalDao = DAORegistry::getDAO('JournalDAO');
        $journal = $journalDao->getById($contextId);

        if (!$journal) {
            return ['success' => false, 'error' => 'Journal not found'];
        }

        $metadata = $this->extractJournalMetadata($journal);
        $metadata['syncedAt'] = date('Y-m-d H:i:s');
        $metadata['syncedTimestamp'] = time();

        $this->plugin->updateSetting($contextId, 'journalMetadata', json_encode($metadata));
        $this->plugin->updateSetting($contextId, 'lastSyncedAt', $metadata['syncedAt']);
        $this->plugin->updateSetting($contextId, 'lastSyncedTimestamp', $metadata['syncedTimestamp']);

        return [
            'success' => true,
            'metadata' => $metadata,
        ];
    }

    private function extractJournalMetadata($journal): array
    {
        $primaryLocale = $journal->getPrimaryLocale();
        $supportedLocales = $journal->getSupportedLocales();

        return [
            'id' => $journal->getId(),
            'urlPath' => $journal->getPath(),
            'slug' => $this->generateSlug($journal),
            'name' => $journal->getLocalizedName(),
            'names' => $this->getLocalizedValues($journal, 'name'),
            'abbreviation' => $journal->getLocalizedData('abbreviation'),
            'abbreviations' => $this->getLocalizedValues($journal, 'abbreviation'),
            'description' => $journal->getLocalizedData('description'),
            'descriptions' => $this->getLocalizedValues($journal, 'description'),
            'acronym' => $journal->getLocalizedData('acronym'),
            'acronyms' => $this->getLocalizedValues($journal, 'acronym'),
            'primaryLocale' => $primaryLocale,
            'supportedLocales' => $supportedLocales,
            'supportedFormLocales' => $journal->getSupportedFormLocales(),
            'supportedSubmissionLocales' => $journal->getSupportedSubmissionLocales(),
            'onlineIssn' => $journal->getData('onlineIssn'),
            'printIssn' => $journal->getData('printIssn'),
            'publisherInstitution' => $journal->getData('publisherInstitution'),
            'publisherUrl' => $journal->getData('publisherUrl'),
            'contactEmail' => $journal->getData('contactEmail'),
            'contactName' => $journal->getData('contactName'),
            'contactPhone' => $journal->getData('contactPhone'),
            'contactAffiliation' => $this->getLocalizedValues($journal, 'contactAffiliation'),
            'supportEmail' => $journal->getData('supportEmail'),
            'supportName' => $journal->getData('supportName'),
            'supportPhone' => $journal->getData('supportPhone'),
            'mailingAddress' => $journal->getData('mailingAddress'),
            'editorialTeam' => $this->getLocalizedValues($journal, 'editorialTeam'),
            'about' => $this->getLocalizedValues($journal, 'about'),
            'openAccessPolicy' => $this->getLocalizedValues($journal, 'openAccessPolicy'),
            'focusScopeDesc' => $this->getLocalizedValues($journal, 'focusScopeDesc'),
            'reviewPolicy' => $this->getLocalizedValues($journal, 'reviewPolicy'),
            'authorGuidelines' => $this->getLocalizedValues($journal, 'authorGuidelines'),
            'copyrightNotice' => $this->getLocalizedValues($journal, 'copyrightNotice'),
            'copyrightHolderType' => $journal->getData('copyrightHolderType'),
            'copyrightHolderOther' => $this->getLocalizedValues($journal, 'copyrightHolderOther'),
            'copyrightYearBasis' => $journal->getData('copyrightYearBasis'),
            'licenseUrl' => $journal->getData('licenseUrl'),
            'searchDescription' => $this->getLocalizedValues($journal, 'searchDescription'),
            'customHeaders' => $this->getLocalizedValues($journal, 'customHeaders'),
            'itemsPerPage' => $journal->getData('itemsPerPage'),
            'numPageLinks' => $journal->getData('numPageLinks'),
            'enableOai' => (bool) $journal->getData('enableOai'),
            'doiPrefix' => $journal->getData('doiPrefix'),
            'journalUrl' => $this->getJournalUrl($journal),
            'ojsUrl' => $this->getJournalUrl($journal),
            'ojsImportUrl' => $this->getJournalUrl($journal) . '/management/importexport',
            'ojsSubmissionsUrl' => $this->getJournalUrl($journal) . '/submissions',
            'ojsSettingsUrl' => $this->getJournalUrl($journal) . '/management/settings/context',
        ];
    }

    private function generateSlug($journal): string
    {
        $name = $journal->getLocalizedName();
        if (empty($name)) {
            return $journal->getPath();
        }

        $slug = strtolower($name);
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
        $slug = trim($slug, '-');

        return $slug ?: $journal->getPath();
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

    private function getJournalUrl($journal): string
    {
        $request = Application::get()->getRequest();
        $baseUrl = $request->getBaseUrl();
        return $baseUrl . '/' . $journal->getPath();
    }

    public function getStoredMetadata(int $contextId): ?array
    {
        $metadataJson = $this->plugin->getSetting($contextId, 'journalMetadata');
        if (empty($metadataJson)) {
            return null;
        }

        return json_decode($metadataJson, true);
    }

    public function getLastSyncedAt(int $contextId): ?string
    {
        return $this->plugin->getSetting($contextId, 'lastSyncedAt');
    }

    public function getLastSyncedTimestamp(int $contextId): ?int
    {
        $timestamp = $this->plugin->getSetting($contextId, 'lastSyncedTimestamp');
        return $timestamp ? (int) $timestamp : null;
    }

    public function needsSync(int $contextId, int $thresholdHours = 24): bool
    {
        $lastSync = $this->getLastSyncedTimestamp($contextId);
        if ($lastSync === null) {
            return true;
        }

        $thresholdSeconds = $thresholdHours * 3600;
        return (time() - $lastSync) > $thresholdSeconds;
    }

    public function getMetadataValue(int $contextId, string $key, $default = null)
    {
        $metadata = $this->getStoredMetadata($contextId);
        if ($metadata === null) {
            return $default;
        }

        return $metadata[$key] ?? $default;
    }

    public function getSyncStatus(int $contextId): array
    {
        $lastSyncedAt = $this->getLastSyncedAt($contextId);
        $lastSyncedTimestamp = $this->getLastSyncedTimestamp($contextId);
        $metadata = $this->getStoredMetadata($contextId);

        return [
            'isSynced' => $metadata !== null,
            'lastSyncedAt' => $lastSyncedAt,
            'lastSyncedTimestamp' => $lastSyncedTimestamp,
            'formattedDate' => $lastSyncedAt ? $this->formatSyncDate($lastSyncedAt) : null,
            'needsSync' => $this->needsSync($contextId),
        ];
    }

    private function formatSyncDate(string $dateStr): string
    {
        $timestamp = strtotime($dateStr);
        return date('M j, Y \a\t g:i A', $timestamp);
    }
}

if (!PKP_STRICT_MODE) {
    class_alias('\APP\plugins\generic\xmlEditor\JournalMetadataService', '\JournalMetadataService');
}
