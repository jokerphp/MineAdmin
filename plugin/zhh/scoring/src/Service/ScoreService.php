<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 计分 / 支出服务（方案 §7.3 计分）：
 * 计分为**转账式零和双向更新**（收款方 +amount、付款方 −amount，单条 UPDATE ... CASE），
 * 全房分数总和恒为 0；支出（茶水费）由记帐人单边承担，直接从其分数扣减（不参与零和转账）。
 */

namespace Plugin\Zhh\Scoring\Service;

use App\Exception\BusinessException;
use App\Http\Common\ResultCode;
use App\Service\IService;
use Hyperf\DbConnection\Db;
use Plugin\Zhh\Scoring\Enum\RecordType;
use Plugin\Zhh\Scoring\Enum\RoomMemberStatus;
use Plugin\Zhh\Scoring\Enum\RoomStatus;
use Plugin\Zhh\Scoring\Model\Record;
use Plugin\Zhh\Scoring\Model\Room;
use Plugin\Zhh\Scoring\Model\RoomMember;
use Plugin\Zhh\Scoring\Repository\RecordRepository;
use Plugin\Zhh\Scoring\Repository\RoomMemberRepository;
use Plugin\Zhh\Scoring\Repository\RoomRepository;
use Plugin\Zhh\Scoring\Support\RoomPush;

/**
 * @extends IService<Record>
 */
final class ScoreService extends IService
{
    public function __construct(
        protected readonly RecordRepository $repository,
        protected readonly RoomRepository $roomRepository,
        protected readonly RoomMemberRepository $roomMemberRepository,
        protected readonly RoomService $roomService,
        protected readonly RoomPush $roomPush
    ) {}

    /**
     * 新增计分（方案 §7.2/§7.3）：操作人本人为付款方、target_user_id 为收款方，amount 恒为正。
     *
     * @param array<string, mixed> $params
     */
    public function add(int $uid, array $params): void
    {
        Db::transaction(function () use ($uid, $params) {
            $room = $this->requirePlayingRoom((int) $params['room_id']);
            $battleId = $this->roomService->ensureBattle($room, (int) $room->owner_id);

            $targetUserId = (int) $params['target_user_id'];
            if ($targetUserId === $uid) {
                throw new BusinessException(ResultCode::UNPROCESSABLE_ENTITY, '不能向自己转账计分');
            }

            $this->requireActiveMember((int) $room->id, $uid, '您已结算或已退出房间，无法计分');
            $this->requireActiveMember((int) $room->id, $targetUserId, '收款方不在房间内');

            $amount = (string) $params['amount'];

            // 零和双向更新：单条 UPDATE ... CASE（方案 §7.3）
            $this->roomMemberRepository->adjustScores((int) $room->id, [
                $targetUserId => $amount,
                $uid => '-' . $amount,
            ]);

            $this->repository->create([
                'room_id' => (int) $room->id,
                'room_no' => (string) $room->room_no,
                'battle_id' => $battleId,
                'round_no' => (int) $room->current_round,
                'user_id' => $uid,
                'target_user_id' => $targetUserId,
                'record_type' => RecordType::SCORE,
                'amount' => $amount,
                'remark' => (string) ($params['remark'] ?? '转账计分'),
                'created_by' => $uid,
            ]);

            $this->roomRepository->incrementVersion((int) $room->id);
            $this->roomPush->pushScoreUpdate((int) $room->id, (int) $room->score_version + 1);
        });
    }

    /**
     * 新增支出（茶水费，方案 §7.2/§5.2 record_type=2）：
     * 记帐的同时**从记帐人分数中扣减**（支付 10 茶水 → 本人 −10），其余成员分数不变。
     *
     * 说明：茶水费是流出牌桌的钱，不做零和双向更新，仅记帐人单边扣减。
     *
     * @param array<string, mixed> $params
     */
    public function expense(int $uid, array $params): void
    {
        Db::transaction(function () use ($uid, $params) {
            $room = $this->requirePlayingRoom((int) $params['room_id']);
            $battleId = $this->roomService->ensureBattle($room, (int) $room->owner_id);

            $member = $this->requireActiveMember((int) $room->id, $uid, '您已结算或已退出房间，无法记录支出');

            $amount = (string) $params['amount'];

            // 茶水费由记帐人承担：直接扣减其分数（单行 UPDATE，不走计分用的批量 CASE 语句）
            $this->roomMemberRepository->updateById((int) $member->id, [
                'score' => bcsub((string) $member->score, $amount, 2),
            ]);

            $this->repository->create([
                'room_id' => (int) $room->id,
                'room_no' => (string) $room->room_no,
                'battle_id' => $battleId,
                'round_no' => (int) $room->current_round,
                'user_id' => $uid,
                'target_user_id' => null,
                'record_type' => RecordType::EXPENSE,
                'amount' => $amount,
                'remark' => (string) ($params['remark'] ?? '茶水费'),
                'created_by' => $uid,
            ]);

            $this->roomRepository->incrementVersion((int) $room->id);
            $this->roomPush->pushScoreUpdate((int) $room->id, (int) $room->score_version + 1);
        });
    }

    /**
     * 取房间并加行锁（与结算互斥，方案 §7.3 并发处理）。
     */
    private function requirePlayingRoom(int $roomId): Room
    {
        $room = $this->roomRepository->lockForUpdate($roomId);
        if (! $room instanceof Room) {
            throw new BusinessException(ResultCode::NOT_FOUND, '房间不存在');
        }

        if ((int) $room->status >= RoomStatus::SETTLED) {
            throw new BusinessException(ResultCode::UNPROCESSABLE_ENTITY, '该房间已结束');
        }

        return $room;
    }

    private function requireActiveMember(int $roomId, int $userId, string $message): RoomMember
    {
        $member = $this->roomMemberRepository->lockForUpdate([
            'room_id' => $roomId,
            'user_id' => $userId,
        ]);

        if (! $member instanceof RoomMember || (int) $member->status !== RoomMemberStatus::IN) {
            throw new BusinessException(ResultCode::UNPROCESSABLE_ENTITY, $message);
        }

        return $member;
    }
}
