<?php

declare(strict_types=1);
/**
 * This file is part of the zhh/scoring plugin.
 *
 * 批量数据库助手（方案 §7.3「不得在循环中操作数据库」的落地方式）。
 * MineAdmin 的 IRepository 未内置任何批量方法，故由插件 Repository 自行扩展；
 * 底层为 hyperf/database 原生 API：Query\Builder::insert / Model\Builder::update / Db::update。
 */

namespace Plugin\Zhh\Scoring\Repository\Concerns;

use Hyperf\DbConnection\Db;

trait BatchWrites
{
    /**
     * 批量插入：单条 SQL。
     *
     * 注意：绕过模型事件与自动时间戳，$rows 内每行必须自带 created_at。
     *
     * @param array<int, array<string, mixed>> $rows
     */
    public function batchInsert(array $rows): int
    {
        if ($rows === []) {
            return 0;
        }

        // Query\Builder::insert() 返回的是 bool，而本方法签名是 int：
        // 直接 return 会在 PHP 严格类型下抛 TypeError（结算时 batchInsert(): return value must be of type int, true returned），
        // 故按「成功即写入的行数」返回。
        return $this->getQuery()->insert($rows) ? count($rows) : 0;
    }

    /**
     * 批量同值更新：单条 SQL，自动补 updated_at（不触发模型事件）。
     *
     * @param array<string, mixed> $where
     * @param array<string, mixed> $data
     */
    public function batchUpdate(array $where, array $data): int
    {
        return $this->getQuery()->where($where)->update($data);
    }

    /**
     * 按用户差异增减分数：单条 UPDATE ... CASE WHEN（方案 §7.3，计分/结算路径专用）。
     *
     * @param int $roomId 房间ID
     * @param array<int, int|string> $deltas [user_id => ±amount]，正负号写在值里（如 '-20'）
     */
    public function adjustScores(int $roomId, array $deltas): int
    {
        if ($deltas === []) {
            return 0;
        }

        $cases = $bindings = [];
        foreach ($deltas as $userId => $delta) {
            $sign = str_starts_with((string) $delta, '-') ? '-' : '+';
            $cases[] = "WHEN ? THEN score {$sign} ?";
            $bindings[] = $userId;
            $bindings[] = ltrim((string) $delta, '-');
        }

        $ids = array_map(intval(...), array_keys($deltas));
        $sql = 'UPDATE scoring_room_member SET score = CASE user_id '
            . implode(' ', $cases)
            . ' END, updated_at = NOW() WHERE room_id = ? AND user_id IN (' . implode(',', $ids) . ')';

        return Db::update($sql, [...$bindings, $roomId]);
    }
}
