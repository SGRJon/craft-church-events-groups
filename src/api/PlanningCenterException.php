<?php

namespace upskillpros\churchsync\api;

use RuntimeException;

/**
 * Thrown for any Planning Center failure. The message is written for the
 * person running the sync (a church web admin), so it says what to do next,
 * not what HTTP did. The status code, when there was one, is the exception code.
 */
class PlanningCenterException extends RuntimeException
{
}
