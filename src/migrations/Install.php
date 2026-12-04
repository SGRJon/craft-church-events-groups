<?php

namespace upskillpros\churchsync\migrations;

use craft\db\Migration;
use craft\db\Table;

/**
 * Creates the plugin's two tables. Runs once, on install.
 *
 * churchsync_links ties each synced Craft entry to the Planning Center record it
 * came from. It lives in a plugin table rather than a hidden "PCO ID" field so
 * church editors never see or accidentally edit it, and so a lookup by
 * Planning Center id is one indexed query instead of a custom-field search.
 *
 * churchsync_runs is a short history of sync runs, shown on the utility page.
 * It's runtime data, so it deliberately stays out of project config.
 *
 * churchsync_connection holds the one Planning Center connection, with both
 * tokens encrypted by the site's security key. Never project config: that's
 * committed to git and copied between environments.
 */
class Install extends Migration
{
    public const LINKS = '{{%churchsync_links}}';
    public const RUNS = '{{%churchsync_runs}}';
    public const CONNECTION = '{{%churchsync_connection}}';

    public function safeUp(): bool
    {
        $this->createTable(self::LINKS, [
            'id' => $this->primaryKey(),
            'entryId' => $this->integer()->notNull(),
            // "event" or "group"
            'pcoType' => $this->string(20)->notNull(),
            // Planning Center id, prefixed "sample:" for sample data so sample
            // entries can never collide with a real record's id later.
            'pcoKey' => $this->string(64)->notNull(),
            'pcoUpdatedAt' => $this->dateTime(),
            // Events only. Lets the sync tell "dropped out of Planning Center"
            // apart from "outside the days-ahead window" or "already happened".
            'startsAt' => $this->dateTime(),
            // True only when the sync itself disabled the entry. An entry a
            // person disabled by hand has this false, so the sync never
            // switches it back on behind their back.
            'disabledBySync' => $this->boolean()->notNull()->defaultValue(false),
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
        ]);
        $this->createIndex(null, self::LINKS, ['pcoType', 'pcoKey'], true);
        $this->createIndex(null, self::LINKS, ['entryId'], false);
        // Hard-deleting the entry removes its link, so the next sync recreates
        // it. Trashing (soft delete) keeps the link, and the sync respects that.
        $this->addForeignKey(null, self::LINKS, ['entryId'], Table::ELEMENTS, ['id'], 'CASCADE');

        $this->createTable(self::RUNS, [
            'id' => $this->primaryKey(),
            // "events", "groups" or "all"
            'scope' => $this->string(20)->notNull(),
            // "cp", "console" or "queue". Not named "trigger", which MySQL reserves.
            'source' => $this->string(20)->notNull(),
            'startedAt' => $this->dateTime()->notNull(),
            'finishedAt' => $this->dateTime(),
            'success' => $this->boolean()->notNull()->defaultValue(false),
            'created' => $this->integer()->notNull()->defaultValue(0),
            'updated' => $this->integer()->notNull()->defaultValue(0),
            'unchanged' => $this->integer()->notNull()->defaultValue(0),
            'disabled' => $this->integer()->notNull()->defaultValue(0),
            'message' => $this->text(),
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
        ]);
        $this->createIndex(null, self::RUNS, ['startedAt'], false);

        $this->createTable(self::CONNECTION, [
            'id' => $this->primaryKey(),
            'accessToken' => $this->text()->notNull(),
            'refreshToken' => $this->text()->notNull(),
            'expiresAt' => $this->dateTime()->notNull(),
            'scope' => $this->string(255),
            // Shown as "Connected to …". Taken from the id_token for display
            // only; nothing trusts it for access decisions.
            'organizationName' => $this->string(255),
            'connectedByUserId' => $this->integer(),
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
        ]);
        $this->addForeignKey(null, self::CONNECTION, ['connectedByUserId'], Table::USERS, ['id'], 'SET NULL');

        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists(self::LINKS);
        $this->dropTableIfExists(self::RUNS);
        $this->dropTableIfExists(self::CONNECTION);
        return true;
    }
}
