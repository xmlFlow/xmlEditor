<?php

/**
 * @file classes/LocaleFilterService.php
 *
 * Copyright (c) 2024 xmlFlow
 * Distributed under the GNU GPL v3.
 *
 * @class LocaleFilterService
 * @brief Service class for filtering and validating locales against journal-supported locales.
 *
 * This service ensures that metadata sent to OJS only contains locales that the journal
 * supports, preventing "This language is not accepted" validation errors.
 */

namespace APP\plugins\generic\xmlEditor;

class LocaleFilterService
{
    /**
     * Filter localized metadata to only include supported locales.
     *
     * @param array $localizedData Associative array keyed by locale (e.g., ['en_US' => 'Title', 'de_DE' => 'Titel'])
     * @param array $supportedLocales Array of supported locale codes
     * @return array Filtered array containing only supported locales
     */
    public function filterLocalizedData(array $localizedData, array $supportedLocales): array
    {
        if (empty($localizedData) || empty($supportedLocales)) {
            return $localizedData;
        }

        return array_intersect_key($localizedData, array_flip($supportedLocales));
    }

    /**
     * Filter publication metadata to only include supported locales.
     *
     * @param array $metadata Publication metadata that may contain localized fields
     * @param array $supportedLocales Array of supported locale codes
     * @param array $localizedFields List of field names that contain localized data
     * @return array Filtered metadata
     */
    public function filterPublicationMetadata(
        array $metadata,
        array $supportedLocales,
        array $localizedFields = ['title', 'abstract', 'subtitle', 'coverage', 'discipline', 'keywords', 'subjects', 'agencies', 'type', 'rights', 'source', 'copyrightHolder']
    ): array {
        $filteredMetadata = $metadata;

        foreach ($localizedFields as $field) {
            if (isset($filteredMetadata[$field]) && is_array($filteredMetadata[$field])) {
                $filteredMetadata[$field] = $this->filterLocalizedData(
                    $filteredMetadata[$field],
                    $supportedLocales
                );
            }
        }

        return $filteredMetadata;
    }

    /**
     * Validate that a locale is supported by the journal.
     *
     * @param string $locale The locale to validate
     * @param array $supportedLocales Array of supported locale codes
     * @return bool True if locale is supported
     */
    public function isLocaleSupported(string $locale, array $supportedLocales): bool
    {
        return in_array($locale, $supportedLocales, true);
    }

    /**
     * Get unsupported locales from the provided data.
     *
     * @param array $localizedData Associative array keyed by locale
     * @param array $supportedLocales Array of supported locale codes
     * @return array Array of unsupported locale codes found in the data
     */
    public function getUnsupportedLocales(array $localizedData, array $supportedLocales): array
    {
        $providedLocales = array_keys($localizedData);
        return array_diff($providedLocales, $supportedLocales);
    }

    /**
     * Get supported submission locales from a journal context.
     *
     * @param object $context The journal context object
     * @return array Array of supported submission locale codes
     */
    public function getSupportedSubmissionLocales($context): array
    {
        $locales = $context->getSupportedSubmissionLocales();
        return is_array($locales) ? $locales : [];
    }

    /**
     * Get supported form locales from a journal context.
     *
     * @param object $context The journal context object
     * @return array Array of supported form locale codes
     */
    public function getSupportedFormLocales($context): array
    {
        $locales = $context->getSupportedFormLocales();
        return is_array($locales) ? $locales : [];
    }

    /**
     * Get all supported locales from a journal context (union of all locale types).
     *
     * @param object $context The journal context object
     * @return array Array of all supported locale codes
     */
    public function getAllSupportedLocales($context): array
    {
        $locales = array_merge(
            $context->getSupportedLocales() ?? [],
            $context->getSupportedFormLocales() ?? [],
            $context->getSupportedSubmissionLocales() ?? []
        );

        return array_unique($locales);
    }

    /**
     * Create a validation report for localized metadata.
     *
     * @param array $metadata Metadata to validate
     * @param array $supportedLocales Array of supported locale codes
     * @param array $localizedFields List of field names to check
     * @return array Validation report with details about each field
     */
    public function validateMetadata(
        array $metadata,
        array $supportedLocales,
        array $localizedFields = ['title', 'abstract', 'subtitle']
    ): array {
        $report = [
            'valid' => true,
            'supportedLocales' => $supportedLocales,
            'fields' => [],
            'unsupportedLocalesFound' => [],
        ];

        foreach ($localizedFields as $field) {
            if (!isset($metadata[$field]) || !is_array($metadata[$field])) {
                continue;
            }

            $unsupported = $this->getUnsupportedLocales($metadata[$field], $supportedLocales);

            $report['fields'][$field] = [
                'providedLocales' => array_keys($metadata[$field]),
                'unsupportedLocales' => $unsupported,
                'valid' => empty($unsupported),
            ];

            if (!empty($unsupported)) {
                $report['valid'] = false;
                $report['unsupportedLocalesFound'] = array_unique(
                    array_merge($report['unsupportedLocalesFound'], $unsupported)
                );
            }
        }

        return $report;
    }

    /**
     * Map a locale to the closest supported locale if not directly supported.
     *
     * For example, if 'de_DE' is not supported but 'de' or 'de_AT' is, use that.
     *
     * @param string $locale The locale to map
     * @param array $supportedLocales Array of supported locale codes
     * @return string|null The mapped locale or null if no mapping possible
     */
    public function mapToSupportedLocale(string $locale, array $supportedLocales): ?string
    {
        // Direct match
        if (in_array($locale, $supportedLocales, true)) {
            return $locale;
        }

        // Try to match by language code (first part before underscore)
        $languageCode = explode('_', $locale)[0];

        foreach ($supportedLocales as $supportedLocale) {
            if (strpos($supportedLocale, $languageCode . '_') === 0) {
                return $supportedLocale;
            }
        }

        return null;
    }

    /**
     * Remap localized data to supported locales where possible.
     *
     * This tries to preserve data by mapping unsupported locales to supported ones
     * with the same language code.
     *
     * @param array $localizedData Associative array keyed by locale
     * @param array $supportedLocales Array of supported locale codes
     * @return array Remapped data with supported locales
     */
    public function remapToSupportedLocales(array $localizedData, array $supportedLocales): array
    {
        $remapped = [];

        foreach ($localizedData as $locale => $value) {
            $mappedLocale = $this->mapToSupportedLocale($locale, $supportedLocales);

            if ($mappedLocale !== null) {
                // Only set if not already set (prefer direct matches)
                if (!isset($remapped[$mappedLocale])) {
                    $remapped[$mappedLocale] = $value;
                }
            }
        }

        return $remapped;
    }
}

if (!defined('PKP_STRICT_MODE') || !PKP_STRICT_MODE) {
    class_alias('\APP\plugins\generic\xmlEditor\LocaleFilterService', '\LocaleFilterService');
}
