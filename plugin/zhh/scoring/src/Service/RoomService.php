<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 房间业务服务（方案 §7.3）：创建、加入（含单独结算后重入）、离开、详情、邀请。
 */

namespace Plugin\Zhh\Scoring\Service;

use App\Exception\BusinessException;
use App\Http\Common\ResultCode;
use App\Service\IService;
use Hyperf\Context\ApplicationContext;
use Hyperf\DbConnection\Db;
use Plugin\Zhh\Scoring\Enum\RoomEventType;
use Plugin\Zhh\Scoring\Enum\RoomMemberStatus;
use Plugin\Zhh\Scoring\Enum\RoomStatus;
use Plugin\Zhh\Scoring\Model\Battle;
use Plugin\Zhh\Scoring\Model\Room;
use Plugin\Zhh\Scoring\Model\RoomMember;
use Plugin\Zhh\Scoring\Repository\BattleMemberRepository;
use Plugin\Zhh\Scoring\Repository\BattleRepository;
use Plugin\Zhh\Scoring\Repository\RecordRepository;
use Plugin\Zhh\Scoring\Repository\RoomEventRepository;
use Plugin\Zhh\Scoring\Repository\RoomMemberRepository;
use Plugin\Zhh\Scoring\Repository\RoomRepository;
use Plugin\Zhh\Scoring\Support\OwnerTransfer;
use Plugin\Zhh\Scoring\Support\RoomPush;
use Plugin\Zhh\UserCenter\Model\MemberUser;
use Plugin\Zhh\UserCenter\Repository\MemberAppRepository;
use Plugin\Zhh\UserCenter\Repository\MemberUserRepository;
use Plugin\Zhh\UserCenter\Support\WechatClient;

/**
 * @extends IService<Room>
 */
final class RoomService extends IService
{
    /**
     * 房号长度（方案 §5.2：6~8 位）
     */
    private const ROOM_NO_LENGTH = 6;

    /**
     * 每次生成的房号候选数（一次 whereIn 查重，避免循环内查库）
     */
    private const ROOM_NO_CANDIDATES = 5;

    /**
     * 房号字符集：排除易混淆的 0/O/1/I
     */
    private const ROOM_NO_CHARSET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(
        protected readonly RoomRepository $repository,
        protected readonly RoomMemberRepository $roomMemberRepository,
        protected readonly RoomEventRepository $roomEventRepository,
        protected readonly BattleRepository $battleRepository,
        protected readonly BattleMemberRepository $battleMemberRepository,
        protected readonly RecordRepository $recordRepository,
        protected readonly OwnerTransfer $ownerTransfer,
        protected readonly RoomPush $roomPush,
        protected readonly MemberUserRepository $memberUserRepository,
        protected readonly MemberAppRepository $memberAppRepository,
        protected readonly WechatClient $wechatClient
    ) {}

    /**
     * 首次计分时创建对局记录并回填房间（方案 §7.3 开始对局）：
     * 单独结算与整局结算都写入同一个 battle_id，保证对帐完整。
     */
    public function ensureBattle(Room $room, int $ownerId): int
    {
        if ($room->current_battle_id !== null) {
            return (int) $room->current_battle_id;
        }

        /** @var Battle $battle */
        $battle = $this->battleRepository->create([
            'room_id' => (int) $room->id,
            'room_no' => (string) $room->room_no,
            'owner_id' => $ownerId,
            'status' => 0,
            'started_at' => date('Y-m-d H:i:s'),
        ]);

        $this->repository->updateById((int) $room->id, [
            'current_battle_id' => (int) $battle->id,
            'status' => RoomStatus::PLAYING,
        ]);

        return (int) $battle->id;
    }

