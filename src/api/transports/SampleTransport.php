<?php

namespace upskillpros\churchsync\api\transports;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use upskillpros\churchsync\api\PlanningCenterException;
use upskillpros\churchsync\api\TransportInterface;

/**
 * Serves the bundled sample-data JSON as if it were the live API.
 *
 * What it imitates, and why:
 * - Paging: slices "data" by offset and per_page, so pagination code runs.
 * - Dates: shifts every EventInstance forward by whole weeks so the earliest
 *   one lands within the next 7 days. Fixed dates would leave a buyer trying
 *   the plugin next year with an empty calendar. Whole weeks keep Sunday
 *   services on Sundays.
 * - filter=future: drops instances that already ended.
 *
 * What it does not imitate: server-side "where" filters on groups. The
 * fixture includes private and archived groups, so the client's own
 * public-only filter is what removes them. That filter has to exist anyway
 * in case Planning Center ignores a where clause it doesn't support.
 */
class SampleTransport implements TransportInterface
{
    private const DATE_FIELDS = ['starts_at', 'ends_at', 'published_starts_at', 'published_ends_at'];

    // The fictional church's home time zone. Shifting must happen in local
    // time: adding 26 weeks in UTC across a daylight saving change turns a
    // 9:30am service into 10:30am.
    private const CHURCH_TZ = 'America/Chicago';

    public function __construct(
        private readonly string $dir = __DIR__ . '/../../sample-data',
        private readonly ?DateTimeImmutable $now = null,
    ) {
    }

    public function get(string $app, string $path, array $query, string $apiVersion): array
    {
        $file = sprintf('%s/%s.%s.json', $this->dir, $app, str_replace('/', '.', trim($path, '/')));
        if (!is_file($file)) {
            throw new PlanningCenterException("Sample data isn't available for {$app}/{$path}.", 404);
        }

        $json = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        unset($json['_comment']);
        $data = $json['data'] ?? [];

        if ($app === 'calendar' && $path === 'event_instances') {
            $data = $this->rebaseDates($data);
            if (($query['filter'] ?? null) === 'future') {
                $now = $this->now();
                $data = array_values(array_filter($data, fn($i) => new DateTimeImmutable($i['attributes']['ends_at']) >= $now));
            }
            usort($data, fn($a, $b) => strcmp($a['attributes']['starts_at'], $b['attributes']['starts_at']));
        }

        $perPage = (int)($query['per_page'] ?? 25);
        $offset = (int)($query['offset'] ?? 0);
        $json['data'] = array_slice($data, $offset, $perPage);
        $json['meta'] = ['total_count' => count($data), 'count' => count($json['data'])];

        return $json;
    }

    private function rebaseDates(array $instances): array
    {
        if (!$instances) {
            return $instances;
        }

        $earliest = min(array_map(fn($i) => new DateTimeImmutable($i['attributes']['starts_at']), $instances));
        $target = $this->now()->add(new DateInterval('P1D'));
        $weeks = max(0, (int)ceil(($target->getTimestamp() - $earliest->getTimestamp()) / (7 * 86400)));
        if ($weeks === 0) {
            return $instances;
        }

        $shift = new DateInterval('P' . ($weeks * 7) . 'D');
        foreach ($instances as &$instance) {
            foreach (self::DATE_FIELDS as $field) {
                $value = $instance['attributes'][$field] ?? null;
                if ($value) {
                    $instance['attributes'][$field] = (new DateTimeImmutable($value))
                        ->setTimezone(new DateTimeZone(self::CHURCH_TZ))
                        ->add($shift)
                        ->setTimezone(new DateTimeZone('UTC'))
                        ->format('Y-m-d\TH:i:s\Z');
                }
            }
        }
        return $instances;
    }

    private function now(): DateTimeImmutable
    {
        return $this->now ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
