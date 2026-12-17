<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/user-center plugin.
 *
 * 上传验证（方案 §6.3、§12 上传安全）：mime 白名单 + 2MB 上限。
 */

namespace Plugin\Zhh\UserCenter\Request\Api;

use App\Http\Common\Request\Traits\NoAuthorizeTrait;
use Hyperf\Validation\Request\FormRequest;

class UploadRequest extends FormRequest
{
    use NoAuthorizeTrait;

    public function rules(): array
    {
        return [
            'file' => 'required|file|image|mimes:jpg,jpeg,png,webp|max:2048',
            'type' => 'required|string|in:avatar,background',
        ];
    }

    public function attributes(): array
    {
        return [
            'file' => '图片文件',
            'type' => '用途（avatar=头像,background=背景图）',
        ];
    }
}
