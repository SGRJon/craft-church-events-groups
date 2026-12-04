<?php

namespace upskillpros\churchsync\controllers;

use Craft;
use craft\web\Controller;
use RuntimeException;
use upskillpros\churchsync\jobs\SyncJob;
use upskillpros\churchsync\Plugin;
use upskillpros\churchsync\utilities\SyncUtility;
use yii\web\Response;

/**
 * Buttons on the Church Events & Groups Sync utility page. POST only: both actions
 * change things, and a GET that changes things gets triggered by link
 * prefetchers and crawlers.
 */
class SyncController extends Controller
{
    public function actionRun(): Response
    {
        $this->requirePostRequest();
        $this->requirePermission('utility:' . SyncUtility::id());

        Craft::$app->getQueue()->push(new SyncJob([
            'force' => (bool)$this->request->getBodyParam('force'),
        ]));

        return $this->asSuccess('Sync started. It runs in the background, and the results appear below when it’s done.');
    }

    public function actionSetup(): ?Response
    {
        $this->requirePostRequest();
        // Creating sections and fields is a schema change, so admins only.
        $this->requireAdmin();

        try {
            $log = Plugin::getInstance()->getSetup()->run();
        } catch (RuntimeException $e) {
            return $this->asFailure($e->getMessage());
        }

        $created = count(array_filter($log, fn($l) => str_ends_with($l, 'created.') || str_ends_with($l, 'URLs turned on.')));
        return $this->asSuccess($created
            ? "Setup finished. Created or updated {$created} items. Commit the project config changes so they reach your live site."
            : 'Setup was already complete. Nothing changed.');
    }
}
