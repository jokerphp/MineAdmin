<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 房间成员数据仓库（方案 §7.3 加入/离开/结算）。
 */

namespace Plugin\Zhh\Scoring\Repository;

use App\Repository\IRepository;
use Hyperf\Collection\Arr;
use Hyperf\Collection\Collection;
use Hyperf\Database\Model\Builder;
use Plugin\Zhh\Scoring\Model\RoomMember;
use Plugin\Zhh\Scoring\Repository\Concerns\BatchWrites;

/**
 * Class RoomMemberRepository.
 * @extends IRepository<RoomMember>
 */
final class RoomMemberRepository extends IRepository
{
    use BatchWrites;

    public function __construct(protected readonly RoomMember $model) {}

    public function handleSearch(Builder $query, array $params): Builder
    {
        return $query
            ->when(Arr::get($params, 'room_id'), static function (Builder $query, $roomId) {
                $query->where('room_id', $roomId);
            })
            ->when(Arr::get($params, 'user_id'), static function (Builder $query, $userId) {
                $query->where('user_id', $userId);
            })
            ->when(Arr::exists($params, 'status'), static function (Builder $query) use ($params) {
                $query->where('status', Arr::get($params, 'status'));
            });
    }

    /**
     * 按条件取成员并加行锁（方案 §7.3：计分/结算需先在事务内锁定双方成员行）。
     *
     * @param array<string, mixed> $where
     */
    public function lockForUpdate(array $where): ?RoomMember
    {
        // @phpstan-ignore-next-line
        return $this->getQuery()->where($where)->lockForUpdate()->first();
    }

    public function findByRoomAndUser(int $roomId, int $userId): ?RoomMember
    {
        // @phpstan-ignore-next-line
        return $this->getQuery()->where('room_id', $roomId)->where('user_id', $userId)->first();
    }

    /**
     * 在房成员（status=0），按进房时间排序（房主接管顺序以此为准，方案 §7.3）。
     */
    public function activeList(int $roomId): Collection
    {
        return $this->getQuery()
            ->where('room_id', $roomId)
            ->where('status', 0)
            ->orderBy('joined_at')
            ->get();
    }

    public function countActive(int $roomId): int
    {
        return $this->getQuery()->where('room_id', $roomId)->where('status', 0)->count();
    }

    /**
     * 房主接管候选：按进房顺序取第一位在房成员（方案 §7.3）。
     */
    public function findNextOwner(int $roomId, int $excludeUserId): ?RoomMember
    {
        // @phpstan-ignore-next-line
        return $this->getQuery()
            ->where('room_id', $roomId)
            ->where('status', 0)
            ->where('user_id', '!=', $excludeUserId)
            ->orderBy('joined_at')
            ->first();
    }

    /**
     * 我参与过的房间：按成员记录倒序分页（我的战绩列表＝创建或加入过的房间，方案 §9.6）。
     *
     * 同一房间重入复用同一行，故一条成员记录对应一个房间，不会重复。
     */
    public function pageByUser(int $userId, int $page, int $size): array
    {
        return $this->page(['user_id' => $userId], $page, $size);
    }

    /**
     * 房间全部成员（含已退出/已结算，后台房间详情展示，方案 §7.4）。
     */
    public function listByRoom(int $roomId): Collection
    {
        return $this->getQuery()
            ->where('room_id', $roomId)
            ->orderBy('joined_at')
            ->get();
    }

    /**
     * 房间成员昵称快照映射（对局详情时间线补昵称用，一次查询即可，方案 §7.3）。
     *
     * @return array<int, string> [user_id => nickname]
     */
    public function nicknameMap(int $roomId): array
    {
        return $this->getQuery()
            ->where('room_id', $roomId)
            ->pluck('nickname', 'user_id')
            ->toArray();
    }

    /**
     * 房间成员头像映射（过程消息流气泡头像用，一次查询，方案 §7.3）。
     *
     * @return array<int, string> [user_id => avatar]
     */
    public function avatarMap(int $roomId): array
    {
        return $this->getQuery()
            ->where('room_id', $roomId)
            ->pluck('avatar', 'user_id')
            ->toArray();
    }

    /**
     * 一次批量标记已结算（方案 §7.3：禁止循环内逐条 updateById）。
     */
    public function batchSettle(int $roomId): int
    {
        return $this->getQuery()
            ->where('room_id', $roomId)
            ->where('status', 0)
            ->update([
                'status' => 2,
                'settled_at' => date('Y-m-d H:i:s'),
            ]);
    }

    /**
     * 结算后清除分数：score 语义＝当前未清算余额，清算落地后归零（方案 §7.3）。
     */
    public function resetScores(int $roomId): int
    {
        return $this->getQuery()->where('room_id', $roomId)->update(['score' => 0]);
    }
}
