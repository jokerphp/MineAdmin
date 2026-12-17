<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 战绩查询服务（方案 §7.3）：我的战绩分页、个人统计、对局详情（过程还原）、结算结果。
 */

namespace Plugin\Zhh\Scoring\Service;

use App\Exception\BusinessException;
use App\Http\Common\ResultCode;
use App\Service\IService;
use Plugin\Zhh\Scoring\Enum\RecordType;
use Plugin\Zhh\Scoring\Enum\RoomEventType;
use Plugin\Zhh\Scoring\Model\Battle;
use Plugin\Zhh\Scoring\Model\Room;
use Plugin\Zhh\Scoring\Repository\BattleMemberRepository;
use Plugin\Zhh\Scoring\Repository\BattleRepository;
use Plugin\Zhh\Scoring\Repository\RecordRepository;
use Plugin\Zhh\Scoring\Repository\RoomEventRepository;
use Plugin\Zhh\Scoring\Repository\RoomMemberRepository;
use Plugin\Zhh\Scoring\Repository\RoomRepository;
use Plugin\Zhh\Scoring\Repository\SettleTransferRepository;

/**
 * @extends IService<Battle>
 */
final class BattleService extends IService
{
    public function __construct(
        protected readonly BattleRepository $repository,
        protected readonly BattleMemberRepository $battleMemberRepository,
        protected readonly SettleTransferRepository $settleTransferRepository,
        protected readonly RecordRepository $recordRepository,
        protected readonly RoomEventRepository $roomEventRepository,
        protected readonly RoomMemberRepository $roomMemberRepository,
        protected readonly RoomRepository $roomRepository
    ) {}

    /**
     * 我的战绩（方案 §7.3）：按结算时间倒序分页，并批量补齐对局信息。
     *
     * @return array<string, mixed>
     */
    public function myRecords(int $uid, int $page, int $size): array
    {
        $result = $this->battleMemberRepository->pageByUser($uid, $page, $size);

        $battleIds = [];
        foreach ($result['list'] as $row) {
            $battleIds[] = (int) $row['battle_id'];
        }

        $battles = $this->repository->mapByIds($battleIds);

        $list = [];
        foreach ($result['list'] as $row) {
            $battleId = (int) $row['battle_id'];
            $battle = $battles[$battleId] ?? [];
            $list[] = [
                'battle_id' => $battleId,
                'room_no' => (string) ($battle['room_no'] ?? ''),
                'total_score' => (string) $row['total_score'],
                'rank' => (int) $row['rank'],
                'result' => (int) $row['result'],
                'tea_fee' => (string) $row['tea_fee'],
                'settle_type' => (int) $row['settle_type'],
                'settled_at' => (string) $row['settled_at'],
                'total_rounds' => (int) ($battle['total_rounds'] ?? 0),
                'finished_at' => $battle['finished_at'] ?? null,
            ];
        }

        return ['list' => $list, 'total' => (int) $result['total']];
    }

    /**
     * 个人统计（方案 §7.3）：胜/负/平/胜率/累计分/对战局数。
     *
     * @return array<string, mixed>
     */
    public function stats(int $uid): array
    {
        $rows = $this->battleMemberRepository->statsRows($uid);

        $totalScore = '0.00';
        $win = $lose = $draw = 0;

        foreach ($rows as $row) {
            $totalScore = bcadd($totalScore, (string) $row->total_score, 2);
            $result = (int) $row->result;
            if ($result === 1) {
                ++$win;
            } elseif ($result === 2) {
                ++$lose;
            } elseif ($result === 3) {
                ++$draw;
            }
        }

        $played = $rows->count();

        return [
            'total_score' => $totalScore,
            'win' => $win,
            'lose' => $lose,
            'draw' => $draw,
            'played' => $played,
            'win_rate' => ($win + $lose) > 0 ? round($win / ($win + $lose) * 100, 2) : 0.0,
        ];
    }

