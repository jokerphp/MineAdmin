<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 房间 → WebSocket 连接映射（方案 §10.3「Redis 或容器内存存储」）。
 * 以 Redis Sorted Set 存 `workerId:fd`（score = 最后活跃时间），支持：
 * - 多进程共享连接视图；
 * - 心跳续期与过期连接清理。
 */

namespace Plugin\Zhh\Scoring\Support;

use Hyperf\Redis\Redis;

final class RoomConnectionStore
{
    private const PREFIX = 'scoring:room_conn:';

    /**
     * fd → room 索引前缀
     */
    private const FD_INDEX_PREFIX = 'scoring:room_conn_fd:';

    /**
     * 连接视图过期时间（秒），由心跳/订阅续期
     */
    private const TTL = 3600;

    public function __construct(private readonly Redis $redis) {}

    public function bind(int $roomId, int $workerId, int $fd): void
    {
        $key = $this->key($roomId);
        $this->redis->zAdd($key, [microtime(true) => $this->member($workerId, $fd)]);
        $this->redis->expire($key, self::TTL);
        // fd → room 索引：连接关闭时无需扫描全部房间
        $this->redis->set($this->fdKey($workerId, $fd), (string) $roomId, self::TTL);
    }

    public function unbind(int $roomId, int $workerId, int $fd): void
    {
        $this->redis->zRem($this->key($roomId), $this->member($workerId, $fd));
    }

    /**
     * 连接关闭时清理（经 fd → room 索引定位房间）。
     */
    public function unbindFd(int $workerId, int $fd): void
    {
        $fdKey = $this->fdKey($workerId, $fd);
        $roomId = (int) $this->redis->get($fdKey);

        if ($roomId > 0) {
            $this->redis->zRem($this->key($roomId), $this->member($workerId, $fd));
        }

        $this->redis->del($fdKey);
    }

    /**
     * 心跳续期：刷新该连接的最后活跃时间，并清理超过 TTL 的残留连接。
     */
    public function touch(int $roomId, int $workerId, int $fd): void
    {
        $key = $this->key($roomId);
        $this->redis->zAdd($key, [microtime(true) => $this->member($workerId, $fd)]);
        $this->redis->zRemRangeByScore($key, '-inf', (string) (microtime(true) - self::TTL));
    }

    /**
     * 某房间的全部连接（一次读取，循环内仅做推送，不查库）。
     *
     * @return array<int, array{worker_id: int, fd: int}>
     */
    public function connections(int $roomId): array
    {
        $members = $this->redis->zRange($this->key($roomId), 0, -1);
        $connections = [];

        foreach ($members as $member) {
            [$workerId, $fd] = explode(':', (string) $member, 2);
            $connections[] = ['worker_id' => (int) $workerId, 'fd' => (int) $fd];
        }

        return $connections;
    }

    /**
     * 房间内的连接数（推送 payload 用）。
     */
    public function count(int $roomId): int
    {
        return (int) $this->redis->zCard($this->key($roomId));
    }

    private function key(int $roomId): string
    {
        return self::PREFIX . $roomId;
    }

    private function fdKey(int $workerId, int $fd): string
    {
        return self::FD_INDEX_PREFIX . $workerId . ':' . $fd;
    }

    private function member(int $workerId, int $fd): string
    {
        return $workerId . ':' . $fd;
    }
}
