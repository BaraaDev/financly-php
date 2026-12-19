<?php

namespace App\Support;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use SessionHandlerInterface;

/**
 * Remembers each user's web sessions in the cache, so they can be listed and ended with any session driver.
 *
 * Drivers such as redis keep no "sessions of this user" index the way the database driver does. An entry is only a
 * pointer: a session counts while the session driver still holds it, and ending one destroys it there.
 */
class SessionRegistry
{
    /** Seconds between two refreshes of the same session's entry, so most requests write nothing. */
    public const REFRESH_INTERVAL = 60;

    /**
     * Record the current session of a signed-in user, at most once a minute.
     */
    public function touch(int $userId, Session $session, Request $request): void
    {
        $seen = $session->get('session_registry');

        if (is_array($seen) && $seen['id'] === $session->getId() && now()->timestamp - $seen['at'] < self::REFRESH_INTERVAL) {
            return;
        }

        $session->put('session_registry', ['id' => $session->getId(), 'at' => now()->timestamp]);
        $this->record($userId, $session->getId(), $request->ip(), (string) $request->userAgent());
    }

    public function record(int $userId, string $sessionId, ?string $ipAddress, string $userAgent): void
    {
        $entries = $this->entries($userId);
        $entries[$sessionId] = [
            'ip_address' => $ipAddress,
            'user_agent' => mb_substr($userAgent, 0, 500),
            'last_activity' => now()->timestamp,
        ];

        $this->save($userId, $entries);
    }

    /**
     * The user's sessions that still exist, newest first. Entries of expired or destroyed sessions are dropped.
     *
     * @return array<string, array{ip_address: ?string, user_agent: string, last_activity: int}>
     */
    public function sessionsOf(int $userId, ?string $currentSessionId = null): array
    {
        $entries = $this->entries($userId);
        $oldest = now()->subMinutes((int) config('session.lifetime'))->timestamp;

        $alive = array_filter(
            $entries,
            fn (array $entry, string $sessionId): bool => $sessionId === $currentSessionId
                || ($entry['last_activity'] >= $oldest && $this->handler()->read($sessionId) !== ''),
            ARRAY_FILTER_USE_BOTH,
        );

        if (count($alive) !== count($entries)) {
            $this->save($userId, $alive);
        }

        uasort($alive, fn (array $a, array $b): int => $b['last_activity'] <=> $a['last_activity']);

        return $alive;
    }

    /**
     * End one session of the user; a session id that is not theirs is ignored.
     */
    public function end(int $userId, string $sessionId): void
    {
        $entries = $this->entries($userId);

        if (! array_key_exists($sessionId, $entries)) {
            return;
        }

        $this->handler()->destroy($sessionId);
        unset($entries[$sessionId]);
        $this->save($userId, $entries);
    }

    /**
     * End every session of the user, for example after a password reset.
     */
    public function endAll(int $userId): void
    {
        foreach (array_keys($this->entries($userId)) as $sessionId) {
            $this->handler()->destroy($sessionId);
        }

        Cache::forget($this->key($userId));
    }

    /**
     * Drop the entry of a session that signed out.
     */
    public function forget(int $userId, string $sessionId): void
    {
        $entries = $this->entries($userId);
        unset($entries[$sessionId]);
        $this->save($userId, $entries);
    }

    /**
     * @return array<string, array{ip_address: ?string, user_agent: string, last_activity: int}>
     */
    private function entries(int $userId): array
    {
        $entries = Cache::get($this->key($userId));

        return is_array($entries) ? $entries : [];
    }

    /**
     * @param  array<string, array{ip_address: ?string, user_agent: string, last_activity: int}>  $entries
     */
    private function save(int $userId, array $entries): void
    {
        if ($entries === []) {
            Cache::forget($this->key($userId));

            return;
        }

        Cache::put($this->key($userId), $entries, now()->addMinutes((int) config('session.lifetime')));
    }

    private function key(int $userId): string
    {
        return "session-registry:{$userId}";
    }

    private function handler(): SessionHandlerInterface
    {
        return app('session')->driver()->getHandler();
    }
}