    /**
     * 对局详情（方案 §7.3）：结果（排行榜快照 + 清算方案）+ 过程（流水 + 系统事件时间线）。
     *
     * @return array<string, mixed>
     */
    public function detail(int $uid, int $battleId): array
    {
        $battle = $this->requireBattle($battleId);
        $this->ensureParticipant($uid, $battle);

        return [
            'battle' => $this->formatBattle($battle),
            'ranking' => $this->battleMemberRepository->listByBattle($battleId)->toArray(),
            'transfers' => $this->settleTransferRepository->listByBattle($battleId)->toArray(),
            'records' => $this->timeline((int) $battle->room_id, (int) $battle->id),
        ];
    }

    /**
     * 结算结果（方案 §7.3）：全员同一份——一律读已固化的清算方案。
     *
     * @return array<string, mixed>
     */
    public function settleResult(int $uid, int $battleId): array
    {
        $battle = $this->requireBattle($battleId);
        $this->ensureParticipant($uid, $battle);

        return [
            'battle' => $this->formatBattle($battle),
            'ranking' => $this->battleMemberRepository->listByBattle($battleId)->toArray(),
            'transfers' => $this->settleTransferRepository->listByBattle($battleId)->toArray(),
        ];
    }

    /**
     * 房间过程消息流（房间页聊天区）：金额流水 ∪ 系统事件，按时间升序。
     *
     * 房间尚未开局（无 battle）时只返回系统事件（建房/进房/离房），
     * 保证「XXX 进入了房间」在刚建房、还没计分时也能看到。
     *
     * @return array<int, array<string, mixed>>
     */
    public function roomFeed(int $uid, int $roomId): array
    {
        $room = $this->roomRepository->findById($roomId);
        if (! $room instanceof Room) {
            throw new BusinessException(ResultCode::NOT_FOUND, '房间不存在');
        }

        // 权限：房间成员（含已结算/已退出，便于回看过程）
        if ($this->roomMemberRepository->findByRoomAndUser($roomId, $uid) === null) {
            throw new BusinessException(ResultCode::FORBIDDEN, '您不是该房间成员');
        }

        return $this->timeline($roomId, (int) ($room->current_battle_id ?? 0));
    }

    /**
     * 过程时间线（方案 §7.3）：对局详情与房间页聊天区共用。
     *
     * @param int $battleId 对局ID；为 0 表示房间尚未开局，只返回系统事件
     * @return array<int, array<string, mixed>>
     */
    private function timeline(int $roomId, int $battleId): array
    {
        // 流水仅存 user_id，昵称/头像由房间成员快照一次性补齐（成员已退出也能还原）
        $nicknames = $this->roomMemberRepository->nicknameMap($roomId);
        $avatars = $this->roomMemberRepository->avatarMap($roomId);

        $items = [];

        if ($battleId > 0) {
            foreach ($this->recordRepository->listByBattle($battleId) as $record) {
                $userId = (int) $record->user_id;
                $targetId = $record->target_user_id === null ? null : (int) $record->target_user_id;
                $items[] = [
                    'event_type' => match ((int) $record->record_type) {
                        RecordType::SCORE => 'score',
                        RecordType::EXPENSE => 'expense',
                        default => 'transfer',
                    },
                    'round_no' => $record->round_no === null ? null : (int) $record->round_no,
                    'user_id' => $userId,
                    'nickname' => (string) ($nicknames[$userId] ?? ''),
                    'avatar' => (string) ($avatars[$userId] ?? ''),
                    'target_user_id' => $targetId,
                    'target_nickname' => (int) $record->record_type === RecordType::EXPENSE
                        ? '茶水'
                        : ($targetId === null ? null : (string) ($nicknames[$targetId] ?? '')),
                    'record_type' => (int) $record->record_type,
                    'amount' => (string) $record->amount,
                    'remark' => (string) $record->remark,
                    'created_at' => $record->created_at?->toDateTimeString(),
                    'sort_id' => (int) $record->id,
                ];
            }
        }

        // 系统事件：本对局事件 + 开局前的房间事件（battle_id 为空，如建房/首次进房）
        foreach ($this->roomEventRepository->listForRoom($roomId, $battleId) as $event) {
            $items[] = [
                'event_type' => match ((int) $event->event_type) {
                    RoomEventType::JOIN => 'join',
                    RoomEventType::LEAVE => 'leave',
                    RoomEventType::OWNER_TRANSFER => 'owner_transfer',
                    RoomEventType::MEMBER_SETTLED => 'member_settled',
                    default => 'battle_settled',
                },
                // 系统事件文案由后端统一下发，前端只负责展示（不再各端硬编码）
                'text' => $this->eventText(
                    (int) $event->event_type,
                    (string) $event->nickname,
                    (string) ($event->target_nickname ?? ''),
                    (string) $event->remark
                ),
                'round_no' => null,
                'user_id' => (int) $event->user_id,
                'nickname' => (string) $event->nickname,
                'avatar' => (string) ($avatars[(int) $event->user_id] ?? ''),
                'target_user_id' => $event->target_user_id === null ? null : (int) $event->target_user_id,
                'target_nickname' => $event->target_nickname,
                'record_type' => null,
                'amount' => null,
                'remark' => (string) $event->remark,
                'created_at' => $event->created_at?->toDateTimeString(),
                'sort_id' => (int) $event->id,
            ];
        }

        // 金额流水与系统事件合并排序：时间升序，同秒按各自表 id
        usort($items, static fn (array $a, array $b): int => [$a['created_at'], $a['sort_id']] <=> [$b['created_at'], $b['sort_id']]);

        return $items;
    }

