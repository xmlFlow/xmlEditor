<?php

/**
 * @file classes/PubReadySchemaMigration.inc.php
 *
 * Copyright (c) 2003-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class PubReadySchemaMigration
 * @brief Carry settings across the xmlEditor -> pubReady rename.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Capsule\Manager as Capsule;

class PubReadySchemaMigration extends Migration
{
    /** Plugin name before the rename (lazy-load plugins key off the lowercased class name). */
    private const LEGACY_PLUGIN_NAME = 'xmleditorplugin';

    /** Plugin name after the rename. */
    private const CURRENT_PLUGIN_NAME = 'pubreadyplugin';

    /**
     * Re-key existing plugin settings onto the new plugin name.
     *
     * LazyLoadPlugin::getName() returns strtolower(get_class($this)), so renaming
     * the plugin class also changes the plugin_settings.plugin_name key that every
     * saved setting lives under. Without this step each journal's configuration
     * would be orphaned and the plugin would revert to disabled on upgrade.
     */
    public function up()
    {
        // If the new name already has rows, a previous run (or a fresh install)
        // already owns this key; re-keying would collide on the primary key.
        $alreadyMigrated = Capsule::table('plugin_settings')
            ->where('plugin_name', self::CURRENT_PLUGIN_NAME)
            ->exists();

        if ($alreadyMigrated) {
            return;
        }

        Capsule::table('plugin_settings')
            ->where('plugin_name', self::LEGACY_PLUGIN_NAME)
            ->update(['plugin_name' => self::CURRENT_PLUGIN_NAME]);
    }

    /**
     * Restore the pre-rename plugin name.
     */
    public function down()
    {
        $legacyPresent = Capsule::table('plugin_settings')
            ->where('plugin_name', self::LEGACY_PLUGIN_NAME)
            ->exists();

        if ($legacyPresent) {
            return;
        }

        Capsule::table('plugin_settings')
            ->where('plugin_name', self::CURRENT_PLUGIN_NAME)
            ->update(['plugin_name' => self::LEGACY_PLUGIN_NAME]);
    }
}