    /**
     * 创建房间并让房主自动入房（方案 §7.3 创建房间）。
     *
     * 方法名不可用 `create`：本类继承 `App\Service\IService`，其 `create(array $data): mixed`
     * 为框架 CRUD 契约，子类以 `int $uid` 覆写会因参数型别不相容而致命（PHP Fatal error）。
     * 与 `MemberAppService::createApp/updateApp/deleteApps` 的命名惯例一致。
     *
     * @return array{room_id: int, room_no: string}
     */
    public function createRoom(int $uid): array
    {
        return Db::transaction(function () use ($uid) {
            /** @var Room $room */
            $room = $this->repository->create([
                'room_no' => $this->generateUniqueRoomNo(),
                'owner_id' => $uid,
                'status' => RoomStatus::WAITING,
                'current_round' => 0,
                'score_version' => 0,
            ]);

            $profile = $this->memberProfile($uid);
            $this->roomMemberRepository->create([
                'room_id' => (int) $room->id,
                'user_id' => $uid,
                'nickname' => $profile['nickname'],
                'avatar' => $profile['avatar'],
                'score' => 0,
                'role' => 1,
                'status' => RoomMemberStatus::IN,
                'joined_at' => date('Y-m-d H:i:s'),
            ]);

            // 建房即进房：写入「XXX 进入了房间」系统事件（与 join 一致，房间页聊天区可见）
            $this->writeEvent($room, RoomEventType::JOIN, $uid, (string) $profile['nickname'], '创建房间');

            $this->roomPush->pushRoomUpdate((int) $room->id, 1);

            return ['room_id' => (int) $room->id, 'room_no' => (string) $room->room_no];
        });
    }

    /**
     * 加入房间（方案 §7.3 加入房间）：
     * 首次加入建行；已单独结算/已退出者复用原行并把分数归零重新累计。
     *
     * @return array{room_id: int, room_no: string, rejoined: bool}
     */
    public function join(int $uid, string $roomNo): array
    {
        return Db::transaction(function () use ($uid, $roomNo) {
            $found = $this->repository->findByRoomNo($roomNo);
            if (! $found instanceof Room) {
                throw new BusinessException(ResultCode::NOT_FOUND, '房间不存在');
            }

            // 行锁：与计分/结算互斥（方案 §7.3 并发处理）
            /** @var Room $room */
            $room = $this->repository->lockForUpdate((int) $found->id);
            if ((int) $room->status >= RoomStatus::SETTLED) {
                throw new BusinessException(ResultCode::UNPROCESSABLE_ENTITY, '该房间已结束');
            }

            $member = $this->roomMemberRepository->lockForUpdate([
                'room_id' => (int) $room->id,
                'user_id' => $uid,
            ]);

            if ($member instanceof RoomMember && (int) $member->status === RoomMemberStatus::IN) {
                return ['room_id' => (int) $room->id, 'room_no' => (string) $room->room_no, 'rejoined' => false];
            }

            if ($this->roomMemberRepository->countActive((int) $room->id) >= (int) $room->member_limit) {
                throw new BusinessException(ResultCode::UNPROCESSABLE_ENTITY, '房间人数已满');
            }

            $profile = $this->memberProfile($uid);

            if (! $member instanceof RoomMember) {
                $this->roomMemberRepository->create([
                    'room_id' => (int) $room->id,
                    'user_id' => $uid,
                    'nickname' => $profile['nickname'],
                    'avatar' => $profile['avatar'],
                    'score' => 0,
                    'role' => 0,
                    'status' => RoomMemberStatus::IN,
                    'joined_at' => date('Y-m-d H:i:s'),
                ]);
                $this->writeEvent($room, RoomEventType::JOIN, $uid, $profile['nickname']);
                $this->roomPush->pushRoomUpdate((int) $room->id, $this->roomMemberRepository->countActive((int) $room->id));

                return ['room_id' => (int) $room->id, 'room_no' => (string) $room->room_no, 'rejoined' => false];
            }

            // 重入：status 2（已单独结算）/ 1（已退出）→ 复用该行，分数归零、重新排队接管顺序（方案 §7.3 重入规则）
            $this->roomMemberRepository->updateById($member->id, [
                'nickname' => $profile['nickname'],
                'avatar' => $profile['avatar'],
                'score' => 0,
                'status' => RoomMemberStatus::IN,
                'settled_at' => null,
                'left_at' => null,
                'joined_at' => date('Y-m-d H:i:s'),
            ]);
            $this->writeEvent($room, RoomEventType::JOIN, $uid, $profile['nickname'], '重新加入');
            $this->roomPush->pushRoomUpdate((int) $room->id, $this->roomMemberRepository->countActive((int) $room->id));

            return ['room_id' => (int) $room->id, 'room_no' => (string) $room->room_no, 'rejoined' => true];
        });
    }

