<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/user-center plugin.
 *
 * 首页用户数缓存（方案 §6.5）：缓存键 uc:user_count:{app_id}，
 * 读路径 O(1) GET、永不回源；命中判定必须用 false，"0" 是合法值（方案 §6.5.1 问题 1）。
 */

namespace Plugin\Zhh\UserCenter\Support;

use Hyperf\Redis\Redis;

final class UserCountCache
{
    private const PREFIX = 'uc:user_count:';

    /**
     * 单飞锁存活时间（秒），防止锁未释放时永久阻塞
     */
    private const LOCK_TTL = 10;

    public function __construct(private readonly Redis $redis) {}

    /**
     * 读取缓存值；未命中返回 false（注意不能用 ! $cached 判断）。
     */
    public function get(string $appId): int|false
    {
        $cached = $this->redis->get($this->key($appId));

        return $cached === false ? false : (int) $cached;
    }

    /**
     * 击穿降级用的旧值（无则 0）。
     */
    public function stale(string $appId): int
    {
        return (int) $this->redis->get($this->key($appId) . ':stale');
    }

    /**
     * 抢占单飞锁：同一时刻仅一个请求回源，其余返回旧值。
     */
    public function lock(string $appId): bool
    {
        return (bool) $this->redis->set($this->key($appId) . ':lock', 1, ['NX', 'EX' => self::LOCK_TTL]);
    }

    public function unlock(string $appId): void
    {
        $this->redis->del($this->key($appId) . ':lock');
    }

    /**
     * 写入缓存：同时更新降级旧值；不设 TTL，失效由写操作与定时预热驱动（方案 §6.5.2）。
     */
    public function put(string $appId, int $count): void
    {
        $this->redis->set($this->key($appId), (string) $count);
        $this->redis->set($this->key($appId) . ':stale', (string) $count);
    }

    /**
     * 写操作即时失效：仅删主键，保留 :stale 作为回源期间的降级值。
     */
    public function forget(string $appId): void
    {
        $this->redis->del($this->key($appId));
    }

    private function key(string $appId): string
    {
        return self::PREFIX . $appId;
    }
}
