<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Redis;

class DigioSessionService
{
    public function buildSessionKey(string $sessionId): string
    {
        $prefix = rtrim((string) config('motiva.digio.session.prefix', 'digio:sessions'), ':');

        return "{$prefix}:{$sessionId}";
    }

    /**
     * Fetch DIGIO session payload from Redis (supports both string JSON and hash).
     *
     * @return array<string, mixed>|null
     */
    public function getSessionData(string $sessionId): ?array
    {
        $sessionId = trim($sessionId);
        if ($sessionId === '') {
            return null;
        }

        $key = $this->buildSessionKey($sessionId);
        $redis = Redis::connection('digio');

        if (! $redis->exists($key)) {
            return null;
        }

        $type = $redis->type($key);
        $normalizedType = $this->normalizeRedisType($type);

        $raw = null;
        if ($normalizedType === 'string') {
            $raw = $redis->get($key);
            if (is_string($raw)) {
                $decoded = json_decode($raw, true);

                return is_array($decoded) ? $decoded : null;
            }
        } elseif ($normalizedType === 'hash') {
            $raw = $redis->hGetAll($key);

            return is_array($raw) && ! empty($raw) ? $raw : null;
        }

        return is_array($raw) ? $raw : null;
    }

    /**
     * @param  array<string, mixed>  $sessionData
     */
    public function extractUsername(array $sessionData): ?string
    {
        $candidates = [
            $sessionData['usrgpUsrId'] ?? null,
            $sessionData['username'] ?? null,
            $sessionData['user']['usrgpUsrId'] ?? null,
            $sessionData['user']['username'] ?? null,
            $sessionData['user_name'] ?? null,
            $sessionData['userName'] ?? null,
            $sessionData['uid'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        return null;
    }

    public function findMotivaUser(string $username): ?User
    {
        return User::where('username', trim($username))->first();
    }

    protected function normalizeRedisType(mixed $type): string
    {
        if (is_string($type)) {
            return strtolower($type);
        }

        // phpredis returns integer constants (1 = string, 5 = hash)
        return match ((int) $type) {
            1 => 'string',
            5 => 'hash',
            default => 'unknown',
        };
    }
}
