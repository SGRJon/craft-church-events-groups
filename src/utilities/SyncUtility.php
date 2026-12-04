<?php

namespace upskillpros\churchsync\utilities;

use Craft;
use craft\base\Utility;
use craft\helpers\DateTimeHelper;
use upskillpros\churchsync\Plugin;
use upskillpros\churchsync\records\RunRecord;

/**
 * Utilities → Church Events & Groups Sync: setup, "Sync now", and recent run history.
 *
 * A utility rather than a top-level nav item, because church staff visit it
 * rarely. Access is Craft's per-utility permission, so an admin can let a
 * staff member press "Sync now" without giving them settings access.
 */
class SyncUtility extends Utility
{
    public static function id(): string
    {
        return 'church-events-groups';
    }

    public static function displayName(): string
    {
        return 'Church Events & Groups Sync';
    }

    public static function icon(): ?string
    {
        return 'calendar';
    }

    public static function contentHtml(): string
    {
        $plugin = Plugin::getInstance();

        return Craft::$app->getView()->renderTemplate('church-events-groups/_utility', [
            'isSetUp' => $plugin->getSetup()->isSetUp(),
            'connection' => $plugin->getConnection()->status(),
            'settings' => $plugin->getSettings(),
            'isAdmin' => Craft::$app->getUser()->getIsAdmin(),
            'allowAdminChanges' => Craft::$app->getConfig()->getGeneral()->allowAdminChanges,
            'runs' => array_map(fn(RunRecord $r) => [
                // Stored in UTC like every Craft date column. Converted here
                // because the Twig datetime filter reads a bare string as
                // site-local time and would show it hours off.
                'startedAt' => DateTimeHelper::toDateTime($r->startedAt),
                'finished' => $r->finishedAt !== null,
                'success' => (bool)$r->success,
                'source' => $r->source,
                'message' => $r->message,
            ], RunRecord::find()->orderBy(['id' => SORT_DESC])->limit(10)->all()),
        ]);
    }
}
