<?php

namespace upskillpros\churchsync\jobs;

use craft\queue\BaseJob;
use upskillpros\churchsync\Plugin;

/**
 * Runs a sync from the queue, so the "Sync now" button returns immediately
 * instead of holding the browser open while Planning Center pages load.
 */
class SyncJob extends BaseJob
{
    public string $scope = 'all';
    public bool $force = false;

    public function execute($queue): void
    {
        Plugin::getInstance()->getSync()->run(
            $this->scope,
            $this->force,
            'cp',
            fn(float $p, string $label) => $this->setProgress($queue, $p, $label),
        );
    }

    protected function defaultDescription(): ?string
    {
        return 'Syncing from Planning Center';
    }
}
