<?php

/**
 * classes/SectionList.inc.php
 *
 * Pure helpers for GET sections: the row answered per section and its order.
 *
 * Kept free of PKP classes so it is testable without an OJS bootstrap. Written
 * for the PHP 7.3 that OJS 3.3 still supports.
 */

class SectionList
{
    /**
     * One section as pubReady reads it. Locale maps are objects so an empty one
     * encodes as {} and never as [].
     *
     * @param mixed $id
     * @param mixed $title locale => title, as getData('title') returns it
     * @param mixed $abbrev locale => abbreviation
     * @param mixed $inactive
     * @param mixed $seq
     * @return array
     */
    public static function row($id, $title, $abbrev, $inactive, $seq)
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

    /**
     * Rows by seq, then id, so equal seq values still answer one stable order.
     *
     * @param array $rows
     * @return array
     */
    public static function ordered(array $rows)
    {
        usort($rows, function ($a, $b) {
            return [$a['seq'], $a['id']] <=> [$b['seq'], $b['id']];
        });
        return array_values($rows);
    }

    /**
     * @param mixed $value
     * @return object
     */
    private static function localeMap($value)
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
