<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 结算清算转账方案数据仓库（方案 §7.3）：全端展示统一读本表。
 */

namespace Plugin\Zhh\Scoring\Repository;

use App\Repository\IRepository;
use Hyperf\Collection\Arr;
use Hyperf\Collection\Collection;
use Hyperf\Database\Model\Builder;
use Plugin\Zhh\Scoring\Model\SettleTransfer;
use Plugin\Zhh\Scoring\Repository\Concerns\BatchWrites;

/**
 * Class SettleTransferRepository.
 * @extends IRepository<SettleTransfer>
 */
final class SettleTransferRepository extends IRepository
{
    use BatchWrites;

    public function __construct(
        protected readonly SettleTransfer $model,
        protected readonly BattleMemberRepository $battleMemberRepository
    ) {}

    public function handleSearch(Builder $query, array $params): Builder
    {
        return $query
            ->when(Arr::get($params, 'room_id'), static function (Builder $query, $roomId) {
                $query->where('room_id', $roomId);
            })
            ->when(Arr::get($params, 'battle_id'), static function (Builder $query, $battleId) {
                $query->where('battle_id', $battleId);
            })
            ->when(Arr::exists($params, 'settle_type'), static function (Builder $query) use ($params) {
                $query->where('settle_type', Arr::get($params, 'settle_type'));
            });
    }

    /**
     * 房间全部清算转账（后台房间详情聚合展示，方案 §7.4）。
     */
    public function listByRoom(int $roomId): Collection
    {
        return $this->getQuery()
            ->where('room_id', $roomId)
            ->orderBy('created_at')
            ->get();
    }

    /**
     * 对局清算方案，按时间升序（结算结果页，方案 §7.3）。
     */
    public function listByBattle(int $battleId): Collection
    {
        return $this->getQuery()
            ->where('battle_id', $battleId)
            ->orderBy('created_at')
            ->get();
    }

    /**
     * 本段清算净流入（方案 §7.3 v1.5「快照分与排名的修正」）：[user_id => 本段已收 − 本段已付]。
     *
     * 分段口径：只计「晚于本人上次 settled_at」的清算转账（从未结算者全量计入），
     * 避免重入者第二次快照与已固化快照双计。
     *
     * 共 2 条 SQL（转账一次 + 最后结算时间一次），聚合在内存完成。
     *
     * @return array<int, string>
     */
    public function netInByUser(int $battleId): array
    {
        $transfers = $this->getQuery()
            ->where('battle_id', $battleId)
            ->get(['from_user_id', 'to_user_id', 'amount', 'created_at']);

        if ($transfers->isEmpty()) {
            return [];
        }

        $lastSettled = $this->battleMemberRepository->lastSettledAtByBattle($battleId);
        $net = [];

        foreach ($transfers as $transfer) {
            $fromId = (int) $transfer->from_user_id;
            $toId = (int) $transfer->to_user_id;
            $amount = (string) $transfer->amount;
            $at = (string) $transfer->created_at->toDateTimeString();

            // 收款方：只有晚于其上次结算时间的清算才计入本段
            if (! isset($lastSettled[$toId]) || $at > (string) $lastSettled[$toId]) {
                $net[$toId] = bcadd($net[$toId] ?? '0', $amount, 2);
            }

            if (! isset($lastSettled[$fromId]) || $at > (string) $lastSettled[$fromId]) {
                $net[$fromId] = bcsub($net[$fromId] ?? '0', $amount, 2);
            }
        }

        return $net;
    }
}
