<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/user-center plugin.
 *
 * 会员业务服务（方案 §6.2 登录、§6.3 个人资料、§6.5 首页用户数）。
 */

namespace Plugin\Zhh\UserCenter\Service;

use App\Exception\BusinessException;
use App\Http\Common\ResultCode;
use App\Service\IService;
use Hyperf\Collection\Arr;
use Lcobucci\JWT\Token\RegisteredClaims;
use Lcobucci\JWT\UnencryptedToken;
use Mine\Jwt\Factory;
use Mine\Jwt\JwtInterface;
use Plugin\Zhh\UserCenter\Model\MemberApp;
use Plugin\Zhh\UserCenter\Model\MemberUser;
use Plugin\Zhh\UserCenter\Repository\MemberAppRepository;
use Plugin\Zhh\UserCenter\Repository\MemberUserRepository;
use Plugin\Zhh\UserCenter\Support\UserCountCache;
use Plugin\Zhh\UserCenter\Support\WechatClient;

/**
 * @extends IService<MemberUser>
 */
final class MemberUserService extends IService
{
    /**
     * 登录时可写入的会员字段（方案 §6.2 请求体只有 nickname / avatar）
     */
    private const LOGIN_PROFILE_FIELDS = ['nickname', 'avatar'];

    /**
     * 编辑资料页可更新字段（方案 §6.3）
     */
    private const PROFILE_FIELDS = ['nickname', 'gender', 'bio', 'avatar', 'background'];

    public function __construct(
        protected readonly MemberUserRepository $repository,
        protected readonly MemberAppRepository $memberAppRepository,
        protected readonly WechatClient $wechatClient,
        protected readonly UserCountCache $userCountCache,
        protected readonly Factory $jwtFactory
    ) {}

    /**
     * 微信一键登录：首次自动注册、再次登录复用同一帐号（方案 §6.2）。
     *
     * @param array<string, mixed> $params
     * @return array{token: string, refresh_token: string, expire_at: int, user: array<string, mixed>}
     */
    public function loginWithWechat(array $params, string $ip = ''): array
    {
        [$app, $session] = $this->exchangeSession($params);

        $user = $this->repository->findByOpenid($app->app_id, $session['openid']);

        if ($user === null) {
            // @phpstan-ignore-next-line
            $user = $this->repository->create([
                'app_id' => $app->app_id,
                'openid' => $session['openid'],
                'unionid' => $session['unionid'],
                'nickname' => (string) ($params['nickname'] ?? ''),
                'avatar' => $this->normalizeAvatar((string) ($params['avatar'] ?? '')),
            ]);
            // 新增会员：首页用户数缓存即时失效（方案 §6.5.2）
            $this->clearUserCountCache($app->app_id);
        }

        return $this->issueTokens($this->touchLogin($user, $ip));
    }

    /**
     * 微信静默登录（冷启动自动登录）：本地登录态丢失（用户删除小程序 / 长期未进入致 token 失效）时，
     * 用 code 换 openid 判断该会员是否已使用过本小程序。
     *
     * 已注册：直接复用原帐号签发令牌，前端无需再填资料；未注册：**不建号**，返回 registered=false 交回前端走原有登录流程。
     *
     * @param array<string, mixed> $params
     * @return array{registered: bool, token?: string, refresh_token?: string, expire_at?: int, user?: array<string, mixed>}
     */
    public function silentLogin(array $params, string $ip = ''): array
    {
        [$app, $session] = $this->exchangeSession($params);

        $user = $this->repository->findByOpenid($app->app_id, $session['openid']);
        if ($user === null) {
            return ['registered' => false];
        }

        return ['registered' => true] + $this->issueTokens($this->touchLogin($user, $ip));
    }

    /**
     * 登出：token 加入黑名单（方案 §6.2）。
     */
    public function logout(UnencryptedToken $token): void
    {
        $this->getJwt()->addBlackList($token);
    }

    /**
     * 刷新 token（沿用 MineAdmin 的做法：旧 token 进黑名单，签发新的一对）。
     *
     * @return array{token: string, refresh_token: string, expire_at: int}
     */
    public function refresh(UnencryptedToken $token): array
    {
        $jwt = $this->getJwt();
        $jwt->addBlackList($token);

        return [
            'token' => $jwt->builderAccessToken((string) $token->claims()->get(RegisteredClaims::ID))->toString(),
            'refresh_token' => $jwt->builderRefreshToken((string) $token->claims()->get(RegisteredClaims::ID))->toString(),
            'expire_at' => (int) $jwt->getConfig('ttl', 0),
        ];
    }

    /**
     * 更新个人资料，返回最新会员资料（方案 §6.3）。
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function updateProfile(MemberUser $user, array $data): array
    {
        $fields = Arr::only($data, self::PROFILE_FIELDS);

        if ($fields !== []) {
            // @phpstan-ignore-next-line
            $user = $this->repository->saveById($user->id, $fields) ?? $user;
        }

        return $this->formatUser($user);
    }

    /**
     * 对外输出的会员资料（首页/我的/编辑资料共用同一份结构，方案 §6.2、§6.3）。
     *
     * @return array<string, mixed>
     */
    public function formatUser(MemberUser $user): array
    {
        return [
            'id' => (int) $user->id,
            'app_id' => (string) $user->app_id,
            'nickname' => (string) $user->nickname,
            'avatar' => (string) $user->avatar,
            'background' => (string) $user->background,
            'gender' => (int) $user->gender,
            'bio' => (string) $user->bio,
            'phone' => (string) $user->phone,
            'created_at' => $user->created_at?->toDateTimeString(),
        ];
    }

