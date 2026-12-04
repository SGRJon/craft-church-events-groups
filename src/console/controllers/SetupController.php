<?php

namespace upskillpros\churchsync\console\controllers;

use craft\console\Controller;
use craft\helpers\Console;
use RuntimeException;
use upskillpros\churchsync\Plugin;
use yii\console\ExitCode;

/**
 * Creates the Events and Groups sections and fields. Same as the utility's
 * "Create sections and fields" button. Safe to run again.
 */
class SetupController extends Controller
{
    public function actionIndex(): int
    {
        try {
            foreach (Plugin::getInstance()->getSetup()->run() as $line) {
                $this->stdout("  {$line}\n");
            }
        } catch (RuntimeException $e) {
            $this->stderr($e->getMessage() . "\n", Console::FG_RED);
            return ExitCode::UNAVAILABLE;
        }

        $this->stdout("Setup finished. Commit the project config changes so they reach your live site.\n", Console::FG_GREEN);
        return ExitCode::OK;
    }
}
