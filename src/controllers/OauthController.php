<?php

namespace upskillpros\churchsync\controllers;

use Craft;
use craft\helpers\UrlHelper;
use craft\web\Controller;
use upskillpros\churchsync\api\PlanningCenterException;
use upskillpros\churchsync\Plugin;
use yii\web\Response;

/**
 * Connect, callback and disconnect. Admins only: connecting decides which
 * Planning Center account feeds the public website.
 */
class OauthController extends Controller
{
    private const UTILITY = 'utilities/church-events-groups';

    public function actionConnect(): Response
    {
        $this->requirePostRequest();
        $this->requireAdmin(false);

        $callback = UrlHelper::actionUrl('church-events-groups/oauth/callback');
        return $this->redirect(Plugin::getInstance()->getConnection()->start($callback));
    }

    /**
     * Arrives as a GET because that's how OAuth returns. The usual rule here
     * is "GET renders, POST commits," which exists to stop link scanners from
     * spending one-time links. It's safe to bend for this one action: the
     * state value is bound to the admin's own session and is single-use, so
     * a scanner or anyone without that session gets a refusal, not a
     * connection.
     */
    public function actionCallback(): Response
    {
        $this->requireAdmin(false);
        $request = $this->request;
        $error = $request->getQueryParam('error');

        if ($error) {
            $this->setFailFlash($error === 'access_denied'
                ? 'Connecting was canceled. Nothing changed.'
                : 'Planning Center didn’t finish connecting. Try again.');
            return $this->redirect(UrlHelper::cpUrl(self::UTILITY));
        }

        try {
            Plugin::getInstance()->getConnection()->complete(
                (string)$request->getQueryParam('code', ''),
                (string)$request->getQueryParam('state', ''),
                Craft::$app->getUser()->getId(),
            );
        } catch (PlanningCenterException $e) {
            $this->setFailFlash($e->getMessage());
            return $this->redirect(UrlHelper::cpUrl(self::UTILITY));
        }

        $this->setSuccessFlash('Connected to Planning Center. Run a sync to pull in events and groups.');
        return $this->redirect(UrlHelper::cpUrl(self::UTILITY));
    }

    public function actionDisconnect(): Response
    {
        $this->requirePostRequest();
        $this->requireAdmin(false);

        Plugin::getInstance()->getConnection()->disconnect();
        return $this->asSuccess('Disconnected from Planning Center. Synced entries stay as they are until you connect again.');
    }
}
