<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/user-center plugin.
 *
 * 登录响应 Swagger Schema（方案 §6.2）。
 */

namespace Plugin\Zhh\UserCenter\Schema;

use Hyperf\Swagger\Annotation as OA;

#[
    OA\Schema(
        description: '登录成功返回',
        example: '{"token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.xxx","refresh_token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.yyy","expire_at":3600,"user":{"id":1,"nickname":"张三"}}'
    )
]
final class LoginResultSchema
{
    #[OA\Property(property: 'token', description: '访问令牌（放入 Authorization: Bearer {token}）', type: 'string')]
    public string $token;

    #[OA\Property(property: 'refresh_token', description: '刷新令牌（token 过期后用于调用 /api/v1/user/refresh）', type: 'string')]
    public string $refresh_token;

    #[OA\Property(property: 'expire_at', description: '访问令牌有效期，单位秒', type: 'integer', example: 3600)]
    public int $expire_at;

    #[OA\Property(property: 'user', ref: '#/components/schemas/MemberUserSchema', description: '会员资料')]
    public MemberUserSchema $user;
}