    /**
     * 离开房间（方案 §7.3 离开房间与房主接管）：
     * 有未清算余额时不允许直接离场（须「结算并离开」）；房主离开则自动移交。
     */
    public function leave(int $uid, int $roomId): void
    {
        Db::transaction(function () use ($uid, $roomId) {
            /** @var null|Room $room */
            $room = $this->repository->lockForUpdate($roomId);
            if (! $room instanceof Room) {
                throw new BusinessException(ResultCode::NOT_FOUND, '房间不存在');
            }

            $member = $this->roomMemberRepository->lockForUpdate([
                'room_id' => $roomId,
                'user_id' => $uid,
            ]);
            if (! $member instanceof RoomMember || (int) $member->status !== RoomMemberStatus::IN) {
                throw new BusinessException(ResultCode::UNPROCESSABLE_ENTITY, '您不在该房间或已结算');
            }

            // 离房约束（方案 §7.3 v1.3）：尚有未清算余额不得直接离场，避免在房池零和被破坏
            if (bccomp((string) $member->score, '0', 2) !== 0) {
                throw new BusinessException(ResultCode::UNPROCESSABLE_ENTITY, '尚有未清算余额，请使用「结算并离开」');
            }

            $this->roomMemberRepository->updateById($member->id, [
                'status' => RoomMemberStatus::LEFT,
                'left_at' => date('Y-m-d H:i:s'),
            ]);
            $this->writeEvent($room, RoomEventType::LEAVE, $uid, (string) $member->nickname);
            $this->roomPush->pushRoomUpdate(
                (int) $room->id,
                $this->roomMemberRepository->countActive((int) $room->id)
            );

            if ((int) $room->owner_id === $uid) {
                $this->transferOwnerOrSettle($room, $uid);
            }
        });
    }

    /**
     * 房间详情（方案 §7.2：成员 + 当前分数 + 轮次 + 版本号）。
     *
     * @return array<string, mixed>
     */
    public function info(int $uid, int $roomId): array
    {
        $room = $this->repository->findById($roomId);
        if (! $room instanceof Room) {
            throw new BusinessException(ResultCode::NOT_FOUND, '房间不存在');
        }

        $this->ensureMember($roomId, $uid);

        $finished = (int) $room->status >= RoomStatus::SETTLED;
        $battleId = (int) ($room->current_battle_id ?? 0);

        // 已结束：成员全部为「已结算」且分数已清零，改为返回全体成员 + 对局快照合计作为最终得分，
        // 这样从「我的战绩」进入结束的房间时，成员卡片与过程流仍能正常展示。
        $source = $finished
            ? $this->roomMemberRepository->listByRoom($roomId)
            : $this->roomMemberRepository->activeList($roomId);
        $finalScores = $finished && $battleId > 0 ? $this->battleMemberRepository->sumScoreByBattle($battleId) : [];

        $members = [];
        foreach ($source as $member) {
            $userId = (int) $member->user_id;
            $members[] = [
                'user_id' => $userId,
                'nickname' => (string) $member->nickname,
                'avatar' => (string) $member->avatar,
                'score' => $finished ? (string) ($finalScores[$userId] ?? '0.00') : (string) $member->score,
                'role' => (int) $member->role,
                'status' => (int) $member->status,
                'joined_at' => $member->joined_at?->toDateTimeString(),
            ];
        }

        return [
            'room' => [
                'id' => (int) $room->id,
                'room_no' => (string) $room->room_no,
                'owner_id' => (int) $room->owner_id,
                'status' => (int) $room->status,
                'member_limit' => (int) $room->member_limit,
                'current_round' => (int) $room->current_round,
                'current_battle_id' => $room->current_battle_id === null ? null : (int) $room->current_battle_id,
                'score_version' => (int) $room->score_version,
                // 当前对局茶水费合计（房间页顶部实时展示；原本只在结算时回填到 battle，导致页面一直显示 0）
                'tea_fee_total' => $this->currentTeaFeeTotal($room),
            ],
            'members' => $members,
        ];
    }

