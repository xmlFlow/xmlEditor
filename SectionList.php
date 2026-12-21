<?php

/**
 * @file plugins/generic/xmlEditor/SectionList.php
 *
 * @class SectionList
 *
 * @brief Pure helpers for GET sections: the row answered per section and its
 * order.
 *
 * Kept free of PKP classes so it is testable without an OJS bootstrap.
 */

namespace APP\plugins\generic\xmlEditor;

final class SectionList
{
    /**
     * One section as pubReady reads it. Locale maps are objects so an empty one
     * encodes as {} and never as [].
     *
     * @param mixed $title locale => title, as getData('title') returns it
     * @param mixed $abbrev locale => abbreviation
     */
    public static function row(mixed $id, mixed $title, mixed $abbrev, mixed $inactive, mixed $seq): array
    {
        return [
            'id' => (int) $id,
            'title' => self::localeMap($title),
            'abbrev' => self::localeMap($abbrev),
            'inactive' => (bool) $inactive,
            // sections.seq is a float column; keep fractions an editor may have left.
            'seq' => (float) $seq,
        ];
    }

    /** Rows by seq, then id, so equal seq values still answer one stable order. */
    public static function ordered(array $rows): array
    {
        usort($rows, fn (array $a, array $b): int => [$a['seq'], $a['id']] <=> [$b['seq'], $b['id']]);
        return array_values($rows);
    }

    private static function localeMap(mixed $value): object
    {
        $map = [];
        if (is_array($value)) {
            foreach ($value as $locale => $text) {
                if (is_string($locale) && is_string($text) && $text !== '') {
                    $map[$locale] = $text;
                }
            }
        }
        return (object) $map;
    }
}
