<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/user-center plugin.
 *
 * 会员资料 Swagger 响应 Schema（方案 §6.1）——仅用于接口文档，实际响应由 Service::formatUser() 组装。
 */

namespace Plugin\Zhh\UserCenter\Schema;

use Hyperf\Swagger\Annotation as OA;

#[
    OA\Schema(
        description: '会员资料',
        example: '{"id":1,"app_id":"scoring_wx","nickname":"张三","avatar":"https://example.com/a.png","background":"","gender":1,"bio":"","phone":"","status":1,"login_count":3,"last_login_at":"2026-09-18 10:00:00","created_at":"2026-09-18 09:00:00"}'
    )
]
final class MemberUserSchema
{
    #[OA\Property(property: 'id', description: '会员ID', type: 'integer', example: 1)]
    public int $id;

    #[OA\Property(property: 'app_id', description: '所属应用标识', type: 'string', example: 'scoring_wx')]
    public string $app_id;

    #[OA\Property(property: 'openid', description: '微信openid', type: 'string')]
    public string $openid;

    #[OA\Property(property: 'nickname', description: '昵称', type: 'string', example: '张三')]
    public string $nickname;

    #[OA\Property(property: 'avatar', description: '头像URL', type: 'string')]
    public string $avatar;

    #[OA\Property(property: 'background', description: '背景图URL', type: 'string')]
    public string $background;

    #[OA\Property(property: 'gender', description: '性别:0=未知,1=男,2=女', type: 'integer', example: 0)]
    public int $gender;

    #[OA\Property(property: 'bio', description: '简介', type: 'string')]
    public string $bio;

    #[OA\Property(property: 'phone', description: '手机号', type: 'string')]
    public string $phone;

    #[OA\Property(property: 'status', description: '状态:1=正常,2=停用', type: 'integer', example: 1)]
    public int $status;

    #[OA\Property(property: 'login_count', description: '登录次数', type: 'integer', example: 1)]
    public int $login_count;

    #[OA\Property(property: 'last_login_at', description: '最后登录时间', type: 'string')]
    public string $last_login_at;

    #[OA\Property(property: 'created_at', description: '注册时间', type: 'string')]
    public string $created_at;
}
