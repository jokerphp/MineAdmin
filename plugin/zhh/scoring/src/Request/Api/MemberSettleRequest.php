<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 单独结算验证（方案 §7.3）：仅房主或本人可发起。
 */

namespace Plugin\Zhh\Scoring\Request\Api;

use App\Http\Common\Request\Traits\NoAuthorizeTrait;
use Hyperf\Validation\Request\FormRequest;

class MemberSettleRequest extends FormRequest
{
    use NoAuthorizeTrait;

    public function rules(): array
    {
        return [
            'room_id' => 'required|integer|min:1',
            'target_user_id' => 'required|integer|min:1',
        ];
    }

    public function attributes(): array
    {
        return [
            'room_id' => '房间ID',
            'target_user_id' => '被结算成员用户ID',
        ];
    }
}
