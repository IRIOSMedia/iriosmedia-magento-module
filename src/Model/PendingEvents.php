<?php
declare(strict_types=1);

namespace Irios\Media\Model;

use Magento\Customer\Model\Session as CustomerSession;

/**
 * Cart events of the visitor (add, remove, quantity change, cart view), kept in the session until the browser sends
 * them: they reach it through the private content section `irios`, which pages and AJAX calls reload. Each event has an
 * id so that the browser sends it once even if the section is read more than once; the last 20, for one hour.
 * Only with consent (the observers check it).
 */
class PendingEvents
{
    private const KEY = 'irios_media_pending_events';
    private const MAX = 20;
    private const TTL = 3600;

    public function __construct(private readonly CustomerSession $session)
    {
    }

    public function add(?array $event): void
    {
        if (!$event) {
            return;
        }
        $events = $this->all();
        $events[] = ['key' => bin2hex(random_bytes(8)), 'at' => time(), 'event' => $event];
        $this->session->setData(self::KEY, array_slice($events, -self::MAX));
    }

    /** @return list<array{key: string, at: int, event: array}> */
    public function all(): array
    {
        $events = $this->session->getData(self::KEY);
        $now = time();
        return array_values(array_filter(
            is_array($events) ? $events : [],
            static fn ($e) => is_array($e) && isset($e['key'], $e['at'], $e['event']) && $now - (int) $e['at'] < self::TTL
        ));
    }

    /** For the section: [{key, …event}] */
    public function forBrowser(): array
    {
        return array_map(static fn ($e) => ['key' => $e['key']] + $e['event'], $this->all());
    }
}