    /**
     * 当前对局茶水费合计（record_type=2 求和）：未开局（无 battle）时为 0。
     */
    private function currentTeaFeeTotal(Room $room): string
    {
        $battleId = (int) ($room->current_battle_id ?? 0);

        return $battleId > 0 ? $this->recordRepository->teaFeeTotalByBattle($battleId) : '0.00';
    }

    /**
     * 我的战绩列表（方案 §9.6）：列出「我创建或进入过」的全部房间，按最近参与倒序。
     *
     * 已结束的房间带 battle_id（前端可打开结算排行榜）；未结束的房间前端显示「对战中」并可直接返回房间。
     *
     * @return array<string, mixed>
     */
    public function myRooms(int $uid, int $page, int $size): array
    {
        $result = $this->roomMemberRepository->pageByUser($uid, $page, $size);

        $roomIds = [];
        foreach ($result['list'] as $row) {
            $roomIds[] = (int) $row['room_id'];
        }

        $rooms = $this->repository->mapByIds($roomIds);

        // 我的得分：一次 GROUP BY 查这一页涉及对局的快照和（禁止循环内查库，方案 §1.3）
        $battleIds = [];
        foreach ($rooms as $room) {
            if (! empty($room['current_battle_id'])) {
                $battleIds[] = (int) $room['current_battle_id'];
            }
        }
        $myScores = $this->battleMemberRepository->sumScoreByUserAndBattles($uid, $battleIds);

        $list = [];
        foreach ($result['list'] as $row) {
            $roomId = (int) $row['room_id'];
            $room = $rooms[$roomId] ?? null;
            if ($room === null) {
                // 房间已被删除：不列入战绩
                continue;
            }

            $battleId = empty($room['current_battle_id']) ? 0 : (int) $room['current_battle_id'];
            $status = (int) $room['status'];
            $finished = $status >= RoomStatus::SETTLED;

            $list[] = [
                'room_id' => $roomId,
                'room_no' => (string) $room['room_no'],
                'status' => $status,
                'finished' => $finished,
                'is_owner' => (int) $row['role'] === 1,
                'battle_id' => $battleId,
                // 已结束：本人在该对局的快照累计；未结束：当前未清算余额
                'my_score' => $finished ? (string) ($myScores[$battleId] ?? '0.00') : (string) $row['score'],
                'joined_at' => (string) ($row['joined_at'] ?? ''),
                'finished_at' => $room['finished_at'] ?? null,
            ];
        }

        return ['list' => $list, 'total' => (int) $result['total']];
    }

    /**
     * 我最近一个「未结束」的房间（首页/我的页「对战中」悬浮条用）。
     *
     * 按建房/加入顺序倒序取第一个 status < 已结算的房间 —— 与「最后点开了哪个战绩」无关。
     *
     * @return array{room_id: int, room_no: string}
     */
    public function activeRoom(int $uid): array
    {
        $result = $this->roomMemberRepository->pageByUser($uid, 1, 10);

        $roomIds = [];
        foreach ($result['list'] as $row) {
            $roomIds[] = (int) $row['room_id'];
        }

        $rooms = $this->repository->mapByIds($roomIds);

        foreach ($result['list'] as $row) {
            $roomId = (int) $row['room_id'];
            $room = $rooms[$roomId] ?? null;
            if ($room !== null && (int) $room['status'] < RoomStatus::SETTLED) {
                return ['room_id' => $roomId, 'room_no' => (string) $room['room_no']];
            }
        }

        return ['room_id' => 0, 'room_no' => ''];
    }

