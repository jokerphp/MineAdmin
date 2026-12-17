<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/user-center plugin.
 *
 * 微信小程式接口封装（方案 §6.2）：jscode2session 换取 openid/session_key。
 * session_key 只存 Redis 不落库（方案 §5.1、§12）。
 */

namespace Plugin\Zhh\UserCenter\Support;

use App\Exception\BusinessException;
use App\Http\Common\ResultCode;
use Hyperf\Contract\ConfigInterface;
use Hyperf\Filesystem\FilesystemFactory;
use Hyperf\Guzzle\ClientFactory;
use Hyperf\Redis\Redis;
use Plugin\Zhh\UserCenter\Model\MemberApp;

class WechatClient
{
    /**
     * 微信登录凭证校验接口
     */
    private const CODE2SESSION_URL = 'https://api.weixin.qq.com/sns/jscode2session';

    /**
     * 应用凭证接口（取 access_token）
     */
    private const ACCESS_TOKEN_URL = 'https://api.weixin.qq.com/cgi-bin/token';

    /**
     * 不限量小程序码接口（方案 §7.3 房间邀请）
     */
    private const UNLIMITED_QRCODE_URL = 'https://api.weixin.qq.com/wxa/getwxacodeunlimit';

    /**
     * session_key 缓存时长（秒）。假设值：微信未公布固定有效期，此处按 7 天缓存，过期后由前端重新 uni.login 换取。
     */
    private const SESSION_KEY_TTL = 604800;

    private const SESSION_KEY_PREFIX = 'uc:session_key:';

    /**
     * access_token 缓存时长（秒）：微信有效期 7200，提前 200 秒过期以避开边界
     */
    private const ACCESS_TOKEN_TTL = 7000;

    private const ACCESS_TOKEN_PREFIX = 'uc:wx_access_token:';

    /**
     * 程序自产资源磁盘（config/autoload/file.php）：root = storage/resources，公开前缀 = {APP_URL}/resources
     */
    private const RESOURCE_DISK = 'resources';

    /**
     * 小程序码存放子目录：resources/qrcode/{日期}/{房号}.png
     */
    private const QRCODE_DIR = 'qrcode';

    /**
     * 房间小程序码缓存：一个哈希存所有房间，field = {app_id}:{房号}
     */
    private const QRCODE_CACHE_KEY = 'room-qrcode';

    /**
     * 房间小程序码有效期（秒）：30 分钟，过期后重新生成
     */
    private const QRCODE_TTL = 1800;

    /**
     * 资源目录权限：与 storage/resources、storage/uploads 既有目录保持一致（www 755）
     */
    private const PUBLIC_DIR_PERMISSIONS = 0755;

    public function __construct(
        private readonly ClientFactory $clientFactory,
        private readonly Redis $redis,
        private readonly FilesystemFactory $filesystemFactory,
        private readonly ConfigInterface $config
    ) {}

    /**
     * code 换取 openid / session_key / unionid。
     *
     * @param array{openid: string, session_key: string, unionid: string} $result
     */
    public function code2session(MemberApp $app, string $code): array
    {
        $response = $this->clientFactory->create(['timeout' => 5.0])->get(self::CODE2SESSION_URL, [
            'query' => [
                'appid' => $app->wechat_appid,
                'secret' => $app->wechat_secret,
                'js_code' => $code,
                'grant_type' => 'authorization_code',
            ],
        ]);

        $result = json_decode((string) $response->getBody(), true);

        if (! is_array($result) || ! empty($result['errcode']) || empty($result['openid'])) {
            $message = is_array($result) ? (string) ($result['errmsg'] ?? '') : '';
            throw new BusinessException(
                ResultCode::UNPROCESSABLE_ENTITY,
                $message === '' ? '微信登录失败' : '微信登录失败：' . $message
            );
        }

        return [
            'openid' => (string) $result['openid'],
            'session_key' => (string) ($result['session_key'] ?? ''),
            'unionid' => (string) ($result['unionid'] ?? ''),
        ];
    }

    /**
     * 缓存 session_key（不入库）。
     */
    public function cacheSessionKey(string $appId, string $openid, string $sessionKey): void
    {
        if ($sessionKey === '') {
            return;
        }

        $this->redis->set($this->sessionKey($appId, $openid), $sessionKey, self::SESSION_KEY_TTL);
    }

    /**
     * 取小程式 access_token（Redis 缓存 7000s；微信有效期 7200s）。
     */
    public function accessToken(MemberApp $app): string
    {
        $key = self::ACCESS_TOKEN_PREFIX . $app->app_id;
        $cached = $this->redis->get($key);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = $this->clientFactory->create(['timeout' => 5.0])->get(self::ACCESS_TOKEN_URL, [
            'query' => [
                'grant_type' => 'client_credential',
                'appid' => $app->wechat_appid,
                'secret' => $app->wechat_secret,
            ],
        ]);

        $result = json_decode((string) $response->getBody(), true);
        if (! is_array($result) || empty($result['access_token'])) {
            $message = is_array($result) ? (string) ($result['errmsg'] ?? '') : '';
            throw new BusinessException(
                ResultCode::UNPROCESSABLE_ENTITY,
                $message === '' ? '获取微信 access_token 失败' : '获取微信 access_token 失败：' . $message
            );
        }

        $token = (string) $result['access_token'];
        $this->redis->set($key, $token, self::ACCESS_TOKEN_TTL);

        return $token;
    }

