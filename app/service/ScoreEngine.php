<?php
// +----------------------------------------------------------------------
// | 自动评分规则引擎（不依赖框架，可被后台与初始化脚本复用）
// | 定位：初筛与留痕，最终成绩由教师复核确认
// +----------------------------------------------------------------------

namespace app\service;

class ScoreEngine
{
    /**
     * 测试报告评分：用例规范 40 + 缺陷记录 35 + 覆盖率 20 + 文档结构 5
     * 返回 ['items' => [...], 'total' => 0-100]
     */
    public static function evaluateReport($text)
    {
        $text = (string)$text;
        $items = [];

        // 1. 用例规范（40）
        $caseScore = 0;
        $caseDetail = [];
        if (preg_match('/TC[-\s]?\d+|用例编号/is', $text)) {
            $caseScore += 10;
            $caseDetail[] = '用例编号';
        }
        if (preg_match('/前置条件/is', $text)) {
            $caseScore += 10;
            $caseDetail[] = '前置条件';
        }
        if (preg_match('/(操作步骤|测试步骤)/is', $text)) {
            $caseScore += 10;
            $caseDetail[] = '操作步骤';
        }
        if (preg_match('/(预期结果|期望结果)/is', $text)) {
            $caseScore += 10;
            $caseDetail[] = '预期结果';
        }
        $items[] = [
            'item'      => '用例规范度',
            'max_score' => 40,
            'score'     => $caseScore,
            'detail'    => $caseDetail ? ('包含：' . implode('、', $caseDetail)) : '缺少用例编号、前置条件、步骤或预期结果',
        ];

        // 2. 缺陷记录（35）：每条 7 分，最多 5 条
        preg_match_all('/(BUG[-\s]?\d+|缺陷\s*\d+|缺陷[:：])/iu', $text, $m);
        $defectCnt = min(5, count($m[0]));
        $defectScore = $defectCnt * 7;
        $levelHit = preg_match('/(致命|严重|一般|轻微|P[0-3])/u', $text) ? 1 : 0;
        if ($levelHit && $defectScore > 0) {
            $defectScore = min(35, $defectScore + 3);
        }
        $items[] = [
            'item'      => '缺陷记录',
            'max_score' => 35,
            'score'     => $defectScore,
            'detail'    => '检出缺陷 ' . $defectCnt . ' 条' . ($levelHit ? '，含严重级别描述' : '，缺少严重级别'),
        ];

        // 3. 覆盖率（20）
        $cov = 0.0;
        if (preg_match('/覆盖率\s*[:：]?\s*(\d{1,3})(?:\.\d+)?\s*%/u', $text, $m)) {
            $cov = min(100, (float)$m[1]);
        }
        $items[] = [
            'item'      => '覆盖率',
            'max_score' => 20,
            'score'     => round($cov * 0.2, 1),
            'detail'    => $cov > 0 ? ('报告声明覆盖率 ' . $cov . '%') : '未找到覆盖率数据',
        ];

        // 4. 文档结构（5）
        $secCnt = 0;
        foreach (['测试目的', '测试范围', '测试环境', '测试结论'] as $sec) {
            if (strpos($text, $sec) !== false) {
                $secCnt++;
            }
        }
        $items[] = [
            'item'      => '文档结构',
            'max_score' => 5,
            'score'     => round($secCnt / 4 * 5, 1),
            'detail'    => '包含 ' . $secCnt . '/4 个必要章节',
        ];

        return self::pack($items);
    }

    /**
     * 代码作业评分：测试框架 25 + 断言 20 + 异常边界 20 + 注释 15 + 命名结构 20
     */
    public static function evaluateCode($text)
    {
        $text = (string)$text;
        $items = [];

        $framework = preg_match('/@Test|unittest|pytest|describe\(|it\(/i', $text) ? 25 : 0;
        $items[] = [
            'item' => '测试框架使用', 'max_score' => 25, 'score' => $framework,
            'detail' => $framework ? '检测到测试框架与测试方法' : '未检测到 @Test / unittest / pytest 等测试框架',
        ];

        $assertCnt = preg_match_all('/assert\w*/i', $text);
        $assertScore = $assertCnt >= 3 ? 20 : ($assertCnt > 0 ? 10 : 0);
        $items[] = [
            'item' => '断言完整性', 'max_score' => 20, 'score' => $assertScore,
            'detail' => '断言语句 ' . $assertCnt . ' 处',
        ];

        $edge = preg_match('/(try\s*\{|catch\s*\(|throw\s+|边界|edge|exception)/i', $text) ? 20 : 0;
        $items[] = [
            'item' => '异常与边界处理', 'max_score' => 20, 'score' => $edge,
            'detail' => $edge ? '包含异常捕获或边界用例' : '未见异常处理或边界用例',
        ];

        $comment = preg_match('/(\/\/|\/\*|#\s)/', $text) ? 15 : 0;
        $items[] = [
            'item' => '注释与可读性', 'max_score' => 15, 'score' => $comment,
            'detail' => $comment ? '包含必要的注释' : '缺少注释',
        ];

        $named = preg_match('/function\s+test\w+|def\s+test_\w+/i', $text) ? 20 : 0;
        $items[] = [
            'item' => '命名与结构', 'max_score' => 20, 'score' => $named,
            'detail' => $named ? '测试方法命名规范' : '测试方法命名不规范',
        ];

        return self::pack($items);
    }

    private static function pack(array $items)
    {
        $total = 0;
        foreach ($items as $i) {
            $total += (float)$i['score'];
        }
        $total = round(min(100, max(0, $total)), 1);
        return ['items' => $items, 'total' => $total];
    }

    /**
     * 人机一致：分差不超过 5 分视为一致
     */
    public static function consistent($auto, $teacher, $tol = 5)
    {
        return abs((float)$auto - (float)$teacher) <= $tol ? 1 : 0;
    }
}