    /**
     * 首页用户数：读路径只读缓存，未命中才用单飞锁回源一次（方案 §6.5.3）。
     *
     * @return array{count: int}
     */
    public function userCount(string $appId): array
    {
        $cached = $this->userCountCache->get($appId);
        if ($cached !== false) {
            return ['count' => $cached];
        }

        $count = $this->userCountCache->stale($appId);

        if ($this->userCountCache->lock($appId)) {
            try {
                $count = $this->repository->countEnabledByApp($appId);
                $this->userCountCache->put($appId, $count);
            } finally {
                $this->userCountCache->unlock($appId);
            }
        }

        return ['count' => $count];
    }

    /**
     * 会员增删改后即时失效用户数缓存（方案 §6.5.2 写操作即时失效）。
     */
    public function clearUserCountCache(string $appId): void
    {
        $this->userCountCache->forget($appId);
    }

    /**
     * 后台：会员详情（方案 §6.4）。
     *
     * @return array<string, mixed>
     */
    public function detail(int $id): array
    {
        $member = $this->repository->findById($id);
        if (! $member instanceof MemberUser) {
            throw new BusinessException(ResultCode::NOT_FOUND, '会员不存在');
        }

        return $member->toArray();
    }

    /**
     * 后台：更新会员（含停用/启用，方案 §6.4）。
     *
     * @param array<string, mixed> $data
     */
    public function updateMember(int $id, array $data): void
    {
        $member = $this->repository->findById($id);
        if (! $member instanceof MemberUser) {
            throw new BusinessException(ResultCode::NOT_FOUND, '会员不存在');
        }

        if ($data !== []) {
            $this->repository->updateById($id, $data);
        }

        // 停用/启用会改变用户数统计口径 → 即时失效（方案 §6.5.2）
        if (array_key_exists('status', $data)) {
            $this->clearUserCountCache((string) $member->app_id);
        }
    }

    /**
     * 后台：批量删除会员（软删除），返回删除条数（方案 §6.4）。
     *
     * @param int[] $ids
     */
    public function deleteMembers(array $ids): int
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if ($ids === []) {
            return 0;
        }

        $appIds = $this->repository->findAppIdsByIds($ids);
        $count = $this->repository->deleteById($ids);

        // 删除会员会改变用户数 → 即时失效（方案 §6.5.2）。循环内仅操作 Redis，无数据库操作。
        foreach ($appIds as $appId) {
            $this->clearUserCountCache($appId);
        }

        return $count;
    }

    /**
     * 校验应用合法性 + 用微信 code 换取会话，并缓存 session_key（不入库，方案 §6.2）。
     *
     * @param array<string, mixed> $params
     * @return array{0: MemberApp, 1: array{openid: string, session_key: string, unionid: string}}
     */
    private function exchangeSession(array $params): array
    {
        $app = $this->memberAppRepository->findEnabledByAppId((string) $params['app_id']);
        if ($app === null) {
            throw new BusinessException(ResultCode::UNPROCESSABLE_ENTITY, '应用不存在或已停用');
        }

        $session = $this->wechatClient->code2session($app, (string) $params['code']);
        $this->wechatClient->cacheSessionKey($app->app_id, $session['openid'], $session['session_key']);

        return [$app, $session];
    }

    /**
     * 记录本次登录（次数 / 时间 / IP）。
     */
    private function touchLogin(MemberUser $user, string $ip): MemberUser
    {
        // @phpstan-ignore-next-line
        return $this->repository->saveById($user->id, [
            'login_count' => (int) $user->login_count + 1,
            'last_login_at' => date('Y-m-d H:i:s'),
            'last_login_ip' => $ip,
        ]) ?? $user;
    }

    /**
     * 签发令牌（access + refresh）并附带会员资料。
     *
     * @return array{token: string, refresh_token: string, expire_at: int, user: array<string, mixed>}
     */
    private function issueTokens(MemberUser $user): array
    {
        $jwt = $this->getJwt();

        return [
            'token' => $jwt->builderAccessToken((string) $user->id)->toString(),
            'refresh_token' => $jwt->builderRefreshToken((string) $user->id)->toString(),
            'expire_at' => (int) $jwt->getConfig('ttl', 0),
            'user' => $this->formatUser($user),
        ];
    }

    /**
     * 首次登录时上报的头像落地规则（方案 §6.2 / §9.3）：
     *
     * 1. **微信头像链接**（如 `https://thirdwx.qlogo.cn/...`）与本站已上传地址（`{APP_URL}/uploads/...`）
     *    本身就是可长期访问的 URL，直接存链接，**不转存为本地文件**；
     * 2. **微信本地临时路径**（`open-type="chooseAvatar"` / `chooseImage` 返回的 `wxfile://…`、`http://tmp/…`）
     *    仅在用户端有效，服务端无法访问，一律不入库（存空串）；
     *    用户端应在登录成功后（拿到 token）再调 `POST /api/v1/user/upload` 上传并用 `PUT /api/v1/user/profile` 回写。
     */
    private function normalizeAvatar(string $avatar): string
    {
        if (str_starts_with($avatar, 'wxfile://') || str_starts_with($avatar, 'http://tmp/')) {
            return '';
        }

        return preg_match('#^https?://#i', $avatar) === 1 ? $avatar : '';
    }

    private function getJwt(): JwtInterface
    {
        return $this->jwtFactory->get('default');
    }
}