    /**
     * 生成不限量小程序码（方案 §7.3 房间邀请），返回可直接访问的图片 URL。
     *
     * 缓存策略：Redis 哈希 `room-qrcode` 集中存放所有房间的小程序码，
     * field = `{app_id}:{房号}`，value = `{"url":..., "ts":...}`；每个房间的码有效期 30 分钟，
     * 有效期内重复点击「邀请好友」直接复用同一张，不再请求微信、也不产生新文件。
     *
     * 文件命名：`qrcode/{日期}/{房号}.png`（同一房间当天重复生成会覆盖同一张，避免文件堆积）。
     */
    public function getUnlimitedQRCode(MemberApp $app, string $scene, string $page, string $roomNo): string
    {
        $field = $app->app_id . ':' . $roomNo;
        $cachedUrl = $this->cachedQrcodeUrl($field);
        if ($cachedUrl !== '') {
            return $cachedUrl;
        }

        $response = $this->clientFactory->create(['timeout' => 10.0])->post(self::UNLIMITED_QRCODE_URL, [
            'query' => ['access_token' => $this->accessToken($app)],
            'json' => [
                'scene' => $scene,
                'page' => $page,
                'check_path' => false,
                'env_version' => 'release',
                'width' => 430,
            ],
        ]);

        $body = (string) $response->getBody();

        // 失败时微信返回 JSON（errcode/errmsg），成功时返回 PNG 二进制
        $error = json_decode($body, true);
        if (is_array($error) && ! empty($error['errcode'])) {
            throw new BusinessException(
                ResultCode::UNPROCESSABLE_ENTITY,
                '生成小程序码失败：' . (string) ($error['errmsg'] ?? (string) $error['errcode'])
            );
        }

        if ($body === '') {
            throw new BusinessException(ResultCode::UNPROCESSABLE_ENTITY, '生成小程序码失败：微信未返回图片数据');
        }

        $path = self::QRCODE_DIR . '/' . date('Y-m-d') . '/' . $roomNo . '.png';

        $filesystem = $this->filesystemFactory->get(self::RESOURCE_DISK);
        $filesystem->write($path, $body, ['visibility' => 'public']);
        $this->chmodPublicDirectory(dirname($path));

        $url = $filesystem->publicUrl($path);

        // 写入 room-qrcode 哈希：value 自带时间戳，按 30 分钟判定单个房间是否过期
        $this->redis->hSet(
            self::QRCODE_CACHE_KEY,
            $field,
            json_encode(['url' => $url, 'ts' => time()], JSON_UNESCAPED_UNICODE)
        );
        $this->redis->expire(self::QRCODE_CACHE_KEY, self::QRCODE_TTL);

        return $url;
    }

    /**
     * 读取有效的房间小程序码缓存（未过期才返回，过期返回空串）。
     */
    private function cachedQrcodeUrl(string $field): string
    {
        $cached = $this->redis->hGet(self::QRCODE_CACHE_KEY, $field);
        if (! is_string($cached) || $cached === '') {
            return '';
        }

        $payload = json_decode($cached, true);
        if (! is_array($payload)) {
            return '';
        }

        $url = (string) ($payload['url'] ?? '');
        $createdAt = (int) ($payload['ts'] ?? 0);

        if ($url === '' || $createdAt <= 0 || time() - $createdAt >= self::QRCODE_TTL) {
            return '';
        }

        return $url;
    }

    private function sessionKey(string $appId, string $openid): string
    {
        return self::SESSION_KEY_PREFIX . $appId . ':' . $openid;
    }

    /**
     * 补齐资源目录权限，避免 nginx 因目录 700 读不到图片（403）。
     *
     * Flysystem 建目录时只调 mkdir($dir, 0755, true)，而 mkdir 的 mode 会被进程 umask 掩掉：
     * 进程 umask 为 077 时 0755 & ~077 = 0700（文件同理 0600，但文件由 visibility=public 的
     * setVisibility 走 chmod 修正，目录不会）。chmod 不受 umask 影响，故写完后逐级补成 0755。
     * Windows 下 chmod 无意义，本地开发直接跳过。
     */
    private function chmodPublicDirectory(string $relativeDir): void
    {
        if (DIRECTORY_SEPARATOR !== '/') {
            return;
        }

        $root = rtrim((string) $this->config->get('file.storage.' . self::RESOURCE_DISK . '.root', ''), '/');
        if ($root === '') {
            return;
        }

        $current = $root;
        foreach (explode('/', trim($relativeDir, '/')) as $segment) {
            $current .= '/' . $segment;
            if (is_dir($current)) {
                @chmod($current, self::PUBLIC_DIR_PERMISSIONS);
            }
        }
    }
}
