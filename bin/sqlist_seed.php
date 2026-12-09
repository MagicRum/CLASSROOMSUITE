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
#include <iostream>
using namespace std;

#define MAXSIZE 100
#define OK 1
#define ERROR 0
typedef int ElemType;
typedef int Status;
typedef struct {
    ElemType *elem;
    int length;
} SqList;

Status InitList_Sq(SqList &L) {
    L.elem = new ElemType[MAXSIZE];
    L.length = 0;
    return OK;
}

Status ListInsert_Sq(SqList &L, int i, ElemType e) {
    // TODO：判断位序和表满，移动元素并插入
    return ERROR;
}

Status ListDelete_Sq(SqList &L, int i, ElemType &e) {
    // TODO：判断位序，保存被删元素，移动元素并删除
    return ERROR;
}

int LocateElem_Sq(SqList L, ElemType e) {
    // TODO：找到返回位序（从 1 开始），找不到返回 0
    return 0;
}

void PrintList_Sq(SqList L) {
    for (int i = 0; i < L.length; i++) {
        cout << L.elem[i] << " ";
    }
    cout << endl;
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
<p>顺序表采用动态数组存储，最大容量为 <code>MAXSIZE = 100</code>，元素类型为 <code>int</code>。编辑器已给出结构定义、初始化和打印函数，请补全插入、删除和查找函数。</p>
<ol>
    <li><code>ListInsert_Sq</code>：在第 <code>i</code> 个位置插入元素，位序从 1 开始；成功返回 1，表满或位序非法返回 0。</li>
    <li><code>ListDelete_Sq</code>：删除第 <code>i</code> 个元素，并通过引用参数 <code>e</code> 返回被删元素；成功返回 1，位序非法返回 0。</li>
    <li><code>LocateElem_Sq</code>：返回第一个等于 <code>e</code> 的元素位序，找不到返回 0。</li>
</ol>
<p><strong>只需实现函数，不要编写 main 函数。</strong>系统会自动拼接评测驱动并执行测试。</p>
HTML;
$inputDesc = '<p>输入由系统评测驱动读取。操作包括：<code>I i e</code> 插入、<code>D i</code> 删除、<code>L e</code> 查找、<code>P</code> 打印、<code>N</code> 输出长度。</p>';
$outputDesc = '<p>插入和查找各输出一个整数；删除输出“返回值 被删元素”，删除失败时被删元素为 -1；打印按元素顺序输出，元素间以空格分隔。</p>';
$hint = '<p>插入、删除的合法位序均为 <code>1 ≤ i ≤ L.length + 1</code> 或删除时的 <code>1 ≤ i ≤ L.length</code>。注意移动元素时的循环方向。</p>';

$data = [
    'category_id'   => 0,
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

echo "顺序表题目已就绪，ID={$problemId}，测试用例=5，通过验证码表已就绪。\n";
