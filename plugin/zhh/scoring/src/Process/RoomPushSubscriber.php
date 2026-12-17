<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 房间推送订阅者（方案 §10.2/§10.4）：一个独立进程订阅 Redis 频道，
 * 把 `Support\RoomPush` 投递的消息推送给房间内的 WebSocket 连接。
 *
 * 部署注意（假设）：`Hyperf\WebSocketServer\Sender::push()` 只能推送到**本进程**持有的 fd，
 * 因此本进程需要与 ws 服务同进程组（或由 Swoole `sendMessage`/`onPipeMessage` 二次转发）。
 * 跨进程未覆盖到时，客户端仍可依 `score_version` 调 `GET /api/v1/room/info` 校准（方案 §10.5 兜底）。
 */

namespace Plugin\Zhh\Scoring\Process;

use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\Process\AbstractProcess;
use Hyperf\Process\Annotation\Process;
use Hyperf\Redis\Redis;
use Hyperf\WebSocketServer\Sender;
use Plugin\Zhh\Scoring\Support\RoomConnectionStore;
use Plugin\Zhh\Scoring\Support\RoomPush;
use Psr\Container\ContainerInterface;
use Throwable;

#[Process(name: 'ScoringRoomPushSubscriber', nums: 1)]
class RoomPushSubscriber extends AbstractProcess
{
    /**
     * 注意：`Hyperf\Process\AbstractProcess::__construct(ContainerInterface $container)` 必填 1 个参数，
     * 子类覆写建构子时必须把容器传给父类，否则启动时会
     * `ArgumentCountError: Too few arguments to function AbstractProcess::__construct(), 0 passed`。
     * 容器不在此处升格为属性（父类已有 protected $container），避免属性重复宣告。
     */
    public function __construct(
        ContainerInterface $container,
        private readonly Redis $redis,
        private readonly Sender $sender,
        private readonly RoomConnectionStore $connectionStore,
        private readonly StdoutLoggerInterface $logger
    ) {
        parent::__construct($container);
    }

    public function handle(): void
    {
        $this->redis->psubscribe([RoomPush::CHANNEL_PREFIX . '*'], function ($pattern, $channel, $payload): void {
            $this->dispatch((string) $channel, (string) $payload);
        });
    }

    /**
     * 把消息推给该房间在本进程内可达的连接（循环内仅推送，不查库）。
     */
    private function dispatch(string $channel, string $payload): void
    {
        $roomId = (int) substr($channel, strlen(RoomPush::CHANNEL_PREFIX));
        if ($roomId <= 0) {
            return;
        }

        foreach ($this->connectionStore->connections($roomId) as $connection) {
            try {
                $this->sender->push($connection['fd'], $payload);
            } catch (Throwable $e) {
                // fd 已失效：仅记录日志，不影响其他连接
                $this->logger->warning('scoring ws push failed: ' . $e->getMessage());
            }
        }
    }
}
