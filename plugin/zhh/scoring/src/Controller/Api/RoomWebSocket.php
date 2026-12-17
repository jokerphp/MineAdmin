<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * WebSocket 控制器（方案 §10.3）：连接鉴权、房间订阅、心跳与取消订阅。
 * 连接地址：`ws://{host}:9502/ws/room?token=xxx&room_id=123`（方案 §10.5，统一 /ws/ 前缀）。
 *
 * 分发机制（已核对 hyperf/websocket-server 源码）：握手时 `Hyperf\WebSocketServer\Server::onHandShake()`
 * 先跑路由分派，再从 `CoreMiddleware::HANDLER_NAME` 取本类类名存入 FdCollector；
 * 之后 `onMessage` / `onClose` / `deferOnOpen` 才用容器取实例并呼叫对应介面方法。
 * 因此**必须在路由中把 `/ws/room` 指向本类**（见 `config/routes.php` 的 `Router::addServer('ws', ...)`），
 * 否则握手只会印 "WebSocket handshake failed, because the class does not exists."，三个回调都不会被呼叫。
 *
 * 接口注意：`OnOpenInterface` / `OnMessageInterface` / `OnCloseInterface` 位于 `Hyperf\Contract\`
 * （`hyperf/websocket-server` 套件下没有 Contract 目录），且三个方法的 `$server` / `$request` / `$frame`
 * 参数**在介面中没有型别宣告**——实作时加上型别即为缩窄参数型别，会触发 PHP Fatal error，
 * 故这里保持无型别并以 PHPDoc 标注，由 `workerId()` 自行容错取值。
 */

namespace Plugin\Zhh\Scoring\Controller\Api;

use Hyperf\Contract\OnCloseInterface;
use Hyperf\Contract\OnMessageInterface;
use Hyperf\Contract\OnOpenInterface;
use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\WebSocketServer\Sender;
use Lcobucci\JWT\Token\RegisteredClaims;
use Mine\Jwt\Factory;
use Plugin\Zhh\Scoring\Enum\RoomMemberStatus;
use Plugin\Zhh\Scoring\Repository\RoomMemberRepository;
use Plugin\Zhh\Scoring\Support\RoomConnectionStore;
use Swoole\Http\Request;
use Swoole\WebSocket\Frame;
use Swoole\WebSocket\Server;
use Throwable;

class RoomWebSocket implements OnOpenInterface, OnMessageInterface, OnCloseInterface
{
    public function __construct(
        private readonly Factory $jwtFactory,
        private readonly RoomMemberRepository $roomMemberRepository,
        private readonly RoomConnectionStore $connectionStore,
        private readonly Sender $sender,
        private readonly StdoutLoggerInterface $logger
    ) {}

    /**
     * @param Server $server Swoole WebSocket 服务器
     * @param Request $request 握手请求（含 fd 与 query 参数）
     */
    public function onOpen($server, $request): void
    {
        $fd = (int) $request->fd;
        $params = $request->get ?? [];
        $token = (string) ($params['token'] ?? '');
        $roomId = (int) ($params['room_id'] ?? 0);

        $userId = $this->resolveUserId($token);
        if ($userId === 0 || $roomId <= 0 || ! $this->isRoomMember($roomId, $userId)) {
            // 鉴权失败：直接关闭连接（小程序会依请求层重新登录）
            $this->sender->disconnect($fd);
            return;
        }

        $this->connectionStore->bind($roomId, $this->workerId($server), $fd);
        $this->send($fd, [
            'type' => 'subscribed',
            'room_id' => $roomId,
            'user_id' => $userId,
            'data' => ['member_count' => $this->connectionStore->count($roomId)],
        ]);
    }

    /**
     * @param Server $server Swoole WebSocket 服务器
     * @param Frame $frame 上行数据帧
     */
    public function onMessage($server, $frame): void
    {
        $payload = json_decode((string) $frame->data, true);
        if (! is_array($payload)) {
            return;
        }

        $action = (string) ($payload['action'] ?? '');
        $roomId = (int) ($payload['room_id'] ?? 0);
        if ($roomId <= 0) {
            return;
        }

        switch ($action) {
            case 'heartbeat':
                $this->connectionStore->touch($roomId, $this->workerId($server), (int) $frame->fd);
                $this->send((int) $frame->fd, ['type' => 'pong', 'room_id' => $roomId, 'data' => []]);
                break;
            case 'subscribe':
                $this->connectionStore->bind($roomId, $this->workerId($server), (int) $frame->fd);
                $this->send((int) $frame->fd, ['type' => 'subscribed', 'room_id' => $roomId, 'data' => []]);
                break;
            case 'unsubscribe':
                $this->connectionStore->unbind($roomId, $this->workerId($server), (int) $frame->fd);
                $this->send((int) $frame->fd, ['type' => 'unsubscribed', 'room_id' => $roomId, 'data' => []]);
                break;
            default:
                $this->logger->debug('scoring ws unknown action: ' . $action);
        }
    }

    /**
     * @param Server $server Swoole WebSocket 服务器
     */
    public function onClose($server, int $fd, int $reactorId): void
    {
        // 经 fd → room 索引精准清理；索引缺失时连接视图依 TTL 自动过期
        $this->connectionStore->unbindFd($this->workerId($server), $fd);
    }

    /**
     * 从连接 URL 的 token 解析会员 ID（方案 §12：身份一律取自 JWT）。
     */
    private function resolveUserId(string $token): int
    {
        if ($token === '') {
            return 0;
        }

        try {
            $jwt = $this->jwtFactory->get('default');
            // 方法名依 Mine\Jwt\JwtInterface：解析 access token 为 parserAccessToken（无 parserToken）
            $parsed = $jwt->parserAccessToken($token);
            if ($jwt->hasBlackList($parsed)) {
                return 0;
            }

            return (int) $parsed->claims()->get(RegisteredClaims::ID);
        } catch (Throwable $e) {
            $this->logger->debug('scoring ws token invalid: ' . $e->getMessage());

            return 0;
        }
    }

    private function isRoomMember(int $roomId, int $userId): bool
    {
        $member = $this->roomMemberRepository->findByRoomAndUser($roomId, $userId);

        return $member !== null && (int) $member->status !== RoomMemberStatus::LEFT;
    }

    /**
     * 取当前 worker 编号；介面参数允许 Swoole 与 Swow 两种服务器物件，故容错取值。
     */
    private function workerId(mixed $server): int
    {
        return (int) ($server->worker_id ?? 0);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function send(int $fd, array $payload): void
    {
        $this->sender->push($fd, json_encode($payload, JSON_UNESCAPED_UNICODE) ?: '{}');
    }
}
