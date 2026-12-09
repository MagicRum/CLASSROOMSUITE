<?php
// 顺序表函数判题：增量建字段、通过凭证表、题目与测试用例（可重复执行）

require __DIR__ . '/../vendor/autoload.php';

$app = new \think\App(dirname(__DIR__));
$app->initialize();

use think\facade\Db;

$connection = config('database.default', 'sqlite');
$prefix = config('database.connections.' . $connection . '.prefix', 'cs_');
$problemTable = $prefix . 'oj_problems';
$passTable = $prefix . 'oj_pass';

if ($connection === 'sqlite') {
    $columns = Db::query('PRAGMA table_info(`' . $problemTable . '`)');
    $names = array_map(function ($row) { return $row['name']; }, $columns);
    if (!in_array('driver_code', $names, true)) {
        Db::execute('ALTER TABLE `' . $problemTable . "` ADD COLUMN driver_code TEXT DEFAULT ''");
    }
    if (!in_array('code_template', $names, true)) {
        Db::execute('ALTER TABLE `' . $problemTable . "` ADD COLUMN code_template TEXT DEFAULT ''");
    }
    Db::execute("CREATE TABLE IF NOT EXISTS `{$passTable}` (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        student_id INTEGER NOT NULL DEFAULT 0,
        student_no TEXT DEFAULT '',
        student_name TEXT DEFAULT '',
        problem_id INTEGER NOT NULL DEFAULT 0,
        verify_code TEXT NOT NULL,
        score REAL NOT NULL DEFAULT 0,
        submission_id INTEGER NOT NULL DEFAULT 0,
        passed_time TEXT NOT NULL,
        UNIQUE(student_id, problem_id),
        UNIQUE(verify_code)
    )");
} elseif ($connection === 'mysql') {
    $columns = Db::query('SHOW COLUMNS FROM `' . $problemTable . '`');
    $names = array_map(function ($row) { return $row['Field']; }, $columns);
    if (!in_array('driver_code', $names, true)) {
        Db::execute('ALTER TABLE `' . $problemTable . '` ADD COLUMN driver_code LONGTEXT NULL');
    }
    if (!in_array('code_template', $names, true)) {
        Db::execute('ALTER TABLE `' . $problemTable . '` ADD COLUMN code_template LONGTEXT NULL');
    }
    Db::execute("CREATE TABLE IF NOT EXISTS `{$passTable}` (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        student_id INT UNSIGNED NOT NULL DEFAULT 0,
        student_no VARCHAR(50) NOT NULL DEFAULT '',
        student_name VARCHAR(50) NOT NULL DEFAULT '',
        problem_id INT UNSIGNED NOT NULL DEFAULT 0,
        verify_code VARCHAR(40) NOT NULL,
        score DECIMAL(8,2) NOT NULL DEFAULT 0,
        submission_id INT UNSIGNED NOT NULL DEFAULT 0,
        passed_time DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_oj_pass_student_problem (student_id, problem_id),
        UNIQUE KEY uniq_oj_pass_code (verify_code)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} else {
    throw new \RuntimeException('不支持的数据库驱动：' . $connection);
}

$driverCode = <<<'CPP'
int main() {
    SqList L;
    InitList_Sq(L);
    char op;
    while (cin >> op) {
        if (op == 'I') {
            int i; ElemType e; cin >> i >> e;
            cout << ListInsert_Sq(L, i, e) << "\n";
        } else if (op == 'D') {
            int i; ElemType e = -1; cin >> i;
            Status r = ListDelete_Sq(L, i, e);
            cout << r << " " << e << "\n";
        } else if (op == 'L') {
            ElemType e; cin >> e;
            cout << LocateElem_Sq(L, e) << "\n";
        } else if (op == 'P') {
            PrintList_Sq(L);
        } else if (op == 'N') {
            cout << L.length << "\n";
        } else if (op == 'Z') {
            for (int k = 1; k <= MAXSIZE; k++) ListInsert_Sq(L, k, k);
        }
    }
    return 0;
}
CPP;

$codeTemplate = <<<'CPP'
#include <iostream>                 // 引入输入输出流，cout、endl 来自此处
#include <cstdlib>                  // 引入 exit()，用于内存分配失败时退出
using namespace std;                // 使用标准命名空间，省略 std:: 前缀

#define OK 1                        // 操作成功状态码
#define ERROR 0                     // 操作失败状态码
#define OVERFLOW -1                 // 内存分配失败状态码
typedef int Status;                 // 函数返回值类型，取值为上述三个状态码
typedef int ElemType;               // 表中元素类型，本实验定义为 int
#define MAXSIZE 100                 // 顺序表能容纳的最大元素个数

// 固定结构定义（学生不得修改函数名、参数顺序与引用方式）
typedef struct {
    ElemType *elem;                 // 动态数组首地址，指向堆上连续分配的元素
    int length;                     // 当前有效元素个数（表长）
} SqList;

// 1. 初始化顺序表：申请连续空间，构造空表
Status InitList_Sq(SqList &L)
{
    // TODO：学生在此填写
    // （1）用 new 申请 MAXSIZE 个 ElemType 的连续空间，首地址存入 L.elem
    // （2）若申请失败（L.elem 为空指针），exit(OVERFLOW)
    // （3）将 L.length 置 0，表示空表，返回 OK

}

// 2. 在第 i 位插入元素 e（位序从 1 开始）
Status ListInsert_Sq(SqList &L, int i, ElemType e)
{
    // TODO：学生在此填写
    // （1）判断位置是否合法：i<1 或 i>L.length+1，返回 ERROR
    // （2）判断表是否已满：L.length>=MAXSIZE，返回 ERROR
    // （3）从最后一个有效元素起，由后往前将元素后移，腾出第 i 位
    // （4）新元素存入下标 i-1，表长加一，返回 OK

}

// 3. 删除第 i 位元素，被删元素通过引用 e 带回给调用者
Status ListDelete_Sq(SqList &L, int i, ElemType &e)
{
    // TODO：学生在此填写
    // （1）判断位置：i<1 或 i>L.length，返回 ERROR
    // （2）先把被删位置的元素存入引用参数 e
    // （3）从被删位的下一位起，由前往后将后续元素前移覆盖
    // （4）表长减一，返回 OK

}

// 4. 按值查找 e，返回位序；找不到返回 0
int LocateElem_Sq(SqList L, ElemType e)
{
    // TODO：学生在此填写
    // （1）顺序遍历所有有效元素
    // （2）元素相等时返回位序 j+1（注意不是下标 j）
    // （3）遍历结束仍未找到，返回 0

}

// 5. 打印表中有效元素，空格分隔，末尾换行
void PrintList_Sq(SqList L)
{
    // TODO：学生在此填写
    // （1）循环只到 L.length，不能按 MAXSIZE 遍历
    // （2）输出当前元素，元素间用一个空格分隔
    // （3）全部输出完后输出 endl 换行

}

// 本地调试主函数（提交实验系统前必须删除）
int main()
{
    SqList L;
    ElemType e;

    InitList_Sq(L);

    ListInsert_Sq(L, 1, 10);
    ListInsert_Sq(L, 2, 20);
    ListInsert_Sq(L, 2, 15);
    PrintList_Sq(L);                    // 预期输出：10 15 20

    ListDelete_Sq(L, 2, e);
    PrintList_Sq(L);                    // 预期输出：10 20

    cout << LocateElem_Sq(L, 20) << endl;  // 预期输出：2
    return 0;
}
CPP;

$sampleInput = <<<'TXT'
I 1 10
I 2 20
I 3 30
P
N
TXT;
$sampleOutput = <<<'TXT'
1
1
1
10 20 30
3
TXT;

$description = <<<'HTML'
<p>顺序表采用动态数组存储，最大容量为 <code>MAXSIZE = 100</code>，元素类型为 <code>int</code>。请按模板补全五个函数。</p>
<ol>
    <li><code>InitList_Sq</code>：申请存储空间并构造空表。</li>
    <li><code>ListInsert_Sq</code>：在第 <code>i</code> 个位置插入元素，位序从 1 开始；成功返回 1，表满或位序非法返回 0。</li>
    <li><code>ListDelete_Sq</code>：删除第 <code>i</code> 个元素，并通过引用参数 <code>e</code> 返回被删元素；成功返回 1，位序非法返回 0。</li>
    <li><code>LocateElem_Sq</code>：返回第一个等于 <code>e</code> 的元素位序，找不到返回 0。</li>
    <li><code>PrintList_Sq</code>：打印全部有效元素，元素间以空格分隔，末尾换行。</li>
</ol>
<p><strong>模板中的 main 仅供本地调试，提交实验系统前必须删除。</strong>在线评测会自动拼接评测驱动。</p>
HTML;
$inputDesc = '<p>输入由系统评测驱动读取。操作包括：<code>I i e</code> 插入、<code>D i</code> 删除、<code>L e</code> 查找、<code>P</code> 打印、<code>N</code> 输出长度。</p>';
$outputDesc = '<p>插入和查找各输出一个整数；删除输出“返回值 被删元素”，删除失败时被删元素为 -1；打印按元素顺序输出，元素间以空格分隔。</p>';
$hint = '<p>插入、删除的合法位序均为 <code>1 ≤ i ≤ L.length + 1</code> 或删除时的 <code>1 ≤ i ≤ L.length</code>。注意移动元素时的循环方向。</p>';

$categoryId = intval(Db::name('oj_categories')->where('name', '课堂练习')->value('id'));
if (!$categoryId) {
    $categoryId = intval(Db::name('oj_categories')->insertGetId([
        'name'        => '课堂练习',
        'parent_id'   => 0,
        'sort'        => 0,
        'create_time' => date('Y-m-d H:i:s'),
    ]));
}

$data = [
    'category_id'   => $categoryId,
    'title'         => '顺序表的基本操作',
    'description'   => $description,
    'input_desc'    => $inputDesc,
    'output_desc'   => $outputDesc,
    'sample_input'  => $sampleInput,
    'sample_output' => $sampleOutput,
    'hint'          => $hint,
    'difficulty'    => 1,
    'tags'          => '数据结构,顺序表,C++',
    'languages'     => 'cpp',
    'time_limit'    => 1000,
    'memory_limit'  => 262144,
    'total_score'   => 100,
    'score_mode'    => 'case',
    'ignore_trailing' => 1,
    'show_detail'   => 0,
    'ref_language'  => '',
    'ref_code'      => '',
    'gen_language'  => '',
    'gen_code'      => '',
    'random_cases'  => 0,
    'driver_code'   => $driverCode,
    'code_template' => $codeTemplate,
    'is_public'     => 1,
    'sort'          => 0,
    'update_time'   => date('Y-m-d H:i:s'),
];

$problem = Db::name('oj_problems')->where('title', $data['title'])->find();
if ($problem) {
    $problemId = intval($problem['id']);
    Db::name('oj_problems')->where('id', $problemId)->update($data);
} else {
    $data['create_time'] = date('Y-m-d H:i:s');
    $problemId = intval(Db::name('oj_problems')->insertGetId($data));
}

$cases = [
    ['正常插入与打印', $sampleInput, $sampleOutput, 1],
    ['尾部删除', "I 1 10\nI 2 20\nI 3 30\nD 3\nP\nN\n", "1\n1\n1\n1 30\n10 20\n2\n", 2],
    ['中间位置删除', "I 1 10\nI 2 20\nI 3 30\nD 2\nP\n", "1\n1\n1\n1 20\n10 30\n", 2],
    ['空表与越界', "D 1\nI 0 5\nI 5 5\nL 5\nN\n", "0 -1\n0\n0\n0\n0\n", 2],
    ['满表插入与查找', "Z\nI 1 999\nN\nL 50\nL 9999\n", "0\n100\n50\n0\n", 2],
];

Db::transaction(function () use ($problemId, $cases) {
    Db::name('oj_test_cases')->where('problem_id', $problemId)->delete();
    foreach ($cases as $index => $case) {
        Db::name('oj_test_cases')->insert([
            'problem_id' => $problemId,
            'name'       => $case[0],
            'input'      => $case[1],
            'output'     => $case[2],
            'score'      => 20,
            'type'       => $case[3],
            'enabled'    => 1,
            'sort'       => $index + 1,
            'create_time' => date('Y-m-d H:i:s'),
        ]);
    }
});

echo "顺序表题目已就绪，ID={$problemId}，测试用例=5，通过验证码表已就绪。\n";
