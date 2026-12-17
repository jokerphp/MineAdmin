<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 房间接口（方案 §7.2）：创建/加入/详情/离开/邀请。
 */

namespace Plugin\Zhh\Scoring\Controller\Api;

use App\Http\Common\Controller\AbstractController;
use App\Http\Common\Middleware\AccessTokenMiddleware;
use App\Http\Common\Result;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\HttpServer\Contract\RequestInterface;
use Hyperf\Swagger\Annotation\Get;
use Hyperf\Swagger\Annotation\HyperfServer;
use Hyperf\Swagger\Annotation\JsonContent;
use Hyperf\Swagger\Annotation\Post;
use Mine\Swagger\Attributes\ResultResponse;
use OpenApi\Attributes\RequestBody;
use Plugin\Zhh\Scoring\Request\Api\JoinRoomRequest;
use Plugin\Zhh\Scoring\Request\Api\RoomIdRequest;
use Plugin\Zhh\Scoring\Service\RoomService;
use Plugin\Zhh\UserCenter\Support\MemberContext;

#[HyperfServer(name: 'http')]
#[Middleware(middleware: AccessTokenMiddleware::class, priority: 100)]
final class RoomController extends AbstractController
{
    public function __construct(
        private readonly RoomService $roomService,
        private readonly MemberContext $memberContext
    ) {}

    #[Post(
        path: '/api/v1/room/create',
        operationId: 'ScoringRoomCreate',
        summary: '创建房间',
        security: [['Bearer' => [], 'ApiKey' => []]],
        tags: ['计分业务']
    )]
    #[ResultResponse(instance: new Result(data: ['room_id' => 1, 'room_no' => 'AB23CD']))]
    public function create(): Result
    {
        return $this->success($this->roomService->createRoom((int) $this->memberContext->userOrFail()->id));
    }

    #[Post(
        path: '/api/v1/room/join',
        operationId: 'ScoringRoomJoin',
        summary: '加入房间',
        security: [['Bearer' => [], 'ApiKey' => []]],
        tags: ['计分业务']
    )]
    #[RequestBody(content: new JsonContent(ref: JoinRoomRequest::class, title: '加入房间'))]
    #[ResultResponse(instance: new Result(data: ['room_id' => 1, 'room_no' => 'AB23CD', 'rejoined' => false]))]
    public function join(JoinRoomRequest $request): Result
    {
        return $this->success(
            $this->roomService->join((int) $this->memberContext->userOrFail()->id, (string) $request->input('room_no'))
        );
    }

    #[Get(
        path: '/api/v1/room/info',
        operationId: 'ScoringRoomInfo',
        summary: '房间详情',
        security: [['Bearer' => [], 'ApiKey' => []]],
        tags: ['计分业务']
    )]
    #[ResultResponse(instance: new Result(data: ['room' => [], 'members' => []]))]
    public function info(RoomIdRequest $request): Result
    {
        return $this->success(
            $this->roomService->info((int) $this->memberContext->userOrFail()->id, (int) $request->input('room_id'))
        );
    }

    #[Get(
        path: '/api/v1/room/active',
        operationId: 'ScoringRoomActive',
        summary: '我当前未结束的房间（首页/我的悬浮条）',
        security: [['Bearer' => [], 'ApiKey' => []]],
        tags: ['计分业务']
    )]
    #[ResultResponse(instance: new Result(data: ['room_id' => 1, 'room_no' => 'AB23CD']))]
    public function active(): Result
    {
        return $this->success(
            $this->roomService->activeRoom((int) $this->memberContext->userOrFail()->id)
        );
    }

    #[Get(
        path: '/api/v1/room/my-rooms',
        operationId: 'ScoringRoomMyRooms',
        summary: '我的房间列表（创建或进入过的房间，我的战绩列表）',
        security: [['Bearer' => [], 'ApiKey' => []]],
        tags: ['计分业务']
    )]
    #[ResultResponse(instance: new Result(data: ['list' => [], 'total' => 0]))]
    public function myRooms(RequestInterface $request): Result
    {
        return $this->success(
            $this->roomService->myRooms(
                (int) $this->memberContext->userOrFail()->id,
                (int) $request->input('page', 1),
                (int) $request->input('size', 10)
            )
        );
    }

    #[Post(
        path: '/api/v1/room/leave',
        operationId: 'ScoringRoomLeave',
        summary: '离开房间（房主自动移交）',
        security: [['Bearer' => [], 'ApiKey' => []]],
        tags: ['计分业务']
    )]
    #[RequestBody(content: new JsonContent(ref: RoomIdRequest::class, title: '离开房间'))]
    #[ResultResponse(instance: new Result())]
    public function leave(RoomIdRequest $request): Result
    {
        $this->roomService->leave((int) $this->memberContext->userOrFail()->id, (int) $request->input('room_id'));

        return $this->success();
    }

    #[Get(
        path: '/api/v1/room/invite',
        operationId: 'ScoringRoomInvite',
        summary: '房间邀请（房号 + 小程序码）',
        security: [['Bearer' => [], 'ApiKey' => []]],
        tags: ['计分业务']
    )]
    #[ResultResponse(instance: new Result(data: ['room_no' => 'AB23CD', 'qr_url' => 'https://example.com/qr.png', 'share_title' => '来打牌记账一起记分（房号 AB23CD）']))]
    public function invite(RoomIdRequest $request): Result
    {
        return $this->success(
            $this->roomService->invite((int) $this->memberContext->userOrFail()->id, (int) $request->input('room_id'))
        );
    }
}
