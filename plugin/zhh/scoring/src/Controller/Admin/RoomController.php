<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 后台房间管理（方案 §7.4）：房间列表 / 房间详情（聚合）。后台仅查询，无结算/关闭操作。
 */

namespace Plugin\Zhh\Scoring\Controller\Admin;

use App\Http\Admin\Controller\AbstractController;
use App\Http\Admin\Middleware\PermissionMiddleware;
use App\Http\Common\Middleware\AccessTokenMiddleware;
use App\Http\Common\Middleware\OperationMiddleware;
use App\Http\Common\Result;
use Hyperf\HttpServer\Annotation\Middleware;
use Hyperf\Swagger\Annotation\Get;
use Hyperf\Swagger\Annotation\HyperfServer;
use Mine\Access\Attribute\Permission;
use Mine\Swagger\Attributes\PageResponse;
use Mine\Swagger\Attributes\ResultResponse;
use Plugin\Zhh\Scoring\Schema\RoomSchema;
use Plugin\Zhh\Scoring\Service\AdminRoomService;

#[HyperfServer(name: 'http')]
#[Middleware(middleware: AccessTokenMiddleware::class, priority: 100)]
#[Middleware(middleware: PermissionMiddleware::class, priority: 99)]
#[Middleware(middleware: OperationMiddleware::class, priority: 98)]
final class RoomController extends AbstractController
{
    public function __construct(
        private readonly AdminRoomService $adminRoomService
    ) {}

    #[Get(
        path: '/admin/scoring/room',
        operationId: 'scoringRoomPageList',
        summary: '房间列表（含对局数/流水数）',
        security: [['Bearer' => [], 'ApiKey' => []]],
        tags: ['计分业务']
    )]
    #[Permission(code: 'scoring:room:index')]
    #[PageResponse(instance: RoomSchema::class)]
    public function pageList(): Result
    {
        return $this->success(
            $this->adminRoomService->pageWithCounters(
                $this->getRequestData(),
                $this->getCurrentPage(),
                $this->getPageSize()
            )
        );
    }

    #[Get(
        path: '/admin/scoring/room/{id}',
        operationId: 'scoringRoomDetail',
        summary: '房间详情（成员/流水/对局快照聚合）',
        security: [['Bearer' => [], 'ApiKey' => []]],
        tags: ['计分业务']
    )]
    #[Permission(code: 'scoring:room:index')]
    #[ResultResponse(instance: new Result(data: ['room' => [], 'members' => [], 'records' => [], 'battles' => [], 'battle_members' => [], 'transfers' => []]))]
    public function detail(int $id): Result
    {
        return $this->success($this->adminRoomService->detail($id));
    }
}
