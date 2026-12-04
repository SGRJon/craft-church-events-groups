<?php

namespace upskillpros\churchsync\console\controllers;

use Craft;
use craft\console\Controller;
use craft\helpers\Console;
use upskillpros\churchsync\api\PlanningCenterException;
use upskillpros\churchsync\Plugin;
use yii\console\ExitCode;

/**
 * Read-only previews of what the sync would pull from Planning Center.
 *
 * Writes nothing to Craft. It's the first thing to run when a church says
 * "my event isn't showing up": if it's missing here, the cause is in
 * Planning Center (hidden, pending, link-only), not in Craft.
 */
class PreviewController extends Controller
{
    /** @var int Days ahead to look for events. */
    public int $days = 180;

    /** @var int|null Page size. Leave unset in normal use; small values test paging. */
    public ?int $perPage = null;

    public function options($actionID): array
    {
        $options = parent::options($actionID);
        $options[] = 'perPage';
        if ($actionID === 'events') {
            $options[] = 'days';
        }
        return $options;
    }

    /**
     * Lists upcoming public events.
     */
    public function actionEvents(): int
    {
        return $this->runPreview(function() {
            $events = Plugin::getInstance()->getClient($this->perPage)->getUpcomingEvents($this->days);
            $tz = new \DateTimeZone(Craft::$app->getTimeZone());

            $rows = array_map(fn($e) => [
                $e->instanceId,
                $e->allDay ? $e->startsAt->setTimezone($tz)->format('D M j') . ' (all day)' : $e->startsAt->setTimezone($tz)->format('D M j g:ia'),
                $e->name . ($e->featured ? ' *' : ''),
                $e->location ?? '',
            ], $events);

            $this->table(['Instance', 'Starts', 'Event (* featured)', 'Location'], $rows);
            $this->stdout(sprintf("%d public event dates in the next %d days.\n", count($events), $this->days));
        });
    }

    /**
     * Lists public, active groups.
     */
    public function actionGroups(): int
    {
        return $this->runPreview(function() {
            $groups = Plugin::getInstance()->getClient($this->perPage)->getPublicGroups();

            $rows = array_map(fn($g) => [
                $g->id,
                $g->name,
                $g->groupTypeName ?? '',
                $g->schedule ?? '',
                $g->isVirtual ? 'Online' : 'In person',
            ], $groups);

            $this->table(['ID', 'Group', 'Type', 'Schedule', 'Where'], $rows);
            $this->stdout(sprintf("%d public groups.\n", count($groups)));
        });
    }

    private function runPreview(callable $fn): int
    {
        if (Plugin::getInstance()->getSettings()->useSampleData) {
            $this->stdout("Using sample data (a fictional church). Turn off \"Use sample data\" in plugin settings for real data.\n\n", Console::FG_YELLOW);
        }

        try {
            $fn();
        } catch (PlanningCenterException $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);
            return ExitCode::UNAVAILABLE;
        }

        return ExitCode::OK;
    }
}
