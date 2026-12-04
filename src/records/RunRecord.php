<?php

namespace upskillpros\churchsync\records;

use craft\db\ActiveRecord;
use upskillpros\churchsync\migrations\Install;

/**
 * @property int $id
 * @property string $scope
 * @property string $source
 * @property string $startedAt
 * @property string|null $finishedAt
 * @property bool $success
 * @property int $created
 * @property int $updated
 * @property int $unchanged
 * @property int $disabled
 * @property string|null $message
 */
class RunRecord extends ActiveRecord
{
    public static function tableName(): string
    {
        return Install::RUNS;
    }
}
