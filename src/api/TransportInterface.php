<?php

namespace upskillpros\churchsync\api;

/**
 * One GET against one Planning Center app, returning the decoded JSON:API body.
 *
 * The seam exists so sample data runs through exactly the same paging,
 * filtering and normalizing code as the live API. If sample mode bypassed the
 * client, a bug in that code would pass every demo and fail on a real church.
 */
interface TransportInterface
{
    /**
     * @param string $app Planning Center app, e.g. "calendar" or "groups"
     * @param string $path Path under /{app}/v2/, e.g. "event_instances"
     * @param array<string, mixed> $query
     * @param string $apiVersion Value for the X-PCO-API-Version header
     * @return array<string, mixed>
     * @throws PlanningCenterException
     */
    public function get(string $app, string $path, array $query, string $apiVersion): array;
}
