<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 对局成员快照数据仓库（方案 §7.3 快照写入、§7.3 个人统计聚合）。
 */

namespace Plugin\Zhh\Scoring\Repository;

use App\Repository\IRepository;
use Hyperf\Collection\Arr;
use Hyperf\Collection\Collection;
use Hyperf\Database\Model\Builder;
use Plugin\Zhh\Scoring\Model\BattleMember;
use Plugin\Zhh\Scoring\Repository\Concerns\BatchWrites;

/**
 * Class BattleMemberRepository.
 * @extends IRepository<BattleMember>
 */
final class BattleMemberRepository extends IRepository
{
    use BatchWrites;

    public function __construct(protected readonly BattleMember $model) {}

    public function handleSearch(Builder $query, array $params): Builder
    {
        return $query
            ->when(Arr::get($params, 'battle_id'), static function (Builder $query, $battleId) {
                $query->where('battle_id', $battleId);
            })
            ->when(Arr::get($params, 'user_id'), static function (Builder $query, $userId) {
                $query->where('user_id', $userId);
            })
            ->when(Arr::exists($params, 'settle_type'), static function (Builder $query) use ($params) {
                $query->where('settle_type', Arr::get($params, 'settle_type'));
            });
    }

    /**
     * 对局全部快照（结算结果展示；同一成员可能多行，方案 §5.2）。
     */
    public function listByBattle(int $battleId): Collection
    {
        return $this->getQuery()
            ->where('battle_id', $battleId)
            ->orderBy('rank')
            ->get();
    }

    /**
     * 多个对局的全部快照（后台房间详情一次取齐，避免循环内查库，方案 §7.4）。
     *
     * @param int[] $battleIds
     */
    public function listByBattleIds(array $battleIds): Collection
    {
        if ($battleIds === []) {
            return new Collection();
        }

        return $this->getQuery()
            ->whereIn('battle_id', $battleIds)
            ->orderBy('battle_id')
            ->orderBy('rank')
            ->get();
    }

    /**
     * 各成员在本局的最后一次结算时间（分段口径的边界，方案 §7.3 v1.5）：一次 GROUP BY。
     *
     * @return array<int, string> [user_id => 最后结算时间]
     */
    public function lastSettledAtByBattle(int $battleId): array
    {
        return $this->getQuery()
            ->where('battle_id', $battleId)
            ->groupBy('user_id')
            ->selectRaw('user_id, MAX(settled_at) AS last_at')
            ->pluck('last_at', 'user_id')
            ->toArray();
    }

    /**
     * 本人是否为该对局参与者（对局详情/结算结果权限校验，方案 §7.3）。
     */
    public function isParticipant(int $battleId, int $userId): bool
    {
        return $this->getQuery()
            ->where('battle_id', $battleId)
            ->where('user_id', $userId)
            ->exists();
    }

    /**
     * 我的战绩：按结算时间倒序分页（一次查询，附加资料由 Service 批量补齐）。
     */
    public function pageByUser(int $userId, int $page, int $size): array
    {
        return $this->page(
            ['user_id' => $userId, 'order_by' => 'settled_at', 'order_by_direction' => 'desc'],
            $page,
            $size
        );
    }

    /**
     * 个人统计：取本人全部结算快照的分数与结果（一次查询，聚合在内存完成，方案 §7.3）。
     */
    public function statsRows(int $userId): Collection
    {
        return $this->getQuery()
            ->where('user_id', $userId)
            ->get(['total_score', 'result']);
    }

    /**
     * 我在多个对局的快照分求和（我的房间列表展示「我的得分」，一次 GROUP BY 查询）。
     *
     * @param int[] $battleIds
     * @return array<int, string> [battle_id => 我在该对局的累计得分]
     */
    public function sumScoreByUserAndBattles(int $userId, array $battleIds): array
    {
        if ($battleIds === []) {
            return [];
        }

        return $this->getQuery()
            ->where('user_id', $userId)
            ->whereIn('battle_id', $battleIds)
            ->groupBy('battle_id')
            ->selectRaw('battle_id, SUM(total_score) AS score')
            ->pluck('score', 'battle_id')
            ->toArray();
    }

    /**
     * 对局各成员的快照分合计（房间页已结束时展示最终得分，一次 GROUP BY）。
     *
     * @return array<int, string> [user_id => 该对局累计得分]
     */
    public function sumScoreByBattle(int $battleId): array
    {
        return $this->getQuery()
            ->where('battle_id', $battleId)
            ->groupBy('user_id')
            ->selectRaw('user_id, SUM(total_score) AS score')
            ->pluck('score', 'user_id')
            ->toArray();
    }

    /**
     * 个人/对局维度的快照分求和（含重入多次快照，方案 §7.3 累计总分口径）。
     */
    public function sumScoreByUser(int $userId): string
    {
        return (string) ($this->getQuery()->where('user_id', $userId)->sum('total_score') ?? '0.00');
    }
}
