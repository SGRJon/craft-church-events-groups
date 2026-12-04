<?php

namespace upskillpros\churchsync\console\controllers;

use craft\console\Controller;
use craft\helpers\Console;
use upskillpros\churchsync\api\PlanningCenterException;
use upskillpros\churchsync\Plugin;
use yii\console\ExitCode;

/**
 * Syncs from Planning Center. Meant for an hourly cron job.
 *
 * Runs directly rather than pushing a queue job. On hosts without a queue
 * worker, Craft only processes the queue when someone opens the control
 * panel, so a queued cron sync could sit unrun all weekend. Cron already runs
 * in the background, so there's nothing to gain from the queue here.
 */
class SyncController extends Controller
{
    /** @var string What to sync: all, events or groups. */
    public string $only = 'all';

    /** @var bool Rewrite every entry, even unchanged ones. */
    public bool $force = false;

    public function options($actionID): array
    {
        return array_merge(parent::options($actionID), ['only', 'force']);
    }

    public function actionIndex(): int
    {
        if (!in_array($this->only, ['all', 'events', 'groups'], true)) {
            $this->stderr("--only must be all, events or groups.\n", Console::FG_RED);
            return ExitCode::USAGE;
        }

        try {
            $results = Plugin::getInstance()->getSync()->run($this->only, $this->force, 'console');
        } catch (PlanningCenterException $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);
            return ExitCode::UNAVAILABLE;
        }

        $failed = false;
        foreach ($results as $result) {
            $this->stdout($result->summary() . "\n", $result->errors ? Console::FG_YELLOW : Console::FG_GREEN);
            $failed = $failed || (bool)$result->errors;
        }

        // Non-zero on partial failure so cron monitoring notices.
        return $failed ? ExitCode::SOFTWARE : ExitCode::OK;
    }
}
