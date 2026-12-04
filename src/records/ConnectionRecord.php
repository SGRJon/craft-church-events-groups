<?php

namespace upskillpros\churchsync\records;

use craft\db\ActiveRecord;
use upskillpros\churchsync\migrations\Install;

/**
 * @property int $id
 * @property string $accessToken encrypted, base64
 * @property string $refreshToken encrypted, base64
 * @property string $expiresAt
 * @property string|null $scope
 * @property string|null $organizationName
 * @property int|null $connectedByUserId
 * @property string $dateCreated
 */
class ConnectionRecord extends ActiveRecord
{
    public static function tableName(): string
    {
        return Install::CONNECTION;
    }
}
