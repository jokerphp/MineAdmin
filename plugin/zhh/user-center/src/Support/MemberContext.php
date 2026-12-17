<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/user-center plugin.
 *
 * 当前登录会员上下文（方案 §12 接口越权）：身份一律取自 JWT 的 uid，不信赖客户端传参。
 * 说明：受限于 vendor 未安装、无法核实自定义 claim 支持情况，app_id 不写入 claim，
 * 统一由 token 的 uid 反查 member_user 得到（见方案 §6.2 JWT 签发的落地说明）。
 */

namespace Plugin\Zhh\UserCenter\Support;

use App\Exception\BusinessException;
use App\Http\Common\ResultCode;
use Hyperf\Context\Context;
use Lcobucci\JWT\Token\RegisteredClaims;
use Mine\Jwt\Traits\RequestScopedTokenTrait;
use Plugin\Zhh\UserCenter\Model\MemberUser;
use Plugin\Zhh\UserCenter\Repository\MemberUserRepository;

final class MemberContext
{
    use RequestScopedTokenTrait;

    private const CONTEXT_KEY = 'member_user';

    public function __construct(private readonly MemberUserRepository $memberUserRepository) {}

    /**
     * 当前会员 ID（JWT uid claim）。
     */
    public function id(): int
    {
        return (int) $this->getToken()->claims()->get(RegisteredClaims::ID);
    }

    public function user(): ?MemberUser
    {
        if (Context::has(self::CONTEXT_KEY)) {
            /** @var null|MemberUser $user */
            $user = Context::get(self::CONTEXT_KEY);
            return $user;
        }

        // @phpstan-ignore-next-line
        $user = $this->memberUserRepository->findById($this->id());
        Context::set(self::CONTEXT_KEY, $user);

        return $user;
    }

    /**
     * 取当前会员，不存在或已停用时抛出 401。
     */
    public function userOrFail(): MemberUser
    {
        $user = $this->user();

        if (! $user instanceof MemberUser || (int) $user->status !== 1) {
            throw new BusinessException(ResultCode::UNAUTHORIZED, '会员不存在或已停用');
        }

        return $user;
    }
}
