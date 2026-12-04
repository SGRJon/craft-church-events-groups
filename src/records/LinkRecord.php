<?php

namespace upskillpros\churchsync\records;

use craft\db\ActiveRecord;
use upskillpros\churchsync\migrations\Install;

/**
 * @property int $id
 * @property int $entryId
 * @property string $pcoType
 * @property string $pcoKey
 * @property string|null $pcoUpdatedAt
 * @property string|null $startsAt
 * @property bool $disabledBySync
 */
class LinkRecord extends ActiveRecord
{
    public static function tableName(): string
    {
        return Install::LINKS;
    }
}