    /**
     * 系统事件文案（统一由后端下发，前端只负责展示，避免各端硬编码不一致）。
     */
    private function eventText(int $eventType, string $nickname, string $targetNickname, string $remark): string
    {
        $name = $nickname === '' ? '玩家' : $nickname;

        return match ($eventType) {
            RoomEventType::JOIN => $name . ' 进入了房间',
            RoomEventType::LEAVE => $name . ' 离开了房间',
            RoomEventType::OWNER_TRANSFER => '房主 ' . $name . ' 退出，由 ' . ($targetNickname === '' ? '下一位成员' : $targetNickname) . ' 接管',
            RoomEventType::MEMBER_SETTLED => $name . ' 提前结算离场',
            RoomEventType::BATTLE_SETTLED => '对局结束',
            default => $remark === '' ? '事件' : $remark,
        };
    }

    private function requireBattle(int $battleId): Battle
    {
        $battle = $this->repository->findById($battleId);
        if (! $battle instanceof Battle) {
            throw new BusinessException(ResultCode::NOT_FOUND, '对局不存在');
        }

        return $battle;
    }

    private function ensureParticipant(int $uid, Battle $battle): void
    {
        if ((int) $battle->owner_id === $uid) {
            return;
        }

        if ($this->battleMemberRepository->isParticipant((int) $battle->id, $uid)) {
            return;
        }

        // 该房间的成员也可查看：房间页的「过程消息流」即调用本接口，
        // 对局进行中可能尚未产生任何快照（没有 battle_member 行），不能据此拒绝。
        if ($this->roomMemberRepository->findByRoomAndUser((int) $battle->room_id, $uid) !== null) {
            return;
        }

        throw new BusinessException(ResultCode::FORBIDDEN, '无权查看该对局');
    }

    /**
     * @return array<string, mixed>
     */
    private function formatBattle(Battle $battle): array
    {
        return [
            'id' => (int) $battle->id,
            'room_id' => (int) $battle->room_id,
            'room_no' => (string) $battle->room_no,
            'started_at' => $battle->started_at?->toDateTimeString(),
            'finished_at' => $battle->finished_at?->toDateTimeString(),
            'total_rounds' => (int) $battle->total_rounds,
            'tea_fee_total' => (string) $battle->tea_fee_total,
        ];
    }
}