    /**
     * 房间邀请（方案 §7.3 房间邀请）：房号 + 小程序码图 + 分享文案。
     *
     * @return array{room_no: string, qr_url: string, share_title: string}
     */
    public function invite(int $uid, int $roomId): array
    {
        $room = $this->repository->findById($roomId);
        if (! $room instanceof Room) {
            throw new BusinessException(ResultCode::NOT_FOUND, '房间不存在');
        }

        // 权限：仅房间成员可查看邀请码（方案 §7.3）
        $this->ensureMember($roomId, $uid);

        $member = $this->memberUserRepository->findById($uid);
        $appId = $member instanceof MemberUser ? (string) $member->app_id : '';
        $app = $appId === '' ? null : $this->memberAppRepository->findEnabledByAppId($appId);
        if ($app === null) {
            throw new BusinessException(ResultCode::UNPROCESSABLE_ENTITY, '应用不存在或已停用');
        }

        $roomNo = (string) $room->room_no;

        return [
            'room_no' => $roomNo,
            'qr_url' => $this->wechatClient->getUnlimitedQRCode($app, 'r=' . $roomNo, 'pages/index/index', $roomNo),
            'share_title' => '来打牌记账一起记分（房号 ' . $roomNo . '）',
        ];
    }

    /**
     * 校验当前用户是该房间的有效成员（status=0 在房 / 2 已单独结算）。
     */
    public function ensureMember(int $roomId, int $uid): RoomMember
    {
        $member = $this->roomMemberRepository->findByRoomAndUser($roomId, $uid);
        if (! $member instanceof RoomMember || (int) $member->status === RoomMemberStatus::LEFT) {
            throw new BusinessException(ResultCode::FORBIDDEN, '您不是该房间成员');
        }

        return $member;
    }

    /**
     * 房主接管；无可接管成员时触发整局结算（方案 §7.3 接管规则）。
     *
     * SettleService 经容器延迟解析：RoomService（离开）与 SettleService（单独结算）互相需要，
     * 构造注入会形成循环依赖，故延迟到调用点再取。
     */
    private function transferOwnerOrSettle(Room $room, int $ownerId): void
    {
        if ($this->ownerTransfer->transfer($room, $ownerId) !== null) {
            return;
        }

        // 此时 room.owner_id 仍为原房主，settle 的房主校验可通过（方案 §7.3 已注明）
        ApplicationContext::getContainer()->get(SettleService::class)->settle($ownerId, (int) $room->id);
    }

    /**
     * @return array{nickname: string, avatar: string}
     */
    private function memberProfile(int $uid): array
    {
        $member = $this->memberUserRepository->findById($uid);

        return [
            'nickname' => $member instanceof MemberUser ? (string) $member->nickname : '',
            'avatar' => $member instanceof MemberUser ? (string) $member->avatar : '',
        ];
    }

    /**
     * 生成未被占用的房号：一次生成多个候选 + 一次 whereIn 查重（禁止循环内查库，方案 §1.3）。
     */
    private function generateUniqueRoomNo(): string
    {
        $candidates = [];
        for ($i = 0; $i < self::ROOM_NO_CANDIDATES; ++$i) {
            $candidates[] = $this->randomRoomNo();
        }

        $free = array_values(array_diff($candidates, $this->repository->existingRoomNos($candidates)));
        if ($free === []) {
            throw new BusinessException(ResultCode::FAIL, '房号生成失败，请重试');
        }

        return $free[0];
    }

    private function randomRoomNo(): string
    {
        $charset = self::ROOM_NO_CHARSET;
        $max = strlen($charset) - 1;
        $roomNo = '';
        for ($i = 0; $i < self::ROOM_NO_LENGTH; ++$i) {
            $roomNo .= $charset[random_int(0, $max)];
        }

        return $roomNo;
    }

    private function writeEvent(Room $room, int $eventType, int $userId, string $nickname, string $remark = ''): void
    {
        $this->roomEventRepository->create([
            'room_id' => (int) $room->id,
            'room_no' => (string) $room->room_no,
            'battle_id' => $room->current_battle_id,
            'event_type' => $eventType,
            'user_id' => $userId,
            'nickname' => $nickname,
            'remark' => $remark,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }
}
